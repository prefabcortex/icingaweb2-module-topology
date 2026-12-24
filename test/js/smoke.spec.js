const { test, expect } = require('@playwright/test');
const { element, group, draw, frame, labelBox, expectInside } = require('./plan');

test('an element shows its label inside its box', async ({ page }) => {
  await draw(page, [element(1, { label: 'Webserver web01', rows: [['requests', '1115']] })]);

  expectInside(await labelBox(page, 'element:1'), await frame(page, 'element:1'));
});

test('a group frames its element and has its header above', async ({ page }) => {
  await draw(page, [group(1, { label: 'DMZ' }), element(1, { label: 'Webserver web01', parent: 1 })]);

  const groupFrame = await frame(page, 'group:1');
  expectInside(await frame(page, 'element:1'), groupFrame);
  const header = await labelBox(page, 'group:1', 'header');
  expect(header.top + header.height).toBeLessThanOrEqual(groupFrame.top + 1);
});
