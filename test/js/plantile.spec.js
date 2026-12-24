const { test, expect } = require('@playwright/test');
const { draw, element, frame, colors, planColor, loaded, centre, marked } = require('./plan');

// A plan as an element of another plan, see PlanElement.php and plantile.js

const SCRIPTS = { scripts: ['topology/plantile'] };
const at = (x, y) => ({ x, y });
const tile = (id, content, more = {}) => element(id, { label: '', type: 'topology-plan', content, ...more });
const size = (page, id) => page.evaluate(id => [cy.getElementById(id).width(), cy.getElementById(id).height()], id);
// A color of the theme as the canvas has it: 0xAABBGGRR
const pixel = async (page, name) => {
  const [r, g, b] = (await planColor(page, name)).match(/\d+/g).map(Number);

  return (0xff000000 | (b << 16) | (g << 8) | r) >>> 0;
};
const click = async (page, id) => page.mouse.click(...Object.values(centre(await frame(page, id))));

test('a plan with problems is higher than one without: it has their badges', async ({ page }) => {
  await draw(page, [
    tile(1, { name: 'Berlin', critical: 4, warning: 2 }), tile(2, { name: 'Nürnberg', critical: 0, warning: 0 }),
    tile(3, { hint: 'This plan is gone' })
  ], { ...SCRIPTS, positions: { 'element:1': at(150, 150), 'element:2': at(400, 150), 'element:3': at(650, 150) } });
  const [critical, warning] = [await pixel(page, 'critical'), await pixel(page, 'warning')];
  const all = async id => new Set(await colors(page, await frame(page, id)));

  expect((await size(page, 'element:1'))[0]).toBe(170);
  expect((await size(page, 'element:1'))[1]).toBeGreaterThan((await size(page, 'element:2'))[1]);
  expect((await size(page, 'element:3'))[1]).toBeGreaterThan((await size(page, 'element:2'))[1]);
  expect(await all('element:1')).toContain(critical);
  expect(await all('element:1')).toContain(warning);
  expect(await all('element:2')).not.toContain(critical);
  expect(await all('element:2')).not.toContain(warning);
});

test('a click on a plan opens it in place of the plan that is shown', async ({ page }) => {
  await draw(page, [tile(1, { name: 'Berlin' }, { url: '/topology?plan=7' })], SCRIPTS);
  await click(page, 'element:1');

  await expect.poll(() => loaded(page)).toEqual(['/topology?plan=7']);
  expect(await page.evaluate(() => cy.zoom())).toBe(1);
});

test('a double click on a plan opens it as well', async ({ page }) => {
  await draw(page, [tile(1, { name: 'Berlin' }, { url: '/topology?plan=7' })], SCRIPTS);
  await page.mouse.dblclick(...Object.values(centre(await frame(page, 'element:1'))));

  expect(await loaded(page)).toEqual(['/topology?plan=7']);
});

test('in the edit mode a click marks a plan and opens nothing', async ({ page }) => {
  await draw(page, [tile(1, { name: 'Berlin' }, { url: '/topology?plan=7' })], { ...SCRIPTS, edit: true });
  await click(page, 'element:1');

  await expect.poll(() => marked(page)).toEqual(['element:1']);
  expect((await loaded(page)).filter(url => url.startsWith('/topology'))).toEqual([]);
});

test('a plan with content that is not what it expects is still drawn', async ({ page }) => {
  const logged = [];
  page.on('console', message => message.type() === 'error' && logged.push(message.text()));
  page.on('pageerror', error => logged.push(error.message));
  const odd = [
    {}, { name: 7, critical: 'many', warning: -3 }, { name: 'n'.repeat(300), critical: 1e12, hint: 5 },
    { name: '<img src=x onerror=alert(1)>', hint: '<b>gone</b>' }
  ];
  await draw(page, odd.map((content, i) => tile(i + 1, content)), {
    ...SCRIPTS, positions: Object.fromEntries(odd.map((content, i) => [`element:${i + 1}`, at(130 + i * 240, 150)]))
  });

  for (const id of odd.map((content, i) => `element:${i + 1}`)) {
    expect((await size(page, id))[0], id).toBe(170);
  }

  expect(await page.locator('img, b').count()).toBe(0);
  expect(logged).toEqual([]);
});
