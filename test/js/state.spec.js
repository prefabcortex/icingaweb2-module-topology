const { test, expect } = require('@playwright/test');
const { element, group, connection, draw, node, lines, badgeCounts, borderColor, planColor, frame } = require('./plan');

test('a collapsed group is drawn as a tile without its elements', async ({ page }) => {
  await draw(page, [group(1, { label: 'DMZ' }), element(1, { label: 'web01', parent: 1 })], { collapse: [1] });

  expect((await node(page, 'group:1')).tile).toBe(true);
  expect((await node(page, 'element:1')).found).toBe(false);
});

test('a collapsed group has the worst state of its elements', async ({ page }) => {
  await draw(page, [
    group(1, { label: 'DMZ' }),
    element(1, { label: 'web01', parent: 1, state: 'up', severity: 0 }),
    element(2, { label: 'web02', parent: 1, state: 'down', severity: 64 })
  ], { collapse: [1] });

  expect((await node(page, 'group:1')).state).toBe('down');
});

// Icinga's severity is lower for a handled problem, the tile takes the one with the higher severity
test('a collapsed group shows an unhandled problem rather than a handled one of the same state', async ({ page }) => {
  await draw(page, [
    group(1, { label: 'DMZ' }),
    element(1, { label: 'web01', parent: 1, state: 'down', severity: 32, handled: true }),
    element(2, { label: 'web02', parent: 1, state: 'down', severity: 64 })
  ], { collapse: [1] });

  const tile = await node(page, 'group:1');
  expect(tile.state).toBe('down');
  expect(tile.handled).toBeUndefined();
});

test('a tile shows the badges of all services in its group, summed', async ({ page }) => {
  await draw(page, [
    group(1, { label: 'DMZ' }),
    element(1, { label: 'web01', parent: 1, services: { ok: 3, critical: 1 } }),
    element(2, { label: 'web02', parent: 1, services: { ok: 2 } })
  ], { collapse: [1] });

  // The badges come in the order of label.js: critical, then ok
  expect(await badgeCounts(page, 'group:1')).toEqual(['1', '5']);
});

test('a connection to an element in a collapsed group goes to the tile', async ({ page }) => {
  await draw(page, [
    element(1, { label: 'lb01' }),
    group(1, { label: 'DMZ' }),
    element(2, { label: 'web01', parent: 1 }),
    connection(1, 'element:1', 'element:2')
  ], { collapse: [1] });

  expect(await lines(page)).toEqual(['element:1>group:1']);
});

test('two connections into a collapsed group become one line', async ({ page }) => {
  await draw(page, [
    element(1, { label: 'lb01' }),
    group(1, { label: 'DMZ' }),
    element(2, { label: 'web01', parent: 1 }),
    element(3, { label: 'web02', parent: 1 }),
    connection(1, 'element:1', 'element:2'),
    connection(2, 'element:1', 'element:3')
  ], { collapse: [1] });

  expect(await lines(page)).toEqual(['element:1>group:1']);
});

test('of two collapsed groups in each other the outer one is the tile', async ({ page }) => {
  await draw(page, [
    group(1, { label: 'Datacenter' }),
    group(2, { label: 'DMZ', parent: 1 }),
    element(1, { label: 'web01', parent: 2 })
  ], { collapse: [1, 2] });

  expect((await node(page, 'group:1')).tile).toBe(true);
  expect((await node(page, 'group:2')).found).toBe(false);
});

test('the label of a connection is a node between its two lines', async ({ page }) => {
  await draw(page, [
    element(1, { label: 'web01' }),
    element(2, { label: 'db01' }),
    connection(1, 'element:1', 'element:2', { label: 'MySQL' })
  ]);

  expect(await lines(page)).toEqual(['element:1>connection:1', 'connection:1>element:2']);
  const [from, between, to] = await Promise.all(['element:1', 'connection:1', 'element:2'].map(async id => {
    const { left, width } = await frame(page, id);

    return left + width / 2;
  }));
  expect(between).toBeGreaterThan(from);
  expect(between).toBeLessThan(to);
});

test('focus on problems fades an element that is fine', async ({ page }) => {
  await draw(page, [
    element(1, { label: 'web01', state: 'up', severity: 0 }),
    element(2, { label: 'web02', state: 'down', severity: 64 })
  ], { focus: true });

  expect((await node(page, 'element:1')).faded).toBe(true);
  expect((await node(page, 'element:2')).faded).toBe(false);
});

test('focus on problems keeps an element with a problem service although its host is up', async ({ page }) => {
  await draw(page, [
    element(1, { label: 'web01', state: 'up', severity: 0, services: { critical: 1 } }),
    element(2, { label: 'web02', state: 'up', severity: 0, services: { ok: 3 } })
  ], { focus: true });

  expect((await node(page, 'element:1')).faded).toBe(false);
  expect((await node(page, 'element:2')).faded).toBe(true);
});

test('the state of an element colors its border', async ({ page }) => {
  await draw(page, [element(1, { label: 'web01', state: 'down', severity: 64 })]);

  expect(await borderColor(page, 'element:1')).toBe(await planColor(page, 'down'));
});
