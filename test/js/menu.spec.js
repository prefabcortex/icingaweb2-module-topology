const { test, expect } = require('@playwright/test');
const { element, draw, frame, centre, sent, marked, mark, enabled } = require('./plan');

const web = id => element(id, { label: `web0${id}` });

async function rightClick(page, id) {
  const { x, y } = centre(await frame(page, id));
  await page.mouse.click(x, y, { button: 'right' });
}

const menu = page => page.locator('.topology-menu');

test('a right click on an element marks it and opens the menu of the buttons', async ({ page }) => {
  await draw(page, [web(1)], { edit: true });
  await rightClick(page, 'element:1');

  expect(await marked(page)).toEqual(['element:1']);
  const items = await page.locator('.topology-menu-item[data-action]:not(:disabled)').evaluateAll(
    list => list.map(item => item.dataset.action).sort()
  );
  expect(items).toEqual(await enabled(page));
});

test('a right click on one of two marked elements keeps both marked', async ({ page }) => {
  await draw(page, [web(1), web(2)], { edit: true });
  await mark(page, 'element:1', 'element:2');
  await rightClick(page, 'element:2');

  expect(await marked(page)).toEqual(['element:1', 'element:2']);
});

test('a click on a menu item presses its button', async ({ page }) => {
  await draw(page, [web(1)], { edit: true });
  await rightClick(page, 'element:1');
  await page.locator('.topology-menu-item[data-action=delete]').click();

  expect(await sent(page)).toMatchObject([{ change: 'delete', ids: '["element:1"]' }]);
});

test('Escape closes the menu', async ({ page }) => {
  await draw(page, [web(1)], { edit: true });
  await rightClick(page, 'element:1');
  await expect(menu(page)).toHaveCount(1);
  await page.keyboard.press('Escape');

  await expect(menu(page)).toHaveCount(0);
});

test('a click beside the menu closes it', async ({ page }) => {
  await draw(page, [web(1)], { edit: true });
  await rightClick(page, 'element:1');
  await expect(menu(page)).toHaveCount(1);
  await page.mouse.click(300, 700);

  await expect(menu(page)).toHaveCount(0);
});
