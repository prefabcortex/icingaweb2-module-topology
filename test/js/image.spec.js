const { test, expect } = require('@playwright/test');
const { element, group, draw, frame, centre, mark, rendered, picture } = require('./plan');

const at = (x, y) => ({ x, y });
const positions = { 'element:1': at(100, 100), 'element:2': at(500, 300) };
const plan = (title = 'web01') => [
  group(1, { label: 'DMZ' }),
  element(1, { label: title, parent: 1, above: [['load5', '0.3']], services: { ok: 3 } }),
  element(2, { label: 'db01', shape: 'database' })
];

// All of the plan with what is drawn around the frames, in the units of the plan
const bounds = page => page.evaluate(() => {
  const { w, h } = cy.elements().boundingBox();

  return { w, h };
});

test('the picture of a plan has all of it, twice as big, with room around it', async ({ page }) => {
  await draw(page, plan(), { positions });
  const { w, h } = await bounds(page);
  const { width, height, colors } = await picture(page);

  expect(Math.abs(width - 2 * (w + 40))).toBeLessThanOrEqual(2);
  expect(Math.abs(height - 2 * (h + 40))).toBeLessThanOrEqual(2);
  expect(colors).toBeGreaterThan(10);
});

test('the picture does not depend on the zoom and the place of the view', async ({ page }) => {
  await draw(page, plan(), { positions });
  const before = await picture(page);
  await page.evaluate(() => {
    cy.zoom(0.3);
    cy.pan({ x: -500, y: 900 });
  });
  await rendered(page);

  expect(await picture(page)).toEqual(before);
});

test('the picture has the texts of the plan', async ({ page }) => {
  await draw(page, plan('web01'), { positions });
  const before = await picture(page);
  await draw(page, plan('web02'), { positions });
  const after = await picture(page);

  expect(after.width).toBe(before.width);
  expect(after.sum).not.toBe(before.sum);
});

test('the picture has nothing of the edit mode: no marking, no corner, no room above an element', async ({ page }) => {
  const sized = { ...positions, 'group:1:corner': at(300, 300) };
  await draw(page, plan(), { positions: sized });
  const view = await picture(page);
  await draw(page, plan(), { positions: sized, edit: true });
  await mark(page, 'element:1', 'element:2', 'group:1');
  await rendered(page);

  expect(await picture(page)).toEqual(view);
  // The plan itself stays as it is
  expect(await page.evaluate(() => cy.$(':selected').length)).toBe(3);
  expect(await page.locator('.topology-picture').count()).toBe(0);
});

test('a plan too big for a canvas gets a smaller picture', async ({ page }) => {
  await draw(page, plan(), { positions });
  const scale = (w, h) => page.evaluate(([w, h]) => require('topology/image').scale(w, h), [w, h]);

  expect(await scale(1000, 500)).toBe(2);
  expect(30000 * await scale(30000, 500)).toBeLessThanOrEqual(16000);
  expect(500 * await scale(500, 30000)).toBeLessThan(16000);
  const both = await scale(15000, 15000);
  expect(15000 * both * 15000 * both).toBeLessThanOrEqual(2e8 + 1);
});

test('the button downloads the picture with the name of the plan', async ({ page }) => {
  await draw(page, plan(), { positions, name: 'Head office: LAN/DMZ' });
  const [download] = await Promise.all([page.waitForEvent('download'), page.locator('.topology-download').click()]);

  expect(download.suggestedFilename()).toBe('Head-office-LAN-DMZ.png');
});

const items = page => page.locator('.topology-menu-item').allTextContents();

test('the right mouse button opens a menu to download the picture or show the whole plan', async ({ page }) => {
  await draw(page, plan(), { positions });
  const { x, y } = centre(await frame(page, 'element:2'));
  await page.mouse.click(x, y, { button: 'right' });

  expect(await items(page)).toEqual(['Download image', 'Show the whole plan']);
  const [download] = await Promise.all([
    page.waitForEvent('download'),
    page.locator('.topology-menu-item', { hasText: 'Download image' }).click()
  ]);
  expect(download.suggestedFilename()).toBe('Plan.png');
  await expect(page.locator('.topology-menu')).toHaveCount(0);
});

test('show the whole plan in the menu fits the view', async ({ page }) => {
  await draw(page, plan(), { positions });
  const fitted = await page.evaluate(() => cy.zoom());
  await page.evaluate(() => { cy.zoom(0.3); });
  await page.mouse.click(900, 650, { button: 'right' });
  await page.locator('.topology-menu-item', { hasText: 'Show the whole plan' }).click();

  await expect.poll(() => page.evaluate(() => cy.zoom())).toBeCloseTo(fitted);
});

test('in the edit mode the menu of an element ends with the download', async ({ page }) => {
  await draw(page, plan(), { positions, edit: true });
  const { x, y } = centre(await frame(page, 'element:2'));
  await page.mouse.click(x, y, { button: 'right' });

  expect(await items(page)).toEqual(['Connect', 'Group', 'Ungroup', 'Delete', 'Download image']);
});
