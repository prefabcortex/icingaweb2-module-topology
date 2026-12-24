const { test, expect } = require('@playwright/test');
const {
  element, group, connection, draw, frame, labelBox, prims, colors, picture, position, sent, loaded, centre, drag, marked,
  node, planColor, rendered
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

const half = async (page, part) => {
  const { left, top, width, height } = await frame(page, 'element:1');

  return at(left + width * part, top + height / 2);
};
const click = async (page, point) => {
  await page.mouse.click(point.x, point.y);
  // Cytoscape waits whether it is a double click
  await page.waitForTimeout(400);
};
const go = { name: 'go', confirm: null };
const stop = { name: 'stop', confirm: 'Really stop?' };
const button = (type, acts, more = {}) => card(1, { type, added: { acts }, ...more });

test('a click on an element that is a button is sent, its answer is shown and the plan loads again', async ({ page }) => {
  await draw(page, [button('sample-card', [go])]);
  await page.evaluate(() => {
    window.answer.json = () => Promise.resolve({ data: [{ type: 'success', message: 'Done' }] });
  });
  const zoom = await page.evaluate(() => cy.zoom());
  await click(page, await half(page, 0.5));

  expect(await sent(page, '/act')).toEqual([{ element: '1', action: 'go' }]);
  expect(await page.evaluate(() => window.notices)).toEqual(['Done']);
  await expect.poll(() => loaded(page)).toEqual(['/topology?plan=1']);
  expect(await page.evaluate(() => cy.zoom())).toBe(zoom);
});

test('each button of an element is where its script says, beside them a click zooms', async ({ page }) => {
  page.on('dialog', dialog => dialog.accept());
  await draw(page, [button('sample-switch', [go, stop])]);
  await click(page, await half(page, 0.5));
  expect(await sent(page, '/act')).toEqual([]);

  // The click has zoomed to it
  await click(page, await half(page, 0.8));
  expect(await sent(page, '/act')).toEqual([{ element: '1', action: 'stop' }]);
});

test('a button asks first if the server says so, and sends nothing without a yes', async ({ page }) => {
  const asked = [];
  page.on('dialog', dialog => {
    asked.push(dialog.message());

    return dialog.dismiss();
  });
  await draw(page, [button('sample-card', [stop])]);
  await click(page, await half(page, 0.5));

  expect(asked).toEqual(['Really stop?']);
  expect(await sent(page, '/act')).toEqual([]);
});

test('quick clicks on a button are sent once, until the plan has loaded again', async ({ page }) => {
  await draw(page, [button('sample-card', [go])]);
  const { x, y } = await half(page, 0.5);
  await page.mouse.dblclick(x, y);
  await click(page, at(x, y));
  expect(await sent(page, '/act')).toHaveLength(1);

  await expect.poll(() => loaded(page)).toHaveLength(1);
  await click(page, at(x, y));
  expect(await sent(page, '/act')).toHaveLength(2);
});

test('what the server refuses is told', async ({ page }) => {
  await draw(page, [button('sample-card', [go])]);
  await page.evaluate(() => { window.answer = { ok: false, status: 403 }; });
  await click(page, await half(page, 0.5));

  expect(await page.evaluate(() => window.notices)).toEqual(['Refused']);
  await expect.poll(() => loaded(page)).toHaveLength(1);
});

test('a click does nothing on the server in the edit mode, without an offer or if the script fails', async ({ page }) => {
  await draw(page, [button('sample-card', [go])], { edit: true });
  await click(page, await half(page, 0.5));
  expect(await marked(page)).toEqual(['element:1']);
  expect(await sent(page, '/act')).toEqual([]);

  for (const item of [button('sample-switch', []), button('sample-switch', [go], { content: { fail: true } })]) {
    await draw(page, [item]);
    await click(page, await half(page, 0.2));
    expect(await sent(page, '/act')).toEqual([]);
  }
});

test('the mouse shows a hand on a button only', async ({ page }) => {
  await draw(page, [button('sample-switch', [go])]);
  const cursor = async part => {
    const { x, y } = await half(page, part);
    await page.mouse.move(x, y);

    return page.evaluate(() => document.querySelector('.topology-plan').style.cursor);
  };

  expect([await cursor(0.2), await cursor(0.8)]).toEqual(['pointer', '']);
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

// Icinga loads the plan again: a new container takes the place of the old one
const reload = (page, elements, { buttons = ['sample-watch'], plan = '1', contents = {} } = {}) => page.evaluate(data => {
  const old = cy.container();
  const fresh = old.cloneNode();
  Object.assign(fresh.dataset, data);
  old.replaceWith(fresh);
  const page = document.querySelector('#col1');
  window.topology.render(page);
  window.cy = window.topology.plans.get(fresh);

  // The scripts are told once it is laid out
  return new Promise(resolve => {
    const wait = () => (window.topology.shown.get(page).container === fresh ? resolve() : setTimeout(wait, 10));
    wait();
  });
}, { elements: JSON.stringify(elements), buttons: JSON.stringify(buttons), contents: JSON.stringify(contents), plan });
const fine = { problems: 0, worst: null };
const sample = (page, name) => page.evaluate(name => window.sample[name], name);
const host = (id, state, more = {}) => element(id, {
  label: `web0${id}`, url: `/host/${id}`, state, problems: state === 'down' ? ['down'] : undefined, ...more
});
const apart = { positions: { 'element:1': at(0, 0), 'element:2': at(3000, 0) } };
// How far something is from the middle of the view once it stands still
const off = (page, id) => page.evaluate(id => {
  const { x, y } = cy.getElementById(id).renderedPosition();

  return cy.animated() ? Infinity : Math.round(Math.hypot(x - cy.width() / 2, y - cy.height() / 2));
}, id);
const whole = page => page.evaluate(() => {
  const { x1, y1, x2, y2 } = cy.elements().renderedBoundingBox();

  return ! cy.animated() && x1 >= 0 && y1 >= 0 && x2 <= cy.width() && y2 <= cy.height();
});

test('the view gets where it was going when the plan loads again on its way', async ({ page }) => {
  const items = [host(1, 'up'), host(2, 'up')];
  // Loads the plan again 100 ms after the view has started to move, which takes 300 ms
  const reloaded = async () => {
    await page.waitForFunction(() => cy.animated());
    await page.waitForTimeout(100);
    expect(await page.evaluate(() => cy.animated())).toBe(true);
    await reload(page, items);
  };
  const click = async () => {
    await draw(page, items, { ...apart, buttons: ['sample-watch'] });
    const { left, top, width, height } = await frame(page, 'element:2');
    await page.mouse.click(left + width / 2, top + height / 2);
  };
  const there = async () => {
    await expect.poll(() => off(page, 'element:2')).toBeLessThan(2);

    return page.evaluate(() => cy.zoom());
  };
  await click();
  const zoom = await there();
  await click();
  await reloaded();
  expect(await there()).toBeCloseTo(zoom);

  await page.click('.topology-fit');
  await reloaded();
  await expect.poll(() => whole(page)).toBe(true);
  // Once it is there, the next load keeps where the user moves it
  const pan = await page.evaluate(() => {
    cy.panBy({ x: 40, y: 0 });

    return cy.pan();
  });
  await reload(page, items);
  expect(await page.evaluate(() => cy.pan())).toEqual(pan);
});

test('a script hears its button when the plan is shown and when it is switched, not on each load', async ({ page }) => {
  const items = [host(1, 'up')];
  await draw(page, items, { buttons: ['sample-watch', 'other-watch'] });
  expect(await sample(page, 'buttons')).toEqual([['watch', true]]);

  await reload(page, items);
  expect(await sample(page, 'buttons')).toHaveLength(1);
  await reload(page, items, { buttons: [] });
  expect(await sample(page, 'buttons')).toEqual([['watch', true], ['watch', false]]);
  // Another plan starts anew
  await reload(page, items);
  await reload(page, items, { plan: '2' });
  expect((await sample(page, 'buttons')).slice(2)).toEqual([['watch', true], ['watch', true]]);
});

test('a script sees the items of the plan with their states, also those in a collapsed group', async ({ page }) => {
  await draw(page, [
    group(1, { label: 'DMZ' }), host(1, 'down', { parent: 1, handled: true, problems: undefined }),
    element(2, { label: 'db01' }), connection(1, 'element:1', 'element:2', { label: 'sql', state: 'ok' })
  ], { collapse: [1], buttons: ['sample-watch'] });

  expect(await page.evaluate(() => window.sample.plan.items)).toEqual([
    { id: 'group:1', kind: 'group', label: 'DMZ', state: undefined, handled: false, ...fine },
    { id: 'element:1', kind: 'element', label: 'web01', state: 'down', handled: true, ...fine },
    { id: 'element:2', kind: 'element', label: 'db01', state: undefined, handled: false, ...fine },
    { id: 'connection:1', kind: 'connection', label: 'sql', state: 'ok', handled: false, ...fine }
  ]);
});

test('an item has its problems nobody handles and the worst of them, a group those of its elements', async ({ page }) => {
  const items = worst => [
    group(1, { label: 'All' }), group(2, { label: 'DMZ', parent: 1 }),
    host(1, worst ? 'critical' : 'up', { parent: 2, services: { ok: 3, critical: 1, warning: 2, 'unknown-handled': 4 } }),
    host(2, 'down', { parent: 1, services: { 'critical-handled': 1 } }),
    element(3, { label: 'dial', type: 'sample-card', state: 'warning', problems: ['warning'] }),
    connection(1, 'element:1', 'element:3', { label: 'sql', state: 'critical', problems: ['critical'] })
  ];
  const problems = () => page.evaluate(() => window.sample.plan.items.map(item => [item.id, item.problems, item.worst]));
  const expected = [
    ['group:1', 4, 'down'], ['group:2', 3, 'critical'], ['element:1', 3, 'critical'], ['element:2', 1, 'down'],
    ['element:3', 1, 'warning'], ['connection:1', 1, 'critical']
  ];
  await draw(page, items(false), { buttons: ['sample-watch'] });
  expect(await problems()).toEqual(expected);

  // "Worst state" colors the host by its service, that changes only the state
  await reload(page, items(true));
  expect(await problems()).toEqual(expected);
  const [changes] = await sample(page, 'changes');
  expect(changes.map(({ from, to }) => [to.id, from.state, to.state])).toEqual([['element:1', 'up', 'critical']]);
});

test('one more problem of an item, or a worse one, is a change', async ({ page }) => {
  const services = (state, count) => [host(1, 'critical', { services: { [state]: count } })];
  await draw(page, services('critical', 1));
  await reload(page, services('critical', 2));
  await reload(page, services('unknown', 2));
  const changes = (await sample(page, 'changes')).map(([{ from, to }]) => [from, to].map(item => [item.problems, item.worst]));

  expect(changes).toEqual([[[1, 'critical'], [2, 'critical']], [[2, 'critical'], [2, 'unknown']]]);
});

test('a script asks whether a button of its own is on', async ({ page }) => {
  await draw(page, [host(1, 'up')], { buttons: ['sample-watch', 'other-tv'] });
  const on = () => page.evaluate(() => ['watch', 'tv', 'other-tv'].map(name => window.sample.plan.isOn(name)));
  expect(await on()).toEqual([true, false, false]);

  await reload(page, [host(1, 'up')], { buttons: ['other-tv'] });
  expect(await on()).toEqual([false, false, false]);
});

test('a script reads what its extension gave the plan, not what others did', async ({ page }) => {
  const items = [host(1, 'up')];
  const content = () => page.evaluate(() => window.sample.plan.content);
  await draw(page, items, { buttons: ['sample-watch'], contents: { sample: { seconds: 5 }, other: { seconds: 9 } } });
  expect(await content()).toEqual({ seconds: 5 });

  // As it is after each load
  await reload(page, items, { contents: { sample: { seconds: 7 } } });
  expect(await content()).toEqual({ seconds: 7 });
  await reload(page, items, { contents: { other: { seconds: 9 } } });
  expect(await content()).toEqual({});
});

test('a script hears which items have another state, not at first', async ({ page }) => {
  await draw(page, [host(1, 'down'), host(2, 'up')]);
  await reload(page, [host(1, 'down'), host(2, 'up')]);
  expect(await sample(page, 'changes')).toEqual([]);

  await reload(page, [host(1, 'down', { handled: true, problems: undefined }), host(2, 'down'), host(3, 'down')]);
  const [changes, ...more] = await sample(page, 'changes');
  expect(more).toEqual([]);
  expect(changes).toMatchObject([
    { from: { id: 'element:1', state: 'down', handled: false }, to: { state: 'down', handled: true } },
    { from: { id: 'element:2', state: 'up' }, to: { id: 'element:2', state: 'down', handled: false } }
  ]);
  // What another plan has is no change
  await reload(page, [host(1, 'up')], { plan: '2' });
  expect(await sample(page, 'changes')).toHaveLength(1);
});

test('a script hears which items are new on the plan, also when nothing else changed', async ({ page }) => {
  const added = async () => (await sample(page, 'added')).map(items => items.map(({ id, problems }) => [id, problems]));
  await draw(page, [host(1, 'up')]);
  expect(await added()).toEqual([]);

  await reload(page, [host(1, 'up'), host(2, 'down')]);
  expect(await sample(page, 'changes')).toEqual([[]]);
  expect(await added()).toEqual([[['element:2', 1]]]);

  // The one that is gone is not told, and back it is new again
  await reload(page, [host(1, 'up')]);
  expect(await added()).toHaveLength(1);
  await reload(page, [host(1, 'down'), host(2, 'up')]);
  expect((await sample(page, 'changes'))[1]).toMatchObject([{ to: { id: 'element:1' } }]);
  expect((await added())[1]).toEqual([['element:2', 0]]);

  // All of another plan is new to it, that is no news
  await reload(page, [host(3, 'down')], { plan: '2' });
  expect(await added()).toHaveLength(2);
});

test('a script goes to a problem, opens it beside the plan and shows the whole plan again', async ({ page }) => {
  await draw(page, [host(1, 'up'), host(2, 'up')], { ...apart, buttons: ['sample-watch'] });
  await reload(page, [host(1, 'up'), host(2, 'down')]);
  await expect.poll(() => off(page, 'element:2')).toBeLessThanOrEqual(1);
  expect(await page.evaluate(() => cy.zoom())).toBeGreaterThan(1);
  expect(await loaded(page)).toEqual(['/host/2']);
  expect(await whole(page)).toBe(false);

  await reload(page, [host(1, 'up'), host(2, 'up')]);
  await expect.poll(() => whole(page)).toBe(true);
  expect(await page.evaluate(() => window.closings)).toBe(1);
});

test('a script does nothing with the view while its button is off', async ({ page }) => {
  await draw(page, [host(1, 'up'), host(2, 'up')], apart);
  await reload(page, [host(1, 'up'), host(2, 'down')], { buttons: [] });

  expect(await sample(page, 'changes')).toHaveLength(1);
  expect(await page.evaluate(() => cy.animated())).toBe(false);
  expect(await loaded(page)).toEqual([]);
});

test('the view goes to the collapsed group an item is in', async ({ page }) => {
  await draw(page, [group(1, { label: 'DMZ' }), host(1, 'up', { parent: 1 }), host(2, 'up')], {
    positions: { ...apart.positions, 'group:1': at(0, 0) }, collapse: [1], buttons: ['sample-watch']
  });
  await page.evaluate(() => window.sample.plan.zoomTo('element:1'));

  // The middle of a tile is that of its frame and its badges
  await expect.poll(() => off(page, 'group:1')).toBeLessThan(40);
});

test('a script opens only what is beside the plan, and nothing in the edit mode', async ({ page }) => {
  const items = [element(1, { label: 'no page' }), element(2, { label: 'Region', url: '/topology?plan=2' }), host(3, 'up')];
  const open = ids => page.evaluate(ids => ids.forEach(id => window.sample.plan.open(id)), ids);
  await draw(page, items, { buttons: ['sample-watch'] });
  await open(['element:1', 'element:2', 'element:9', 'element:3']);
  expect(await loaded(page)).toEqual(['/host/3']);

  // On a small screen it would take the place of the plan
  await page.evaluate(() => {
    window.icinga.ui.hasOnlyOneColumn = () => true;
  });
  await open(['element:3']);
  expect(await loaded(page)).toHaveLength(1);

  await draw(page, items, { edit: true, buttons: ['sample-watch'] });
  await open(['element:3']);
  expect(await loaded(page)).not.toContain('/host/3');
});

test('the plan a script has kept does nothing once the user left it', async ({ page }) => {
  await draw(page, [host(1, 'up'), host(2, 'up')], { ...apart, buttons: ['sample-watch'] });
  await page.evaluate(() => {
    window.kept = window.sample.plan;
  });
  await reload(page, [host(1, 'up'), host(2, 'up')], { plan: '2' });
  await page.evaluate(() => {
    window.kept.zoomTo('element:2');
    window.kept.open('element:2');
    window.kept.fit();
    window.kept.close();
  });

  expect(await page.evaluate(() => [window.kept.items, cy.animated(), window.closings])).toEqual([[], false, 0]);
  expect(await loaded(page)).toEqual([]);
});

test('a hook that throws at a change does not stop the plan', async ({ page }) => {
  const logged = errors(page);
  const named = state => host(1, state, { label: 'change throws' });
  await draw(page, [named('up')]);
  await reload(page, [named('down')]);
  await reload(page, [named('up')]);

  expect((await node(page, 'element:1')).found).toBe(true);
  expect(await sample(page, 'changes')).toHaveLength(2);
  expect(logged.filter(text => text.includes('hook change'))).toHaveLength(1);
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

// A red box behind the plan, see the layer in sample.js
const red = { sample: { box: { x: -100, y: -100, w: 1000, h: 400 }, color: '#ff0000' } };
// The color behind the plan at a point of the plan, null where nothing is painted
const behind = (page, x, y) => page.evaluate(([x, y]) => {
  const canvas = cy.container().querySelector('.topology-layers');
  const ratio = canvas.width / cy.width();
  const [r, g, b, alpha] = canvas.getContext('2d').getImageData(
    Math.round((x * cy.zoom() + cy.pan().x) * ratio), Math.round((y * cy.zoom() + cy.pan().y) * ratio), 1, 1
  ).data;

  return alpha ? [r, g, b] : null;
}, [x, y]);

test('a layer is behind the plan and moves and zooms with it', async ({ page }) => {
  await draw(page, [host(1, 'up')], { positions: { 'element:1': at(0, 0) }, contents: red });
  const corners = async () => [await behind(page, -98, -98), await behind(page, 898, 298), await behind(page, 903, 298)];
  expect(await corners()).toEqual([[255, 0, 0], [255, 0, 0], null]);

  await page.evaluate(() => {
    cy.zoom(0.5);
    cy.pan({ x: 200, y: 150 });
  });
  await rendered(page);
  expect(await corners()).toEqual([[255, 0, 0], [255, 0, 0], null]);
  expect(await page.evaluate(() => window.sample.view.visible)).toEqual({ x: -400, y: -300, w: 2000, h: 1400 });
});

test('the whole plan is shown with the area a layer asks for', async ({ page }) => {
  await draw(page, [host(1, 'up')], { positions: { 'element:1': at(0, 0) }, contents: red });
  const { visible, items } = await sample(page, 'view');

  expect(items.w).toBeLessThan(300);
  expect(visible.x).toBeLessThanOrEqual(-100);
  expect(visible.x + visible.w).toBeGreaterThanOrEqual(900);
});

test('a layer is in the picture of the plan, also where no item is', async ({ page }) => {
  await draw(page, [host(1, 'up')], { positions: { 'element:1': at(0, 0) }, contents: red });
  const { width, height } = await picture(page);
  // 1000 x 400 and the margin of 20, twice as big
  expect([width, height]).toEqual([2080, 880]);

  const corner = await page.evaluate(async () => {
    const image = await createImageBitmap(await require('topology/image').picture(cy));
    const context = new OffscreenCanvas(image.width, image.height).getContext('2d');
    context.drawImage(image, 0, 0);

    return [...context.getImageData(image.width - 45, image.height - 45, 1, 1).data];
  });
  expect(corner).toEqual([255, 0, 0, 255]);
});

test('a plan without items has a picture of its layer', async ({ page }) => {
  await draw(page, [], { positions: {}, contents: red, edit: true });
  const { width, height } = await picture(page);

  expect([width, height]).toEqual([2080, 880]);
});

test('a layer is there in the edit mode and takes no click', async ({ page }) => {
  await draw(page, [host(1, 'up')], { positions: { 'element:1': at(0, 0) }, contents: red, edit: true });
  expect(await behind(page, 890, 290)).toEqual([255, 0, 0]);

  const { x, y } = centre(await frame(page, 'element:1'));
  await page.mouse.click(x, y);
  expect(await marked(page)).toEqual(['element:1']);
  await rightClick(page, await empty(page));
  await expect(menu(page).first()).toBeVisible();
});

test('a layer is painted again when its script asks for it, not once the plan is gone', async ({ page }) => {
  await draw(page, [host(1, 'up')], { contents: red });
  await page.evaluate(() => {
    const { view } = window.sample;
    window.sample.view = null;
    view.redraw();
  });
  await expect.poll(() => page.evaluate(() => window.sample.view !== null)).toBe(true);

  await page.evaluate(() => {
    const { redraw } = window.sample.view;
    cy.destroy();
    redraw();
  });
});

test('a layer that throws is reported once, the plan is drawn', async ({ page }) => {
  const logged = errors(page);
  await draw(page, [host(1, 'up')], { contents: { sample: { box: { x: 0, y: 0, w: 'wide', h: null } } } });
  await rendered(page);

  expect((await node(page, 'element:1')).found).toBe(true);
  expect(await page.evaluate(() => Number.isFinite(cy.zoom()))).toBe(true);
  expect(logged.filter(text => text.includes('layer of sample'))).toHaveLength(1);
});
