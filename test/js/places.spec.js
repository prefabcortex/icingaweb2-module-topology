const { test, expect } = require('@playwright/test');
const {
  element, group, connection, draw, position, rendered, frame, labelBox, expectInside
} = require('./plan');

const web = (id, more) => element(id, { label: `web0${id}`, ...more });

test('an element is drawn at its saved place', async ({ page }) => {
  await draw(page, [web(1)], { positions: { 'element:1': { x: 100, y: 50 } } });

  expect(await position(page, 'element:1')).toEqual({ x: 100, y: 50 });
});

test('a group frames its elements at their saved places', async ({ page }) => {
  await draw(page, [group(1, { label: 'DMZ' }), web(1, { parent: 1 }), web(2, { parent: 1 })], {
    positions: { 'element:1': { x: 100, y: 50 }, 'element:2': { x: 400, y: 200 } }
  });

  expect(await position(page, 'element:2')).toEqual({ x: 400, y: 200 });
  const outer = await frame(page, 'group:1');
  expectInside(await frame(page, 'element:1'), outer);
  expectInside(await frame(page, 'element:2'), outer);
});

test('the label of a connection without a place goes between its ends', async ({ page }) => {
  await draw(page, [web(1), web(2), connection(1, 'element:1', 'element:2', { label: 'MySQL' })], {
    positions: { 'element:1': { x: 100, y: 50 }, 'element:2': { x: 300, y: 250 } }
  });

  expect(await position(page, 'connection:1')).toEqual({ x: 200, y: 150 });
});

test('an element without a place has the whole plan laid out', async ({ page }) => {
  await draw(page, [web(1), web(2)], { positions: { 'element:1': { x: 100, y: 50 } } });

  expect(await position(page, 'element:1')).not.toEqual({ x: 100, y: 50 });
});

test('the labels follow the view when it zooms and moves', async ({ page }) => {
  await draw(page, [web(1, { above: [['load5', '1.64', '/ 8']] })], {
    positions: { 'element:1': { x: 100, y: 50 } }
  });
  await page.evaluate(() => {
    cy.zoom(2);
    cy.center();
  });
  await rendered(page);

  const box = await frame(page, 'element:1');
  expectInside(await labelBox(page, 'element:1'), box);
  const above = await labelBox(page, 'element:1', 'above');
  expect(above.top + above.height).toBeLessThanOrEqual(box.top + 1);
});

test('a plan bigger than the view is zoomed out to fit', async ({ page }) => {
  await draw(page, [web(1), web(2)], {
    positions: { 'element:1': { x: 0, y: 0 }, 'element:2': { x: 3000, y: 2000 } }
  });

  const [first, second] = [await frame(page, 'element:1'), await frame(page, 'element:2')];
  const view = await page.locator('.topology-plan').boundingBox();
  for (const box of [first, second]) {
    expectInside(box, { left: view.x, top: view.y, width: view.width, height: view.height });
  }
});

test('a small plan is not zoomed in', async ({ page }) => {
  await draw(page, [web(1)], { positions: { 'element:1': { x: 100, y: 50 } } });

  expect(await page.evaluate(() => cy.zoom())).toBe(1);
});
