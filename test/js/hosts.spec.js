const { test, expect } = require('@playwright/test');
const { element, draw } = require('./plan');

// The list of HostList.php: three hosts, two of them in host groups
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

const shown = page => page.locator('.topology-hosts li:not([hidden])').evaluateAll(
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
