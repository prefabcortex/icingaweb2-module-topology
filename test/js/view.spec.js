const { test, expect } = require('@playwright/test');
const { element, group, connection, draw, frame, labelBox, loaded, centre } = require('./plan');

const web = (id, more) => element(id, { label: `web0${id}`, ...more });

test('a click on an element zooms towards it', async ({ page }) => {
  await draw(page, [web(1)]);
  await page.mouse.click(...Object.values(centre(await frame(page, 'element:1'))));

  // Cytoscape waits for a double click, then the zoom takes 300 ms
  await expect.poll(() => page.evaluate(() => cy.zoom())).toBeCloseTo(1.5);
});

test('a click on the button of a group collapses it', async ({ page }) => {
  await draw(page, [group(1, { label: 'DMZ' }), web(1, { parent: 1 })]);
  await page.mouse.click(...Object.values(centre(await labelBox(page, 'group:1', 'button'))));

  await expect.poll(() => loaded(page)).toEqual(['/topology?plan=1&collapse=1']);
});

test('a click on a tile expands it', async ({ page }) => {
  await draw(page, [group(1, { label: 'DMZ' }), web(1, { parent: 1 })], { collapse: [1] });
  await page.mouse.click(...Object.values(centre(await frame(page, 'group:1'))));

  await expect.poll(() => loaded(page)).toEqual(['/topology?plan=1']);
});

test('a double click on an element opens its URL', async ({ page }) => {
  await draw(page, [web(1, { url: '/host/1' })]);
  await page.mouse.dblclick(...Object.values(centre(await frame(page, 'element:1'))));

  expect(await loaded(page)).toEqual(['/host/1']);
});

test('a double click on an element without a URL zooms towards it', async ({ page }) => {
  await draw(page, [web(1)]);
  await page.mouse.dblclick(...Object.values(centre(await frame(page, 'element:1'))));

  await expect.poll(() => page.evaluate(() => cy.zoom())).toBeCloseTo(1.5);
  expect(await loaded(page)).toEqual([]);
});

test('the mouse on an element fades what is not connected to it', async ({ page }) => {
  await draw(page, [
    web(1, { url: '/host/1' }), web(2), web(3),
    connection(1, 'element:1', 'element:2')
  ]);
  await page.mouse.move(...Object.values(centre(await frame(page, 'element:1'))));

  const faded = id => page.evaluate(id => cy.getElementById(id).hasClass('faded'), id);
  await expect.poll(() => faded('element:3')).toBe(true);
  expect(await faded('element:2')).toBe(false);
});
