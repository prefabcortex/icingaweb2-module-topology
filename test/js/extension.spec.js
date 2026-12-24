const { test, expect } = require('@playwright/test');
const {
  element, group, connection, draw, frame, labelBox, prims, colors, picture, position, sent, loaded, centre, drag, marked,
  node, planColor
} = require('./plan');

// What the script of an extension can do, see extension.js and test/js/extension/sample.js

const at = (x, y) => ({ x, y });
const card = (id, more = {}) => element(id, {
  label: '', type: 'sample-card', content: { text: 'Call Jo before 5' }, sized: true, bare: true, steady: true, ...more
});
const errors = page => {
  const all = [];
  page.on('console', message => message.type() === 'error' && all.push(message.text()));

  return all;
};
const yellow = 0xff88eeff;
const menu = page => page.locator('.topology-menu-item');
const rightClick = (page, { x, y }) => page.mouse.click(x, y, { button: 'right' });
// A spot of the plan where nothing is, at its bottom left
const empty = async page => {
  const { x, y, height } = await page.locator('.topology-plan').boundingBox();

  return at(x + 15, y + height - 15);
};

test('the script of an extension gets the version of the interface', async ({ page }) => {
  await draw(page, [card(1)]);

  expect(await page.evaluate(() => window.sample.version)).toBe(1);
});

test('an element of a type is painted by its script, in the size the script says', async ({ page }) => {
  await draw(page, [card(1)], { positions: { 'element:1': at(200, 200) } });
  const box = await frame(page, 'element:1');

  expect(await page.evaluate(() => cy.getElementById('element:1').width())).toBe(120);
  expect(await page.evaluate(() => window.sample.painted[0])).toMatchObject({ id: 'element:1', w: 120 });
  expect(await colors(page, { left: box.left + 2, top: box.top + box.height - 4, width: 2, height: 2 })).toContain(yellow);
});

test('an element of a type is in the picture of the plan', async ({ page }) => {
  await draw(page, [element(1, { label: 'web01' })], { positions: { 'element:1': at(0, 0) } });
  const plain = await picture(page);
  await draw(page, [element(1, { label: 'web01' }), card(2)], { positions: { 'element:1': at(0, 0), 'element:2': at(0, 150) } });
  const noted = await picture(page);

  expect(noted.height).toBeGreaterThan(plain.height);
  expect(noted.colors).toBeGreaterThan(plain.colors);
});

test('an element without frame shows that it is marked', async ({ page }) => {
  await draw(page, [card(1)], { edit: true, positions: { 'element:1': at(200, 200) } });
  const { x, y } = centre(await frame(page, 'element:1'));
  await page.mouse.click(x, y);

  expect(await marked(page)).toEqual(['element:1']);
  expect((await prims(page, 'element:1')).filter(prim => prim.marked)).toHaveLength(1);
});

test('the size the user gave an element is drawn and its script may make it bigger', async ({ page }) => {
  const long = 'word '.repeat(60);
  await draw(page, [card(1, { content: { text: long } })], {
    positions: { 'element:1': at(200, 200), 'element:1:size': at(300, 40) }
  });
  const size = await page.evaluate(() => [cy.getElementById('element:1').width(), cy.getElementById('element:1').height()]);

  expect(size[0]).toBe(300);
  expect(size[1]).toBeGreaterThan(40);
});

test('dragging the corner of an element sizes it, its top left stays, that is saved', async ({ page }) => {
  await draw(page, [card(1), element(2, { label: 'web01' })], {
    edit: true, positions: { 'element:1': at(200, 200), 'element:2': at(500, 400) }
  });
  const before = await frame(page, 'element:1');
  const from = centre(await labelBox(page, 'element:1', 'corner'));
  await drag(page, from, at(from.x + 100, from.y + 60));
  const after = await frame(page, 'element:1');

  expect(Math.abs(after.width - before.width - 100)).toBeLessThanOrEqual(2);
  expect(Math.abs(after.height - before.height - 60)).toBeLessThanOrEqual(2);
  expect(Math.abs(after.left - before.left)).toBeLessThanOrEqual(1);
  expect(Math.abs(after.top - before.top)).toBeLessThanOrEqual(1);
  const saved = (await sent(page, '/layout')).pop();
  const { x: width, y: height } = JSON.parse(saved.positions)['element:1:size'];
  expect(width).toBeGreaterThan(200);
  expect(height).toBeGreaterThan(80);
  // Sizing is no move
  expect(await sent(page, '/edit')).toEqual([]);
  expect(await position(page, 'element:2')).toEqual(at(500, 400));
});

test('an element is sized no smaller than the least size, and it can still be moved', async ({ page }) => {
  await draw(page, [card(1)], { edit: true, positions: { 'element:1': at(200, 200) } });
  const from = centre(await labelBox(page, 'element:1', 'corner'));
  await drag(page, from, at(from.x - 500, from.y - 500));
  const small = await frame(page, 'element:1');
  const zoom = await page.evaluate(() => cy.zoom());

  expect(small.width / zoom).toBeGreaterThanOrEqual(60);
  expect(small.height / zoom).toBeGreaterThanOrEqual(40);

  const before = await position(page, 'element:1');
  const middle = centre(small);
  await drag(page, middle, at(middle.x + 150, middle.y));
  expect((await position(page, 'element:1')).x).toBeGreaterThan(before.x + 100);
});

test('an element that is not sized by the user has no corner', async ({ page }) => {
  await draw(page, [card(1, { sized: undefined })], { edit: true });

  expect(await labelBox(page, 'element:1', 'corner')).toBeNull();
});

test('an element that does not fade stays when the plan shows the problems', async ({ page }) => {
  await draw(page, [card(1), element(2, { label: 'web01', state: 'up', severity: 0 })], { focus: true });

  expect((await node(page, 'element:1')).faded).toBe(false);
  expect((await node(page, 'element:2')).faded).toBe(true);
});

test('an element of a type no script has is a box with the name of its type', async ({ page }) => {
  const logged = errors(page);
  await draw(page, [card(1, { type: 'gone-note' }), card(2, { type: 'gone-note', label: 'Kept' })], { edit: true });
  const titles = async id => (await prims(page, id)).filter(prim => prim.bold).map(prim => prim.text);

  expect(await titles('element:1')).toEqual(['gone-note']);
  expect(await titles('element:2')).toEqual(['Kept']);
  expect(await page.evaluate(() => cy.getElementById('element:1').style('border-opacity'))).toBe('1');
  expect(await labelBox(page, 'element:1', 'corner')).toBeNull();
  const { x, y } = centre(await frame(page, 'element:1'));
  await page.mouse.click(x, y);
  expect(await marked(page)).toEqual(['element:1']);
  expect(logged).toEqual([]);
});

for (const fail of ['size', 'paint']) {
  test(`a type whose script fails (${fail}) is a box with its label, and the rest is drawn`, async ({ page }) => {
    const logged = errors(page);
    await draw(page, [
      element(1, { label: 'Broken', type: 'sample-broken', content: { fail } }),
      element(2, { label: 'web01' })
    ], { positions: { 'element:1': at(100, 100), 'element:2': at(400, 100) } });
    const box = await frame(page, 'element:1');

    expect(box.width).toBeGreaterThan(20);
    expect(box.height).toBeGreaterThan(15);
    expect((await prims(page, 'element:2')).some(prim => prim.text === 'web01')).toBe(true);
    // Not green: the paint of the script did not stay
    expect(await colors(page, { left: box.left + 4, top: box.top + 4, width: 2, height: 2 })).not.toContain(0xff00ff00);
    expect(logged.filter(text => text.includes('sample-broken'))).toHaveLength(1);
  });
}

test('a type whose script gives no size is drawn in the size of a box', async ({ page }) => {
  await draw(page, [element(1, { label: 'Broken', type: 'sample-broken', content: { fail: 'garbage' } })]);

  expect(await page.evaluate(() => [cy.getElementById('element:1').width(), cy.getElementById('element:1').height()]))
    .toEqual([170, 60]);
});

test('the shape of an extension is drawn with its outline and its size', async ({ page }) => {
  await draw(page, [element(1, { label: 'T-1', shape: 'sample-ticket' }), element(2, { label: 'T-1' })], {
    positions: { 'element:1': at(100, 100), 'element:2': at(400, 100) }
  });
  const outline = (await prims(page, 'element:1')).find(prim => prim.frame);

  expect(outline.path).toContain('L140 10');
  expect(await page.evaluate(() => cy.getElementById('element:1').width())).toBe(140);
  expect(await page.evaluate(() => cy.getElementById('element:1').style('border-opacity'))).toBe('0');
});

test('a shape whose script fails and a shape no script has are boxes', async ({ page }) => {
  const logged = errors(page);
  await draw(page, [
    element(1, { label: 'web01', shape: 'sample-bad' }), element(2, { label: 'web02', shape: 'gone-router' })
  ]);

  expect((await prims(page, 'element:1')).find(prim => prim.frame).path).toBe('M0 0H170V60H0Z');
  expect(await page.evaluate(() => cy.getElementById('element:2').width())).toBe(170);
  expect(logged.filter(text => text.includes('sample-bad'))).toHaveLength(1);
});

test('the rows of an extension are below the label of an element and of a connection', async ({ page }) => {
  const rows = [{ name: 'uptime', value: '12 d' }];
  await draw(page, [
    element(1, { label: 'web01', rows: [['load', '0.5']], added: { rows } }),
    element(2, { label: 'db01' }),
    connection(1, 'element:1', 'element:2', { added: { rows } })
  ]);
  const texts = async id => (await prims(page, id)).filter(prim => 'text' in prim).map(prim => prim.text);

  expect(await texts('element:1')).toEqual(expect.arrayContaining(['load', '0.5', 'uptime', '12 d']));
  expect(await texts('connection:1')).toEqual(expect.arrayContaining(['uptime', '12 d']));
});

test('the badges of an extension are on the top edge of an element, inside its bounds', async ({ page }) => {
  await draw(page, [element(1, { label: 'web01', added: { badges: [
    { text: 'backup', color: 'blue' }, { text: '3', color: 'red' }
  ] } })]);
  const tags = await labelBox(page, 'element:1', 'tags');
  const box = await frame(page, 'element:1');
  const fills = (await prims(page, 'element:1')).filter(prim => prim.path && ['select', 'critical'].includes(prim.fill));

  expect(fills).toHaveLength(2);
  expect(Math.abs(centre(tags).y - box.top)).toBeLessThanOrEqual(2);
  expect(tags.left + tags.width).toBeLessThanOrEqual(box.left + box.width);
  expect(await page.evaluate(() => cy.getElementById('element:1').data('expand')[0])).toBe(8);
});

test('the badges of an extension are in the header of a group and of its tile, the header is wide enough', async ({ page }) => {
  const badges = [{ text: 'maintenance', color: 'yellow' }];
  const items = [
    group(1, { label: 'DMZ', added: { badges } }), element(1, { label: 'web01', parent: 1 }),
    group(2, { label: 'DMZ' }), element(2, { label: 'web01', parent: 2 })
  ];
  for (const collapse of [[], ['group:1', 'group:2']]) {
    await draw(page, items, { collapse });
    const [tags, title, button, header] = await Promise.all(
      ['tags', 'title', 'button', 'header'].map(part => labelBox(page, 'group:1', part))
    );

    expect((await prims(page, 'group:1')).map(prim => prim.text)).toContain('maintenance');
    expect(tags.left).toBeGreaterThanOrEqual(title.left + title.width);
    expect(tags.left + tags.width).toBeLessThanOrEqual(button.left);
    expect(tags.top).toBeGreaterThanOrEqual(header.top);
    expect(tags.top + tags.height).toBeLessThanOrEqual(header.top + header.height);
    expect(await labelBox(page, 'group:2', 'tags')).toBeNull();
    expect((await frame(page, 'group:1')).width).toBeGreaterThanOrEqual((await frame(page, 'group:2')).width);
  }
});

test('a shape paints inside its outline in the color of the state, one that fails is left out', async ({ page }) => {
  const logged = errors(page);
  await draw(page, [
    element(1, { label: 'sw01', shape: 'sample-striped', state: 'down', severity: 2176 }),
    element(2, { label: 'sw02', shape: 'sample-stained' })
  ], { positions: { 'element:1': at(150, 150), 'element:2': at(450, 150) } });
  const box = await frame(page, 'element:1');
  const inside = await page.evaluate(() => window.sample.inside);

  expect(inside.width).toBe(await page.evaluate(() => cy.getElementById('element:1').width()));
  // As the theme has it, whatever way it writes the color
  expect(await page.evaluate(color => {
    const probe = document.createElement('i');
    probe.style.color = color;

    return probe.style.color.replace(/\s/g, '');
  }, inside.color)).toBe(await planColor(page, 'down'));
  expect(new Set(await colors(page, { left: box.left + 10, top: box.top + 5, width: 20, height: 3 })))
    .toEqual(new Set([0xff00ff00]));
  expect((await prims(page, 'element:2')).some(prim => prim.text === 'sw02')).toBe(true);
  expect(logged.filter(text => text.includes('sample-stained'))).toHaveLength(1);
  expect((await picture(page)).colors).toBeGreaterThan(3);
});

test('the tools draw a bar by its part and an arc', async ({ page }) => {
  const meter = (id, part) => element(id, { label: '', type: 'sample-meter', content: { part }, bare: true });
  await draw(page, [meter(1, 0.5), meter(2, 7), meter(3, 'x')], {
    positions: { 'element:1': at(100, 100), 'element:2': at(300, 100), 'element:3': at(500, 100) }
  });
  const zoom = await page.evaluate(() => cy.zoom());
  // The middle line of the bar: its left and right half
  const half = async (id, side) => {
    const box = await frame(page, id);

    return new Set(await colors(page, {
      left: box.left + (side === 'left' ? 20 : 70) * zoom, top: box.top + 14 * zoom, width: 30 * zoom, height: zoom
    }));
  };
  const [red, blue, green] = [0xff0000ff, 0xffff0000, 0xff00ff00];

  expect(await half('element:1', 'left')).toEqual(new Set([red]));
  expect(await half('element:1', 'right')).toEqual(new Set([blue]));
  // More than all is all, no number is nothing
  expect(await half('element:2', 'right')).toEqual(new Set([red]));
  expect(await half('element:3', 'left')).toEqual(new Set([blue]));
  const box = await frame(page, 'element:1');
  expect(await colors(page, { left: box.left + 60 * zoom, top: box.top + 40 * zoom, width: 1, height: 1 }))
    .toEqual([green]);
});

test('the tools draw a badge in the color of its state and give its width, also without drawing', async ({ page }) => {
  await draw(page, [element(1, { label: '', type: 'sample-meter', content: { part: 1 }, bare: true })]);
  const [measured, drawn] = await page.evaluate(() => window.sample.badge);
  const [r, g, b] = (await planColor(page, 'critical')).match(/\d+/g).map(Number);
  const zoom = await page.evaluate(() => cy.zoom());
  const box = await frame(page, 'element:1');

  expect(measured).toBe(20);
  expect(drawn).toBe(20);
  expect(await colors(page, { left: box.left + 98 * zoom, top: box.top + 68 * zoom, width: 1, height: 1 }))
    .toEqual([(0xff000000 | (b << 16) | (g << 8) | r) >>> 0]);
});

test('a text that is too wide is cut, one that fits stays', async ({ page }) => {
  await draw(page, [element(1, { label: '', type: 'sample-meter', content: { part: 1 }, bare: true })]);

  expect(await page.evaluate(() => window.sample.fits)).toEqual([['web01', true], [expect.stringMatching(/^A na.*…$/), true]]);
});

test('the actions of an item are in its menu, a page of Icinga Web opens beside the plan', async ({ page }) => {
  const actions = [
    { label: 'Open the wiki', url: 'https://wiki.example.com/web01', icon: 'book' },
    { label: 'Show history', url: '/icingaweb2/history?host=web01' }
  ];
  await draw(page, [element(1, { label: 'web01', added: { actions } })], { actions: [{ label: 'Plan action', url: '/p' }] });
  await rightClick(page, centre(await frame(page, 'element:1')));

  expect(await menu(page).allTextContents()).toEqual(['Open the wiki', 'Show history', 'Download image', 'Show the whole plan']);
  expect(await menu(page).first().locator('i').getAttribute('class')).toBe('icon fa fa-book');
  await menu(page).nth(1).click();
  expect(await loaded(page)).toEqual(['/icingaweb2/history?host=web01']);

  // Any other page opens in a new tab that knows nothing of this one
  await page.evaluate(() => {
    window.open = (...args) => {
      window.opened = args;
    };
  });
  await rightClick(page, centre(await frame(page, 'element:1')));
  await menu(page).first().click();
  expect(await page.evaluate(() => window.opened)).toEqual(['https://wiki.example.com/web01', '_blank', 'noopener']);
});

test('the actions of the plan are in the menu of an empty spot, also in the edit mode', async ({ page }) => {
  for (const edit of [false, true]) {
    await draw(page, [element(1, { label: 'web01' })], { edit, actions: [{ label: 'Plan action', url: '/p' }] });
    await rightClick(page, await empty(page));

    expect(await menu(page).allTextContents()).toContain('Plan action');
  }
});

test('the menu of an empty spot adds an element or one of a type where the mouse is', async ({ page }) => {
  await draw(page, [group(1, { label: 'DMZ' }), element(1, { label: 'web01', parent: 1 })], {
    edit: true, positions: { 'element:1': at(300, 100) }
  });
  const point = await empty(page);
  await rightClick(page, point);
  expect(await menu(page).allTextContents()).toEqual(expect.arrayContaining(['Add empty element here', 'Add here: Card']));
  const spot = await page.evaluate(({ x, y }) => {
    const { left, top } = cy.container().getBoundingClientRect();

    return { x: (x - left - cy.pan().x) / cy.zoom(), y: (y - top - cy.pan().y) / cy.zoom() };
  }, point);
  await menu(page).filter({ hasText: 'Add here: Card' }).click();

  const [added] = await sent(page, '/add');
  expect(added).toMatchObject({ host: '', type: 'sample-card', group: '' });
  expect(Math.abs(Number(added.x) - spot.x)).toBeLessThan(1);
  expect(Math.abs(Number(added.y) - spot.y)).toBeLessThan(1);

  // Inside a group, beside its element
  const inside = await frame(page, 'group:1');
  await rightClick(page, at(inside.left + 8, inside.top + 8));
  await menu(page).filter({ hasText: 'Add empty element here' }).click();
  expect((await sent(page, '/add'))[1]).toMatchObject({ type: '', group: '1' });
});

test('the menu adds nothing outside the edit mode and nothing on an element', async ({ page }) => {
  await draw(page, [element(1, { label: 'web01' })]);
  await rightClick(page, await empty(page));
  expect(await menu(page).allTextContents()).toEqual(['Download image', 'Show the whole plan']);

  await draw(page, [element(1, { label: 'web01' })], { edit: true });
  await rightClick(page, centre(await frame(page, 'element:1')));
  expect((await menu(page).allTextContents()).join()).not.toContain('here');
});

test('a tool dropped on the plan adds an element of its type', async ({ page }) => {
  await draw(page, [element(1, { label: 'web01' })], { edit: true });
  const data = await page.evaluateHandle(() => new DataTransfer());
  await page.locator('.topology-tool[data-type=sample-card]').dispatchEvent('dragstart', { dataTransfer: data });
  await page.locator('.topology-plan').dispatchEvent('drop', { dataTransfer: data, clientX: 50, clientY: 50 });

  expect(await sent(page, '/add')).toMatchObject([{ host: '', type: 'sample-card' }]);
});

test('a hook sees and changes the data before the plan is drawn', async ({ page }) => {
  await draw(page, [element(1, { label: 'renamed by the hook' })], { name: 'Core' });

  expect(await page.evaluate(() => window.sample.data[0])).toEqual({
    plan: { id: '1', name: 'Core', edit: false }, ids: ['element:1']
  });
  expect((await prims(page, 'element:1')).some(prim => prim.text === 'hooked')).toBe(true);
  expect(await page.evaluate(() => window.sample.drawn)).toBe(1);
});

test('a hook that throws does not stop the plan', async ({ page }) => {
  const logged = errors(page);
  await draw(page, [element(1, { label: 'hook throws' })]);

  expect((await node(page, 'element:1')).found).toBe(true);
  expect(logged.filter(text => text.includes('hook data'))).toHaveLength(1);
});

test('a hook hears a click and can take it', async ({ page }) => {
  await draw(page, [element(1, { label: 'mine' }), element(2, { label: 'web01' })], {
    positions: { 'element:1': at(100, 100), 'element:2': at(400, 100) }
  });
  const zoom = () => page.evaluate(() => cy.zoom());
  const before = await zoom();
  for (const id of ['element:1', 'element:2']) {
    const { x, y } = centre(await frame(page, id));
    await page.mouse.click(x, y);
    // A click zooms after it is sure to be no double click
    await page.waitForTimeout(800);
    expect(await zoom() === before).toBe(id === 'element:1');
  }

  expect(await page.evaluate(() => window.sample.clicks)).toEqual(['element:1', 'element:2']);
});

test('a script that is not there is reported, the plan is drawn', async ({ page }) => {
  const logged = errors(page);
  await draw(page, [element(1, { label: 'web01' })], { scripts: ['sample/sample', 'gone/script'] });

  expect((await node(page, 'element:1')).found).toBe(true);
  expect(logged.filter(text => text.includes('gone/script'))).toHaveLength(1);
});

test('fifty elements of a type are drawn', async ({ page }) => {
  await draw(page, Array.from({ length: 50 }, (_, index) => card(index + 1, { content: { text: `Note ${index}` } })));

  expect(await page.evaluate(() => cy.nodes('.typed').length)).toBe(50);
  expect(await page.evaluate(() => new Set(window.sample.painted.map(({ id }) => id)).size)).toBe(50);
});
