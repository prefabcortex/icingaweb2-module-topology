const { test, expect } = require('@playwright/test');
const {
  element, group, connection, draw, frame, labelBox, centre, drag, sent, loaded, marked, mark, enabled
} = require('./plan');

const web = id => element(id, { label: `web0${id}` });
// An edit session with something to undo and to redo
const changed = { edit: true, steps: { undo: 1, redo: 2 }, since: 0 };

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

for (const [keys, step] of [
  ['Control+z', 'undo'], ['Control+Shift+z', 'redo'], ['Control+y', 'redo'], ['Meta+z', 'undo']
]) {
  test(`${keys} does the ${step}, then the plan loads again`, async ({ page }) => {
    await draw(page, [web(1)], changed);
    const session = await page.evaluate(() => document.querySelector('.topology-plan').dataset.session);
    await page.keyboard.press(keys);

    expect(await sent(page, '/undo')).toEqual([{ step, session }]);
    await expect.poll(() => loaded(page)).toContain('/topology?plan=1');
  });
}

test('a step locks the plan until it is loaded again, more keys do nothing', async ({ page }) => {
  await draw(page, [web(1)], changed);
  await mark(page, 'element:1');
  await page.keyboard.press('Control+z');
  await page.keyboard.press('Control+z');
  await page.keyboard.press('Control+y');
  await page.keyboard.press('Delete');

  // Icinga's veil, it goes with the content when the plan is loaded again
  await expect(page.locator('#col1 > .content.impact')).toHaveCount(1);
  expect((await sent(page, '/undo')).map(({ step }) => step)).toEqual(['undo']);
  expect(await sent(page)).toEqual([]);
});

test('the buttons undo and redo, one at a time', async ({ page }) => {
  await draw(page, [web(1)], changed);
  // The section with the buttons is folded when the edit mode starts
  await page.click('[data-section=plan] h3 button');
  await page.locator('[data-action=redo]').click();
  await page.keyboard.press('Control+z');

  expect(await sent(page, '/undo')).toMatchObject([{ step: 'redo' }]);
  await expect(page.locator('.topology-undo:disabled')).toHaveCount(2);
});

test('without a step the keys send nothing', async ({ page }) => {
  await draw(page, [web(1)], { edit: true });
  await page.keyboard.press('Control+z');
  await page.keyboard.press('Control+y');

  expect(await sent(page, '/undo')).toEqual([]);
});

test('an edit session undoes only what was changed since it started', async ({ page }) => {
  await draw(page, [web(1)], { edit: true, steps: { undo: 4, redo: 5 } });
  await expect(page.locator('.topology-undo:disabled')).toHaveCount(2);

  // The plan loads again after a change, with the steps the server has then
  const reload = (undo, redo) => page.evaluate(([undo, redo]) => {
    document.querySelector('[data-action=undo]').dataset.step = undo;
    document.querySelector('[data-action=redo]').dataset.step = redo;
    const container = document.querySelector('.topology-plan');
    const fresh = container.cloneNode();
    container.replaceWith(fresh);
    window.topology.draw(fresh);
  }, [undo, redo]);
  await reload(6, 0);
  await expect(page.locator('[data-action=undo]')).toBeEnabled();
  await expect(page.locator('[data-action=redo]')).toBeDisabled();

  await reload(4, 7);
  await expect(page.locator('[data-action=undo]')).toBeDisabled();
  await expect(page.locator('[data-action=redo]')).toBeEnabled();
});

for (const field of ['<select><option>Box</option></select>', '<input type="checkbox">']) {
  test(`Ctrl+Z undoes the last change also in ${field}, other keys do nothing there`, async ({ page }) => {
    await draw(page, [web(1)], changed);
    await mark(page, 'element:1');
    await page.evaluate(field => document.querySelector('.topology-properties').innerHTML = field, field);
    const input = page.locator('.topology-properties > *');
    await input.press('Delete');
    await input.press('Control+z');

    expect(await sent(page)).toEqual([]);
    expect(await sent(page, '/undo')).toMatchObject([{ step: 'undo' }]);
  });
}

test('Ctrl+Z in a field is that of the browser', async ({ page }) => {
  await draw(page, [web(1)], changed);
  await page.evaluate(() => document.querySelector('.topology-properties').innerHTML = '<input>');
  const input = page.locator('.topology-properties input');
  await input.pressSequentially('web');
  await input.press('Control+z');

  await expect(input).toHaveValue('');
  expect(await sent(page, '/undo')).toEqual([]);
});

test('after a drag there is something to undo and nothing to redo', async ({ page }) => {
  await draw(page, [web(1)], { ...changed, positions: { 'element:1': { x: 100, y: 50 } } });
  const from = centre(await frame(page, 'element:1'));
  await drag(page, from, { x: from.x + 90, y: from.y + 70 });

  await expect(page.locator('[data-action=undo]')).toBeEnabled();
  await expect(page.locator('[data-action=redo]')).toBeDisabled();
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

test('undo waits until a change of the properties is shown', async ({ page }) => {
  await draw(page, [web(1)], changed);
  await page.evaluate(() => {
    const saving = $.Deferred();
    window.icinga.loader.requests['topology-properties'] = saving;
    window.saved = () => saving.resolve();
  });
  await page.keyboard.press('Control+z');
  expect(await sent(page, '/undo')).toEqual([]);

  await page.evaluate(() => window.saved());
  await expect.poll(() => sent(page, '/undo')).toMatchObject([{ step: 'undo' }]);
});

test('undo forgets the places this browser knows', async ({ page }) => {
  await draw(page, [group(1, { label: 'DMZ' }), web(1, { parent: 1 })], {
    ...changed, positions: { 'element:1': { x: 100, y: 50 }, 'group:1:corner': { x: 500, y: 400 } }
  });
  await page.keyboard.press('Control+z');

  await expect.poll(() => page.evaluate(() => [...window.topology.views.values()].map(view => view.positions)))
    .toEqual([{}]);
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

test('restoring a snapshot is part of the edit session', async ({ page }) => {
  await draw(page, [web(1)], { edit: true });
  const session = await page.evaluate(() => document.querySelector('.topology-plan').dataset.session);
  const href = await page.locator('.topology-snapshots').getAttribute('href');

  // Icinga opens a modal only for a relative URL
  expect(href).toBe(`/snapshots?plan=1&session=${session}`);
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

test('a longer text of the properties saves them when it was changed', async ({ page }) => {
  await draw(page, [web(1)], { edit: true });
  const saved = await page.evaluate(() => {
    const form = document.createElement('form');
    const text = document.createElement('textarea');
    text.className = 'autosubmit';
    form.append(text);
    document.querySelector('.topology-properties').replaceChildren(form);

    return new Promise(resolve => {
      form.addEventListener('submit', event => {
        event.preventDefault();
        resolve(event.detail.submittedBy === text);
      });
      text.value = 'Changed';
      text.dispatchEvent(new Event('change', { bubbles: true }));
    });
  });

  expect(saved).toBe(true);
});

test('the shapes of the shape field are pictures to choose from, a click chooses like the field', async ({ page }) => {
  await draw(page, [element(1, { label: 'web01' })], { edit: true });
  const changes = await page.evaluate(() => {
    const select = document.createElement('select');
    select.name = 'shape';
    for (const name of ['box', 'cloud', 'junction', 'virtual', 'sample-ticket', 'sample-striped', 'gone-shape']) {
      select.add(new Option('The ' + name, name));
    }

    const properties = document.querySelector('.topology-properties');
    // As in Icinga Web, see Editor.php
    properties.classList.add('container');
    properties.replaceChildren(select);
    window.changes = [];
    $(properties).on('change', 'select', event => window.changes.push(event.currentTarget.value));
    // Twice: the properties are rendered again and again
    window.topology.editor.pictures(properties);
    window.topology.editor.pictures(properties);

    return window.changes;
  });
  const shapes = page.locator('.topology-shapes button');

  await expect(page.locator('.topology-shapes')).toHaveCount(1);
  await expect(shapes).toHaveCount(7);
  await expect(page.locator('.topology-shapes button.active')).toHaveAttribute('title', 'The box');
  // Each picture has something drawn
  expect(await shapes.evaluateAll(buttons => buttons.map(button => {
    const canvas = button.querySelector('canvas');

    return new Set(canvas.getContext('2d').getImageData(0, 0, canvas.width, canvas.height).data).size > 1;
  }))).not.toContain(false);
  expect(changes).toEqual([]);
  // What a shape paints inside is in its picture, in the size of the picture
  expect(await page.evaluate(() => window.sample.inside.width)).toBe(44);

  await shapes.nth(1).click();
  await expect(page.locator('.topology-shapes button.active')).toHaveAttribute('title', 'The cloud');
  expect(await page.evaluate(() => [document.querySelector('select').value, window.changes]))
    .toEqual(['cloud', ['cloud']]);
  // The one that is chosen already saves nothing
  await shapes.nth(1).click();
  expect(await page.evaluate(() => window.changes)).toEqual(['cloud']);
});

test('dragging the edge of a sidebar widens it, by up to 100 pixels', async ({ page }) => {
  await draw(page, [web(1)], { edit: true });
  const width = name => page.locator(`.topology-${name}`).evaluate(sidebar => sidebar.offsetWidth);
  // Drags the grip of a sidebar to the right, or with a negative number to the left
  const pull = async (name, by) => {
    const { x, y, width: w, height } = await page.locator(`.topology-grip[data-sidebar="${name}"]`).boundingBox();
    await drag(page, { x: x + w / 2, y: y + height / 2 }, { x: x + w / 2 + by, y: y + height / 2 });
  };

  const tools = await width('tools');
  await pull('tools', 60);
  expect(await width('tools')).toBe(tools + 60);
  await pull('tools', 200);
  expect(await width('tools')).toBe(tools + 100);
  await pull('tools', -300);
  expect(await width('tools')).toBe(tools);
  // The properties are on the right and grow to the left
  const properties = await width('properties');
  await pull('properties', -60);
  expect(await width('properties')).toBe(properties + 60);
  expect(await page.locator('.topology-grip.active').count()).toBe(0);
});

test('a section of the tools folds by its heading, for as long as the edit mode lasts', async ({ page }) => {
  await draw(page, [web(1)], { edit: true });
  const folded = () => page.locator('.topology-section.folded').evaluateAll(
    sections => sections.map(section => section.dataset.section)
  );
  // The plan is drawn again after a change, with the sections as the server sends them
  const again = () => page.evaluate(() => {
    document.querySelectorAll('.topology-section').forEach(
      section => section.classList.toggle('folded', section.dataset.section === 'plan')
    );
    const old = cy.container();
    const fresh = old.cloneNode();
    old.replaceWith(fresh);
    window.cy = window.topology.draw(fresh);
  });

  expect(await folded()).toEqual(['plan']);
  await page.click('[data-section=plan] h3 button');
  await page.click('[data-section=marked] h3 button');
  expect(await folded()).toEqual(['marked']);
  await expect(page.locator('[data-section=marked] h3 button')).toHaveAttribute('aria-expanded', 'false');
  await expect(page.locator('[data-action=undo]')).toBeVisible();
  await expect(page.locator('[data-action=connect]')).toBeHidden();
  await again();
  expect(await folded()).toEqual(['marked']);

  await toggle(page);
  await again();
  await toggle(page);
  expect(await folded()).toEqual(['plan']);
});
