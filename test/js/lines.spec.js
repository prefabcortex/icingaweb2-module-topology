const { test, expect } = require('@playwright/test');
const { element, connection, draw, frame, endpoints, expectOnBorder, centre } = require('./plan');

const web = (id, more) => element(id, { label: `web0${id}`, ...more });

// The replication: web01 is connected to both, and db01 to db02, so that line goes beside them
const replication = [
  element(1, { label: 'web01' }), element(2, { label: 'db01' }), element(3, { label: 'db02' }),
  connection(1, 'element:1', 'element:2'),
  connection(2, 'element:1', 'element:3'),
  connection(3, 'element:2', 'element:3')
];

test('going right, the replication line is beside the databases, one below the other', async ({ page }) => {
  await draw(page, replication);

  expect(await page.evaluate(() => cy.getElementById('connection:3').hasClass('beside'))).toBe(true);
  const [db01, db02] = [await frame(page, 'element:2'), await frame(page, 'element:3')];
  expect(Math.abs(centre(db01).x - centre(db02).x)).toBeLessThanOrEqual(3);
});

test('going down, the replication line is beside the databases, in one row', async ({ page }) => {
  await draw(page, replication, { direction: 'down' });

  const [db01, db02] = [await frame(page, 'element:2'), await frame(page, 'element:3')];
  expect(Math.abs(centre(db01).y - centre(db02).y)).toBeLessThanOrEqual(3);
});

for (const [lines, style] of [['straight', 'straight'], ['curved', 'round-taxi'], ['angular', 'taxi']]) {
  test(`the lines are ${lines}`, async ({ page }) => {
    await draw(page, [web(1), web(2), connection(1, 'element:1', 'element:2')], { lines });

    expect(await page.evaluate(() => cy.getElementById('connection:1').style('curve-style'))).toBe(style);
  });
}

for (const [shape, border] of [[undefined, 'box'], ['cloud', 'ellipse']]) {
  test(`a line ends on the border of its ${border}`, async ({ page }) => {
    await draw(page, [web(1, { shape }), web(2, { shape }), connection(1, 'element:1', 'element:2')]);

    const { source, target } = await endpoints(page, 'connection:1');
    expectOnBorder(source, await frame(page, 'element:1'), border);
    expectOnBorder(target, await frame(page, 'element:2'), border);
  });
}

test('going right, an angular line leaves an element on its side', async ({ page }) => {
  await draw(page, [web(1), web(2), connection(1, 'element:1', 'element:2')], {
    lines: 'angular', positions: { 'element:1': { x: 0, y: 0 }, 'element:2': { x: 400, y: 300 } }
  });

  const { source } = await endpoints(page, 'connection:1');
  const box = await frame(page, 'element:1');
  expect(source.x).toBeCloseTo(box.left + box.width, 0);
  expect(source.y).toBeCloseTo(centre(box).y, 0);
});
