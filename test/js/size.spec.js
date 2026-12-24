const { test, expect } = require('@playwright/test');
const { element, group, draw, frame, labelBox, position, sent, centre, drag, expectInside } = require('./plan');

const at = (x, y) => ({ x, y });
// The corner and the frame of the group are a few wide
const near = (received, expected) => expect(Math.abs(received - expected)).toBeLessThanOrEqual(3);
const dmz = [group(1, { label: 'DMZ' }), element(1, { label: 'web01', parent: 1 })];

// The right and bottom of the frame of a group, in the units of the plan
const corner = page => page.evaluate(() => {
  const group = cy.getElementById('group:1');

  return { x: group.position('x') + group.outerWidth() / 2, y: group.position('y') + group.outerHeight() / 2 };
});

test('dragging the corner of a group makes it bigger, that is saved', async ({ page }) => {
  await draw(page, dmz, { edit: true, positions: { 'element:1': at(300, 100) } });
  const before = await frame(page, 'group:1');
  const from = centre(await labelBox(page, 'group:1', 'corner'));
  await drag(page, from, at(from.x + 100, from.y + 80));

  const after = await frame(page, 'group:1');
  near(after.width, before.width + 100);
  near(after.height, before.height + 80);
  near(after.left, before.left);
  near(after.top, before.top);
  const [saved] = await sent(page, '/layout');
  expect(JSON.parse(saved.positions)).toHaveProperty(['group:1:corner']);
});

test('a group keeps its size when drawn again', async ({ page }) => {
  await draw(page, dmz, { edit: true, positions: { 'element:1': at(300, 100), 'group:1:corner': at(600, 400) } });

  // The corner is inside, the padding around it
  const { x, y } = await corner(page);
  near(x, 600 + 30);
  near(y, 400 + 30);
});

test('a group gets no smaller than what is in it, then it needs no corner', async ({ page }) => {
  await draw(page, dmz, { edit: true, positions: { 'element:1': at(300, 100), 'group:1:corner': at(600, 400) } });
  const from = centre(await labelBox(page, 'group:1', 'corner'));
  await drag(page, from, at(from.x - 600, from.y - 600));

  expectInside(await frame(page, 'element:1'), await frame(page, 'group:1'));
  expect(await page.evaluate(() => cy.$('.corner').length)).toBe(0);
  const [saved] = await sent(page, '/layout');
  expect(JSON.parse(saved.positions)).not.toHaveProperty(['group:1:corner']);
});

test('a group dragged by its header takes its size along', async ({ page }) => {
  await draw(page, dmz, { edit: true, positions: { 'element:1': at(300, 100), 'group:1:corner': at(600, 400) } });
  const zoom = await page.evaluate(() => cy.zoom());
  const from = centre(await labelBox(page, 'group:1', 'header'));
  await drag(page, from, at(from.x + 50, from.y + 50));

  const moved = await position(page, 'group:1:corner');
  expect(moved.x).toBeCloseTo(600 + 50 / zoom);
  expect(moved.y).toBeCloseTo(400 + 50 / zoom);
});

test('resetting the layout forgets the size', async ({ page }) => {
  await draw(page, dmz, { edit: true, positions: { 'element:1': at(300, 100), 'group:1:corner': at(600, 400) } });
  await page.evaluate(() => new Promise(resolve => {
    cy.one('layoutstop', () => resolve());
    window.topology.editor.onReset({ data: { self: window.topology.editor }, currentTarget: cy.container() });
  }));

  expect(await page.evaluate(() => cy.$('.corner').length)).toBe(0);
  const [saved] = await sent(page, '/layout');
  expect(JSON.parse(saved.positions)).not.toHaveProperty(['group:1:corner']);
});

test('only the edit mode has the corner of a group', async ({ page }) => {
  await draw(page, dmz, { positions: { 'element:1': at(300, 100), 'group:1:corner': at(600, 400) } });

  expect(await labelBox(page, 'group:1', 'corner')).toBeNull();
  // The size is kept
  near((await corner(page)).x, 630);
});

test('an empty group has no corner', async ({ page }) => {
  await draw(page, [...dmz, group(2, { label: 'LAN' })], { edit: true });

  expect(await labelBox(page, 'group:1', 'corner')).not.toBeNull();
  expect(await labelBox(page, 'group:2', 'corner')).toBeNull();
});
