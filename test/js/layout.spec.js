const { test, expect } = require('@playwright/test');
const { element, group, connection, draw, frame, labelBox, badgesBox, expectInside, expectApart } = require('./plan');

const GROUP_PADDING = 30;
const ROWS = [['load5', '1.64', '/ 8'], ['load15', '1.20', '/ 8']];
const SERVICES = { ok: 3, critical: 1 };

test('two rows above an element stay inside its group', async ({ page }) => {
  await draw(page, [group(1, { label: 'DMZ' }), element(1, { label: 'web01', above: ROWS, parent: 1 })]);

  // The header is above the frame, so inside the frame is below the header
  expectInside(await labelBox(page, 'element:1', 'above'), await frame(page, 'group:1'));
});

test('a problem line and two rows above an element stay inside its group', async ({ page }) => {
  await draw(page, [
    group(1, { label: 'DMZ' }),
    element(1, { label: 'web01', above: ROWS, problem: 'Disk full', parent: 1 })
  ]);

  expectInside(await labelBox(page, 'element:1', 'above'), await frame(page, 'group:1'));
});

test('the badges of an element stay inside its group', async ({ page }) => {
  await draw(page, [group(1, { label: 'DMZ' }), element(1, { label: 'web01', services: SERVICES, parent: 1 })]);

  expectInside(await badgesBox(page, 'element:1'), await frame(page, 'group:1'));
});

test('a group is not much wider than its element', async ({ page }) => {
  await draw(page, [group(1, { label: 'DMZ' }), element(1, { label: 'web01', services: SERVICES, parent: 1 })]);

  const { width } = await frame(page, 'element:1');
  expect((await frame(page, 'group:1')).width).toBeLessThanOrEqual(width + 2 * GROUP_PADDING + 4);
});

// Two elements below each other, the lower one is the second
async function stacked(page, a, b) {
  const [boxA, boxB] = [await frame(page, a), await frame(page, b)];

  return boxA.top < boxB.top ? [a, b] : [b, a];
}

async function expectRowsApart(page, upper, lower) {
  const rows = await labelBox(page, lower, 'above');
  expectApart(rows, await frame(page, upper));
  expectApart(rows, await badgesBox(page, upper));
}

test('going right, rows above an element do not cover the one above it', async ({ page }) => {
  const items = ['element:2', 'element:3'].map(id => element(Number(id.slice(-1)), {
    label: 'web', above: ROWS, services: SERVICES
  }));
  await draw(page, [element(1, { label: 'lb01' }), ...items, connection(1, 'element:1', 'element:2'),
    connection(2, 'element:1', 'element:3')]);

  await expectRowsApart(page, ...await stacked(page, 'element:2', 'element:3'));
});

test('going down, rows above an element do not cover the one above it', async ({ page }) => {
  await draw(page, [
    element(1, { label: 'lb01', services: SERVICES }),
    element(2, { label: 'web01', above: ROWS }),
    connection(1, 'element:1', 'element:2')
  ], { direction: 'down' });

  await expectRowsApart(page, 'element:1', 'element:2');
});

// SHAPES in shapes.js, add a new one here
const shapes = ['junction', 'ellipse', 'hexagon', 'diamond', 'cloud', 'database', 'queue', 'stack', 'shield', 'document',
  'virtual'];

for (const shape of shapes) {
  test(`an element with the shape ${shape} shows its label inside its frame`, async ({ page }) => {
    await draw(page, [element(1, { label: 'Webserver web01', rows: [['requests', '1115']], shape })]);

    expectInside(await labelBox(page, 'element:1'), await frame(page, 'element:1'));
  });
}

test('a group with a long name is as wide as its header', async ({ page }) => {
  await draw(page, [
    group(1, { label: 'A group with a really long name for its elements' }),
    element(1, { label: 'a', parent: 1 })
  ]);

  const header = await labelBox(page, 'group:1', 'header');
  expectInside(await labelBox(page, 'group:1', 'title'), header);
  expect((await frame(page, 'group:1')).width).toBeGreaterThanOrEqual(header.width - 1);
});

test('a group in a group stays inside it and below its header', async ({ page }) => {
  await draw(page, [
    group(1, { label: 'Datacenter' }),
    group(2, { label: 'DMZ', parent: 1 }),
    element(1, { label: 'web01', parent: 2 })
  ]);

  const outer = await frame(page, 'group:1');
  expectInside(await frame(page, 'group:2'), outer);
  expectInside(await labelBox(page, 'group:2', 'header'), outer);
});

test('the label of a connection is apart from its elements', async ({ page }) => {
  await draw(page, [
    element(1, { label: 'web01' }),
    element(2, { label: 'db01' }),
    connection(1, 'element:1', 'element:2', { label: 'MySQL' })
  ]);

  const label = await labelBox(page, 'connection:1');
  expectApart(label, await frame(page, 'element:1'));
  expectApart(label, await frame(page, 'element:2'));
});
