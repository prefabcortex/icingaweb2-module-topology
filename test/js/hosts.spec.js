const { test, expect } = require('@playwright/test');
const { element, group, draw, frame, centre, sent } = require('./plan');

// The list of HostList.php: three hosts, two of them in host groups, and each host group to drag as a whole
async function list(page) {
  await page.evaluate(() => {
    const hosts = document.createElement('div');
    hosts.className = 'topology-hosts';
    const search = document.createElement('input');
    search.type = 'search';
    const choice = document.createElement('select');
    for (const group of ['', 'databases', 'site a']) {
      choice.append(new Option(group, group));
    }

    const items = document.createElement('ul');
    for (const hostgroup of ['databases', 'site a']) {
      const all = document.createElement('li');
      all.className = 'topology-host topology-all';
      all.draggable = true;
      all.hidden = true;
      Object.assign(all.dataset, { host: '', hostgroup });
      items.append(all);
    }

    for (const [host, groups] of [['db01', ['databases', 'site a']], ['web01', ['site a']], ['printer', []]]) {
      const item = document.createElement('li');
      item.className = 'topology-host';
      Object.assign(item.dataset, { host, search: [host, ...groups].join(' '), groups: JSON.stringify(groups) });
      items.append(item);
    }

    hosts.append(search, choice, items);
    document.querySelector('.topology-tools').append(hosts);
  });
}

const shown = page => page.locator('.topology-hosts li[data-search]:not([hidden])').evaluateAll(
  hosts => hosts.map(host => host.dataset.host)
);

test.beforeEach(async ({ page }) => {
  await draw(page, [element(1, { label: 'web01' })], { edit: true });
  await list(page);
});

test('a host group shows only its hosts', async ({ page }) => {
  await page.selectOption('.topology-hosts select', 'databases');
  expect(await shown(page)).toEqual(['db01']);

  await page.selectOption('.topology-hosts select', 'site a');
  expect(await shown(page)).toEqual(['db01', 'web01']);

  await page.selectOption('.topology-hosts select', '');
  expect(await shown(page)).toEqual(['db01', 'web01', 'printer']);
});

test('the search finds a host by a host group and narrows the hosts of the chosen one', async ({ page }) => {
  await page.fill('.topology-hosts input', 'SITE');
  expect(await shown(page)).toEqual(['db01', 'web01']);

  await page.selectOption('.topology-hosts select', 'databases');
  await page.fill('.topology-hosts input', 'web');
  expect(await shown(page)).toEqual([]);
});

test('a new list shows what the one before did', async ({ page }) => {
  await page.selectOption('.topology-hosts select', 'site a');
  await page.fill('.topology-hosts input', 'db');
  await page.evaluate(() => document.querySelector('.topology-hosts').remove());
  await list(page);
  await page.evaluate(() => window.topology.editor.render(document.querySelector('.topology-tools')));

  expect(await page.inputValue('.topology-hosts input')).toBe('db');
  expect(await page.inputValue('.topology-hosts select')).toBe('site a');
  expect(await shown(page)).toEqual(['db01']);
});

test('only the chosen host group can be dragged as a whole', async ({ page }) => {
  const all = () => page.locator('.topology-all:not([hidden])').evaluateAll(
    list => list.map(item => item.dataset.hostgroup)
  );
  expect(await all()).toEqual([]);

  await page.selectOption('.topology-hosts select', 'site a');
  expect(await all()).toEqual(['site a']);

  await page.fill('.topology-hosts input', 'nothing has this');
  expect(await all()).toEqual(['site a']);
});

test('a host group dropped on a group is sent to become a group there', async ({ page }) => {
  await draw(page, [group(1, { label: 'DMZ' }), element(1, { label: 'web01', parent: 1 })], {
    edit: true, positions: { 'element:1': { x: 300, y: 100 } }
  });
  await list(page);
  await page.selectOption('.topology-hosts select', 'site a');
  const { x, y } = centre(await frame(page, 'group:1'));
  const plan = await page.locator('.topology-plan').boundingBox();
  await page.locator('.topology-all:not([hidden])').dragTo(page.locator('.topology-plan'), {
    targetPosition: { x: x - plan.x, y: y - plan.y }
  });

  await expect.poll(() => sent(page, '/add')).toMatchObject([
    { host: '', type: '', hostgroup: 'site a', group: '1' }
  ]);
});
