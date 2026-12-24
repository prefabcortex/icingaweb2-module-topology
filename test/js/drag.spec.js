const { test, expect } = require('@playwright/test');
const { element, group, connection, draw, frame, labelBox, position, sent, centre, drag } = require('./plan');

const web = (id, more) => element(id, { label: `web0${id}`, ...more });
const at = (x, y) => ({ x, y });

test('dragging an element saves its new place', async ({ page }) => {
  await draw(page, [web(1)], { edit: true, positions: { 'element:1': at(100, 50) } });
  const from = centre(await frame(page, 'element:1'));
  await drag(page, from, at(from.x + 80, from.y));

  const [saved, ...none] = await sent(page, '/layout');
  expect(none).toEqual([]);
  expect(JSON.parse(saved.positions)['element:1'].x).toBeCloseTo(180);
});

test('dragging an element into a group moves it there', async ({ page }) => {
  await draw(page, [group(1, { label: 'DMZ' }), web(1), web(2, { parent: 1 })], {
    edit: true, positions: { 'element:1': at(100, 50), 'element:2': at(100, 300) }
  });
  await drag(page, centre(await frame(page, 'element:1')), centre(await frame(page, 'group:1')));

  expect(await sent(page)).toMatchObject([{ change: 'move', ids: '["element:1"]', group: '1' }]);
});

test('a dragged element follows the mouse exactly, there and back', async ({ page }) => {
  await draw(page, [web(1), web(2)], { edit: true, positions: { 'element:1': at(100, 100), 'element:2': at(400, 200) } });
  const from = centre(await frame(page, 'element:2'));
  await page.mouse.move(from.x, from.y);
  await page.mouse.down();
  await page.mouse.move(from.x - 100, from.y - 40, { steps: 10 });
  await page.mouse.move(from.x, from.y, { steps: 10 });
  await page.mouse.up();

  expect(await position(page, 'element:2')).toEqual({ x: 400, y: 200 });
});

test('dragging an element beyond its group keeps it there, the group grows', async ({ page }) => {
  await draw(page, [group(1, { label: 'DMZ' }), web(1, { parent: 1 }), web(2, { parent: 1 })], {
    edit: true, positions: { 'element:1': at(300, 100), 'element:2': at(300, 250) }
  });
  const from = centre(await frame(page, 'element:1'));
  await drag(page, from, at(from.x + 300, from.y));

  expect(await sent(page)).toEqual([]);
  const zoom = await page.evaluate(() => cy.zoom());
  expect(JSON.parse((await sent(page, '/layout'))[0].positions)['element:1'].x).toBeCloseTo(300 + 300 / zoom);
});

test('dragging an element with Shift out of its group moves it out', async ({ page }) => {
  await draw(page, [group(1, { label: 'DMZ' }), web(1, { parent: 1 })], {
    edit: true, positions: { 'element:1': at(300, 100) }
  });
  const from = centre(await frame(page, 'element:1'));
  await drag(page, from, at(from.x - 200, from.y), { shift: true });

  expect(await sent(page)).toMatchObject([{ change: 'move', ids: '["element:1"]', group: '' }]);
});

test('dragging an element from one group into another moves it there, marked while dragging', async ({ page }) => {
  await draw(page, [group(1, { label: 'DMZ' }), group(2, { label: 'LAN' }), web(1, { parent: 1 }), web(2, { parent: 2 })], {
    edit: true, positions: { 'element:1': at(100, 100), 'element:2': at(500, 300) }
  });
  const target = () => page.evaluate(() => cy.$('.target').map(node => node.id()));
  let during = null;
  await drag(page, centre(await frame(page, 'element:1')), centre(await frame(page, 'group:2')), {
    during: async () => { during = await target(); }
  });

  expect(during).toEqual(['group:2']);
  expect(await target()).toEqual([]);
  expect(await sent(page)).toMatchObject([{ change: 'move', ids: '["element:1"]', group: '2' }]);
});

// The middle of web02 ends this far on the screen from that of web01, below it
async function dragBelow(page, elements, off, options) {
  await draw(page, elements, { edit: true, positions: { 'element:1': at(100, 100), 'element:2': at(400, 200) } });
  const target = centre(await frame(page, 'element:1'));
  const from = centre(await frame(page, 'element:2'));
  await drag(page, from, at(from.x - 150, target.y + off), options);

  return (await position(page, 'element:2')).y;
}

test('a dragged element snaps in line with one it is connected to', async ({ page }) => {
  const y = await dragBelow(page, [web(1), web(2), connection(1, 'element:1', 'element:2')], 12);

  expect(y).toBe(100);
  expect(JSON.parse((await sent(page, '/layout'))[0].positions)['element:2'].y).toBe(100);
});

test('a dragged element snaps in line with any other one from closer', async ({ page }) => {
  expect(await dragBelow(page, [web(1), web(2)], 6)).toBe(100);
});

test('a dragged element does not snap to one not connected from as far as to a connected one', async ({ page }) => {
  expect(await dragBelow(page, [web(1), web(2)], 12)).not.toBe(100);
});

test('a dragged element snaps to one it is connected to before a closer one', async ({ page }) => {
  await draw(page, [web(1), web(2), web(3), connection(1, 'element:1', 'element:2')], {
    edit: true, positions: { 'element:1': at(100, 100), 'element:2': at(400, 250), 'element:3': at(700, 108) }
  });
  const zoom = await page.evaluate(() => cy.zoom());
  const one = centre(await frame(page, 'element:1'));
  const from = centre(await frame(page, 'element:2'));
  // 10 below the middle of web01, 2 below that of web03
  await drag(page, from, at(from.x - 10, one.y + 10 * zoom));

  expect((await position(page, 'element:2')).y).toBe(100);
});

test('of two about as wide, only the middle snaps', async ({ page }) => {
  await draw(page, [web(1), web(2)], { edit: true, positions: { 'element:1': at(100, 100), 'element:2': at(400, 300) } });
  // web01 is 6 wider: the sides of web02 snap 3 inside of those of web01, or the middles to each other
  await page.evaluate(() => {
    cy.getElementById('element:1').style('width', cy.getElementById('element:2').width() + 6);
  });
  const one = await frame(page, 'element:1');
  const two = await frame(page, 'element:2');
  const from = centre(two);
  // The left of web02 1 right of that of web01, closer than its middle
  await drag(page, from, at(from.x - (two.left - one.left) + 1, from.y - 100));

  expect((await position(page, 'element:2')).x).toBe(100);
});

test('with Shift, a dragged element does not snap', async ({ page }) => {
  const y = await dragBelow(page, [web(1), web(2), connection(1, 'element:1', 'element:2')], 6, { shift: true });

  expect(y).not.toBe(100);
});

test('while it snaps, the line is shown and the one it snapped to is marked', async ({ page }) => {
  const shown = () => page.evaluate(() => ({
    guides: document.querySelectorAll('.topology-guide').length,
    snapped: cy.$('.snapped').map(node => node.id())
  }));
  let during = null;
  await dragBelow(page, [web(1), web(2)], 3, { during: async () => { during = await shown(); } });

  expect(during.guides).toBeGreaterThan(0);
  expect(during.snapped).toEqual(['element:1']);
  expect(await shown()).toEqual({ guides: 0, snapped: [] });
});

test('dragging a group by its header moves its elements along', async ({ page }) => {
  await draw(page, [group(1, { label: 'DMZ' }), web(1, { parent: 1 })], {
    edit: true, positions: { 'element:1': at(300, 100) }
  });
  const from = centre(await labelBox(page, 'group:1', 'header'));
  await drag(page, from, at(from.x + 60, from.y + 40));

  const zoom = await page.evaluate(() => cy.zoom());
  const { x, y } = await position(page, 'element:1');
  expect(x).toBeCloseTo(300 + 60 / zoom);
  expect(y).toBeCloseTo(100 + 40 / zoom);
  expect(await sent(page, '/layout')).toHaveLength(1);
});

test('a group dragged by its header snaps as well', async ({ page }) => {
  await draw(page, [group(1, { label: 'DMZ' }), web(1, { parent: 1 }), web(2)], {
    edit: true, positions: { 'element:1': at(300, 100), 'element:2': at(100, 400) }
  });
  const zoom = await page.evaluate(() => cy.zoom());
  const from = centre(await labelBox(page, 'group:1', 'header'));
  await drag(page, from, at(from.x - 200 * zoom + 5, from.y));

  expect((await position(page, 'element:1')).x).toBe(100);
});

test('a host dropped on a group adds an element there', async ({ page }) => {
  await draw(page, [group(1, { label: 'DMZ' }), web(1, { parent: 1 })], {
    edit: true, positions: { 'element:1': at(300, 100) }
  });
  const { x, y } = centre(await frame(page, 'group:1'));
  await page.locator('.topology-plan').evaluate((plan, { x, y }) => {
    const data = new DataTransfer();
    data.setData('topology/host', JSON.stringify({ host: 'web05', type: '' }));
    plan.dispatchEvent(new DragEvent('drop', { dataTransfer: data, clientX: x, clientY: y, bubbles: true, cancelable: true }));
  }, { x, y });

  expect(await sent(page, '/add')).toMatchObject([{ host: 'web05', type: '', group: '1' }]);
});
