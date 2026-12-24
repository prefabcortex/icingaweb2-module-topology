const { test, expect } = require('@playwright/test');
const {
  element, group, connection, draw, frame, labelBox, centre, drag, sent, marked, mark, enabled
} = require('./plan');

const web = id => element(id, { label: `web0${id}` });

// Starts or leaves the edit mode: a new container takes the place of the old one
const toggle = page => page.evaluate(() => {
  const old = cy.container();
  const fresh = old.cloneNode();
  if (old.dataset.edit) {
    delete fresh.dataset.edit;
  } else {
    fresh.dataset.edit = 'edit';
  }

  old.replaceWith(fresh);
  window.cy = window.topology.draw(fresh);
});
// What of the plan is in the view, and how close
const view = page => page.evaluate(() => {
  const { x1, y1, x2, y2 } = cy.elements().renderedBoundingBox();
  const { x1: left, y1: top, w, h } = cy.extent();

  return {
    whole: x1 >= 0 && y1 >= 0 && x2 <= cy.width() && y2 <= cy.height(), width: cy.width(), zoom: cy.zoom(),
    middle: { x: Math.round(left + w / 2), y: Math.round(top + h / 2) }
  };
});
const wide = { edit: true, positions: { 'element:1': { x: 0, y: 0 }, 'element:2': { x: 1500, y: 0 } } };

test('a plan shown whole stays whole when the edit mode ends and starts', async ({ page }) => {
  await draw(page, [web(1), web(2)], wide);
  const editing = await view(page);
  await toggle(page);
  const viewing = await view(page);
  // There is more room for it
  expect(viewing.whole).toBe(true);
  expect(viewing.zoom).toBeGreaterThan(editing.zoom);

  await toggle(page);
  expect(await view(page)).toEqual(editing);
});

test('a view that was zoomed in keeps its zoom and its middle when the edit mode ends', async ({ page }) => {
  await draw(page, [web(1), web(2)], wide);
  await page.evaluate(() => {
    cy.viewport({ zoom: 1.5, pan: { x: 100, y: 200 } });
  });
  const { width, ...before } = await view(page);
  await toggle(page);

  const { width: wider, ...after } = await view(page);
  expect(wider).toBeGreaterThan(width);
  expect(after).toEqual(before);
});

test('marking one element enables Delete and Group', async ({ page }) => {
  await draw(page, [web(1)], { edit: true });
  await mark(page, 'element:1');

  expect(await enabled(page)).toEqual(['delete', 'group']);
});

test('marking two elements enables Connect', async ({ page }) => {
  await draw(page, [web(1), web(2)], { edit: true });
  await mark(page, 'element:1', 'element:2');

  expect(await enabled(page)).toContain('connect');
});

test('two elements that are connected can be disconnected', async ({ page }) => {
  await draw(page, [web(1), web(2), connection(1, 'element:1', 'element:2')], { edit: true });
  await mark(page, 'element:1', 'element:2');
  await expect(page.locator('[data-action=connect]')).toHaveText('Disconnect');
  await page.locator('[data-action=connect]').click();

  expect(await sent(page)).toMatchObject([{ change: 'delete', ids: '["connection:1"]' }]);
});

test('two elements in different groups cannot be grouped', async ({ page }) => {
  await draw(page, [
    group(1, { label: 'DMZ' }), group(2, { label: 'LAN' }),
    element(1, { label: 'web01', parent: 1 }), element(2, { label: 'db01', parent: 2 })
  ], { edit: true });
  await mark(page, 'element:1', 'element:2');

  expect(await enabled(page)).not.toContain('group');
});

test('a marked group enables Ungroup', async ({ page }) => {
  await draw(page, [group(1, { label: 'DMZ' }), element(1, { label: 'web01', parent: 1 })], { edit: true });
  await mark(page, 'group:1');

  expect(await enabled(page)).toContain('ungroup');
});

// A click is marked once Cytoscape knows it is no double click
async function click(page, { left, top, width, height }) {
  await page.mouse.click(left + width / 2, top + height / 2);
  await page.waitForTimeout(500);
}

test('a click on the header of a group marks it', async ({ page }) => {
  await draw(page, [group(1, { label: 'DMZ' }), element(1, { label: 'web01', parent: 1 })], { edit: true });
  await click(page, await labelBox(page, 'group:1', 'header'));

  expect(await marked(page)).toEqual(['group:1']);
});

test('a click on the empty inside of a group does not mark it', async ({ page }) => {
  await draw(page, [group(1, { label: 'DMZ' }), element(1, { label: 'web01', parent: 1 })], { edit: true });
  const { left, top, height } = await frame(page, 'group:1');
  await click(page, { left, top, width: 20, height });

  expect(await marked(page)).toEqual([]);
});

test('the key g groups what is marked', async ({ page }) => {
  await draw(page, [web(1)], { edit: true });
  await mark(page, 'element:1');
  await page.keyboard.press('g');

  expect(await sent(page)).toMatchObject([{ change: 'group', ids: '["element:1"]' }]);
});

test('Ctrl+A marks all but the line that only places a label', async ({ page }) => {
  // The labelled connection is beside the other two, it has such a line
  await draw(page, [
    web(1), web(2), web(3),
    connection(1, 'element:1', 'element:2'), connection(2, 'element:1', 'element:3'),
    connection(3, 'element:2', 'element:3', { label: 'MySQL' })
  ], { edit: true });
  await page.keyboard.press('Control+a');

  const ids = await marked(page);
  expect(ids).toHaveLength(8);
  expect(ids).not.toContain('connection:3:layout');
});

test('Escape unmarks all', async ({ page }) => {
  await draw(page, [web(1), web(2)], { edit: true });
  await mark(page, 'element:1', 'element:2');
  await page.keyboard.press('Escape');

  expect(await marked(page)).toEqual([]);
});

test('Delete and Backspace delete what is marked', async ({ page }) => {
  await draw(page, [web(1)], { edit: true });
  await mark(page, 'element:1');
  await page.keyboard.press('Delete');
  await page.keyboard.press('Backspace');

  expect(await sent(page)).toMatchObject([{ change: 'delete' }, { change: 'delete' }]);
});

test('several dragged together are saved at once', async ({ page }) => {
  await draw(page, [web(1), web(2)], {
    edit: true, positions: { 'element:1': { x: 100, y: 50 }, 'element:2': { x: 100, y: 250 } }
  });
  await mark(page, 'element:1', 'element:2');
  const from = centre(await frame(page, 'element:1'));
  await drag(page, from, { x: from.x + 90, y: from.y + 70 });

  expect(await sent(page, '/layout')).toHaveLength(1);
  expect(await sent(page)).toEqual([]);
});

test('restoring a snapshot forgets the places this browser knows', async ({ page }) => {
  await draw(page, [web(1)], { edit: true, positions: { 'element:1': { x: 100, y: 50 } } });
  await page.evaluate(() => {
    document.body.insertAdjacentHTML('beforeend', `<div id="modal">
      <form action="http://localhost/topology/plan/snapshots?plan=1"><button>Restore</button></form></div>`);
    document.querySelector('#modal form').addEventListener('submit', event => event.preventDefault());
    document.querySelector('#modal form').requestSubmit();
  });

  expect(await page.evaluate(() => [...window.topology.views.values()].map(view => view.positions))).toEqual([{}]);
});

test('keys do nothing while typing in a field', async ({ page }) => {
  await draw(page, [web(1)], { edit: true });
  await mark(page, 'element:1');
  await page.evaluate(() => document.querySelector('.topology-properties').innerHTML = '<input>');
  await page.locator('.topology-properties input').press('g');

  expect(await sent(page)).toEqual([]);
});

test('keys do nothing in the view mode', async ({ page }) => {
  await draw(page, [web(1)]);
  // A key that is taken has its default prevented
  await page.evaluate(() => document.addEventListener('keydown', event => { window.taken = event.defaultPrevented; }));
  await page.keyboard.press('g');

  expect(await page.evaluate(() => window.taken)).toBe(false);
});

test('a click on an element marks it and does not zoom', async ({ page }) => {
  await draw(page, [web(1)], { edit: true });
  const zoom = await page.evaluate(() => cy.zoom());
  await click(page, await frame(page, 'element:1'));

  expect(await marked(page)).toEqual(['element:1']);
  expect(await page.evaluate(() => cy.zoom())).toBe(zoom);
});

test('a click above an element marks it', async ({ page }) => {
  await draw(page, [element(1, { label: 'web01', above: [['load5', '0.3']] })], { edit: true });
  await click(page, await labelBox(page, 'element:1', 'above'));

  expect(await marked(page)).toEqual(['element:1']);
});

test('the properties follow the marking', async ({ page }) => {
  await draw(page, [web(1), web(2)], { edit: true });
  await mark(page, 'element:1');
  await expect(page.locator('.topology-properties')).toHaveText(/^Loaded \/e\?id=1&session=\S+$/);

  await mark(page, 'element:2');
  await expect(page.locator('.topology-properties')).toHaveText('Choose one');
});

test('a change that is not saved is told and the plan loads again', async ({ page }) => {
  await draw(page, [web(1)], { edit: true });
  await page.evaluate(() => {
    window.fetch = () => Promise.resolve({ ok: false, status: 500 });
    document.querySelector('.topology-plan').dataset.failed = 'Not saved';
  });
  await mark(page, 'element:1');
  await page.locator('[data-action=delete]').click();

  await expect.poll(() => page.evaluate(() => window.notices)).toEqual(['Not saved']);
  expect(await page.evaluate(() => window.loaded.at(-1))).toBe('/topology?plan=1');
});

test('keys do nothing below a modal', async ({ page }) => {
  await draw(page, [web(1)], { edit: true });
  await mark(page, 'element:1');
  await page.evaluate(() => document.body.insertAdjacentHTML('beforeend', '<div id="modal" class="active"></div>'));
  await page.keyboard.press('Delete');

  expect(await sent(page)).toEqual([]);
});
