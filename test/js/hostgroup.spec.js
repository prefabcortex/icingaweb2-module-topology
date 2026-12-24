const { test, expect } = require('@playwright/test');
const { draw, element, frame, colors, picture, planColor } = require('./plan');

// A host group as one element, see HostGroupElement.php and hostgroup.js

const SCRIPTS = { scripts: ['topology/hostgroup'] };
const at = (x, y) => ({ x, y });
const tile = (id, content, more = {}) => element(id, {
  label: '', type: 'topology-hostgroup', content, sized: true, ...more
});
const board = {
  name: 'Webservers', count: '20 hosts', servicesLabel: 'Services', total: 20,
  hosts: [['down', 5], ['up', 15]], services: [['critical', 2], ['warning-handled', 1]],
  list: [['Web 7', 'down'], ['Web 9', 'down']], more: 3
};
const size = (page, id) => page.evaluate(id => [cy.getElementById(id).width(), cy.getElementById(id).height()], id);
// A color of the theme as the canvas has it: 0xAABBGGRR
const pixel = async (page, name) => {
  const [r, g, b] = (await planColor(page, name)).match(/\d+/g).map(Number);

  return (0xff000000 | (b << 16) | (g << 8) | r) >>> 0;
};
const errors = page => {
  const all = [];
  page.on('console', message => message.type() === 'error' && all.push(message.text()));
  page.on('pageerror', error => all.push(error.message));

  return all;
};

test('a tile is as high as what it shows: the list and the services add to it', async ({ page }) => {
  await draw(page, [
    tile(1, board), tile(2, { ...board, list: [], more: 0 }), tile(3, { ...board, list: [], more: 0, services: undefined }),
    tile(4, { name: 'gone', hint: 'No such host group' }), tile(5, board), tile(6, board)
  ], { ...SCRIPTS, positions: {
    'element:1': at(120, 120), 'element:2': at(370, 120), 'element:3': at(620, 120), 'element:4': at(120, 350),
    'element:5': at(370, 350), 'element:5:size': at(60, 20), 'element:6': at(650, 350), 'element:6:size': at(300, 300)
  } });
  const heights = await Promise.all([1, 2, 3, 4].map(async id => (await size(page, `element:${id}`))[1]));

  expect((await size(page, 'element:1'))[0]).toBe(210);
  expect(heights[0]).toBeGreaterThan(heights[1]);
  expect(heights[1]).toBeGreaterThan(heights[2]);
  expect(heights[2]).toBeGreaterThan(heights[3]);
  // Sized too small: as narrow as it can get and still as high as its rows. Sized bigger: as the user wants.
  expect((await size(page, 'element:5'))[0]).toBe(150);
  expect((await size(page, 'element:5'))[1]).toBeGreaterThanOrEqual(heights[0]);
  expect(await size(page, 'element:6')).toEqual([300, 300]);
});

test('the bar has the states by their part, the worst on the left', async ({ page }) => {
  await draw(page, [tile(1, board), tile(2, { ...board, hosts: [['down', 1], ['up', 499]], total: 500 })], {
    ...SCRIPTS, positions: { 'element:1': at(150, 150), 'element:2': at(450, 150) }
  });
  const [down, up] = [await pixel(page, 'down'), await pixel(page, 'up')];
  const zoom = await page.evaluate(() => cy.zoom());
  // The bar is 190 wide, from 10 on, and 8 high below the title
  const bar = async (id, from, width) => {
    const box = await frame(page, id);

    return new Set(await colors(page, {
      left: box.left + from * zoom, top: box.top + 33 * zoom, width: width * zoom, height: 2 * zoom
    }));
  };

  expect(await bar('element:1', 14, 36)).toEqual(new Set([down]));
  expect(await bar('element:1', 70, 120)).toEqual(new Set([up]));
  // One host of 500 that is down is still seen
  expect(await bar('element:2', 10, 4)).toContain(down);
  expect(await bar('element:2', 20, 170)).toEqual(new Set([up]));
});

test('the problems of the services are badges in their colors, without problems there is none', async ({ page }) => {
  const fine = { ...board, hosts: [['up', 20]], list: [], more: 0 };
  await draw(page, [tile(1, fine), tile(2, { ...fine, services: [] })], {
    ...SCRIPTS, positions: { 'element:1': at(150, 150), 'element:2': at(450, 150) }
  });
  const [critical, ok] = [await pixel(page, 'critical'), await pixel(page, 'ok')];
  const all = async id => new Set(await colors(page, await frame(page, id)));

  expect(await all('element:1')).toContain(critical);
  expect(await all('element:2')).not.toContain(critical);
  expect(await all('element:2')).toContain(ok);
});

test('a tile with content that is not what it expects is still drawn', async ({ page }) => {
  const logged = errors(page);
  const odd = [
    {}, { hint: 'Choose a host group' }, { name: 'x', hosts: 'many', services: 7, list: 'no', more: 'x' },
    { name: 'n'.repeat(300), count: 'c'.repeat(100), hosts: [['up', 1e9], ['bogus', 5], ['down', -3], 7], services: [['critical', 123456789]], list: [['h'.repeat(300), 'down'], 5], more: 1e12 },
    { name: '<img src=x onerror=alert(1)>', count: '<b>1</b>', hosts: [['up', 1]], list: [['<script>alert(1)</script>', 'down']], hint: undefined }
  ];
  await draw(page, odd.map((content, i) => tile(i + 1, content)), {
    ...SCRIPTS, positions: Object.fromEntries(odd.map((content, i) => [`element:${i + 1}`, at(130 + i * 240, 150)]))
  });

  for (const id of odd.map((content, i) => `element:${i + 1}`)) {
    expect((await size(page, id))[0], id).toBe(210);
  }

  expect(await page.locator('img, b').count()).toBe(0);
  expect(logged).toEqual([]);
});

test('a host group is in the picture of the plan', async ({ page }) => {
  await draw(page, [element(1, { label: 'web01' })], { positions: { 'element:1': at(0, 0) } });
  const plain = await picture(page);
  await draw(page, [element(1, { label: 'web01' }), tile(2, board)], {
    ...SCRIPTS, positions: { 'element:1': at(0, 0), 'element:2': at(0, 200) }
  });
  const withTile = await picture(page);

  expect(withTile.height).toBeGreaterThan(plain.height);
  expect(withTile.colors).toBeGreaterThan(plain.colors);
});
