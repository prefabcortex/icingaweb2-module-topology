const { test, expect } = require('@playwright/test');
const {
  element, group, connection, draw, frame, labelBox, centre, drag, picture, expectInside
} = require('./plan');

const at = (x, y) => ({ x, y });
const tip = page => page.locator('.topology-tip-box');
const rows = page => page.locator('.topology-tip-box > div').allInnerTexts();
const spot = async (page, id) => centre(await frame(page, id));
const rest = async (page, id) => {
  const { x, y } = await spot(page, id);
  await page.mouse.move(x, y);
};
// Longer than the mouse has to rest
const wait = page => page.waitForTimeout(700);
const down = { name: 'web01.example.com', state: 'down', since: 'for 5m 3s', output: 'PING CRITICAL' };
const web = more => element(1, { label: 'Webserver', state: 'down', tip: down, ...more });

test('the tooltip of an element has its host, state, output and problems', async ({ page }) => {
  await draw(page, [web({ tip: {
    ...down, handled: true, services: [{ name: 'http', state: 'critical' }], more: 3
  } })]);
  await expect(tip(page)).toHaveCount(0);
  await rest(page, 'element:1');

  await expect(tip(page)).toBeVisible();
  expect(await rows(page)).toEqual([
    'Webserver', 'web01.example.com', 'is down, is handled for 5m 3s', 'PING CRITICAL', 'http (is critical)', '+3 others'
  ]);
});

test('text in a tooltip is never HTML', async ({ page }) => {
  const hostile = '<img src=x onerror=alert(1)>';
  await draw(page, [web({
    label: hostile, tip: { name: hostile, state: 'down', output: hostile, services: [{ name: hostile, state: 'critical' }] },
    added: { tips: [{ name: hostile, value: hostile }] }
  })]);
  await rest(page, 'element:1');

  await expect(tip(page)).toContainText(hostile);
  await expect(tip(page).locator('img')).toHaveCount(0);
});

test('the tooltip of a connection names its service', async ({ page }) => {
  await draw(page, [
    element(1, { label: 'db01' }), element(2, { label: 'db02' }),
    connection(1, 'element:1', 'element:2', { state: 'critical', tip: { name: 'db02: replication', state: 'critical' } })
  ], { positions: { 'element:1': at(100, 200), 'element:2': at(500, 200) } });
  const [one, two] = [await spot(page, 'element:1'), await spot(page, 'element:2')];
  await page.mouse.move((one.x + two.x) / 2, one.y);

  await expect(tip(page)).toBeVisible();
  expect(await rows(page)).toEqual(['db02: replication', 'is critical']);
});

test('the tooltip of a collapsed group has the problems in it, the worst first', async ({ page }) => {
  const services = state => Array.from({ length: 3 }, (_, i) => ({ name: `s${i}`, state }));
  await draw(page, [
    group(1, { label: 'DMZ' }), group(2, { label: 'Web', parent: 1 }),
    element(1, { label: 'web01', parent: 1, state: 'up', tip: { state: 'up', services: services('warning'), more: 2 } }),
    element(2, { label: 'web02', parent: 2, state: 'down', severity: 128, tip: { state: 'down', handled: true } }),
    element(3, { label: 'web03', parent: 2, state: 'up', tip: { state: 'up', services: services('critical') } })
  ], { collapse: [1] });
  await rest(page, 'group:1');

  await expect(tip(page)).toBeVisible();
  expect(await rows(page)).toEqual([
    'DMZ', 'is down',
    'web03: s0 (is critical)', 'web03: s1 (is critical)', 'web03: s2 (is critical)', 'web01: s0 (warning)', 'web01: s1 (warning)',
    '+4 others'
  ]);
});

test('an element of an extension has a tooltip with the rows of the extension', async ({ page }) => {
  await draw(page, [element(1, {
    label: '', type: 'sample-card', content: {}, added: { tips: [{ name: 'Uptime', value: '12 d' }] }
  })]);
  await rest(page, 'element:1');

  await expect(tip(page)).toHaveText('Uptime12 d');
});

test('what has nothing more to say has no tooltip', async ({ page }) => {
  await draw(page, [
    element(1, { label: 'Internet' }), group(1, { label: 'DMZ' }), element(2, { label: 'web01', parent: 1, state: 'up' })
  ]);
  await rest(page, 'element:1');
  await wait(page);
  await expect(tip(page)).toHaveCount(0);

  // An open group shows what is in it
  const { x, y } = centre(await labelBox(page, 'group:1', 'title'));
  await page.mouse.move(x, y);
  await wait(page);
  await expect(tip(page)).toHaveCount(0);
});

for (const [name, leave] of Object.entries({
  'the mouse leaves the element': page => page.mouse.move(5, 5),
  'the mouse leaves the plan': page => page.mouse.move(1100, 5),
  'it is clicked': async page => { await page.mouse.down(); await page.mouse.up(); },
  'the menu opens': page => page.mouse.click(400, 300, { button: 'right' }),
  'the plan is zoomed': page => page.mouse.wheel(0, 100),
  'the plan is moved': page => page.evaluate(() => { cy.panBy({ x: 10, y: 0 }); })
})) {
  test(`the tooltip goes when ${name}`, async ({ page }) => {
    await draw(page, [web()]);
    await rest(page, 'element:1');
    await expect(tip(page)).toBeVisible();
    await leave(page);

    await expect(tip(page)).toHaveCount(0);
    await wait(page);
    await expect(tip(page)).toHaveCount(0);
  });
}

// Moves the plan so that the middle of the element is there, then rests the mouse on it
const restAt = async (page, x, y, zoom = 1) => {
  await page.evaluate(({ x, y, zoom }) => {
    cy.zoom(zoom);
    const middle = cy.getElementById('element:1').renderedPosition();
    cy.panBy({ x: x - middle.x, y: y - middle.y });
  }, { x, y, zoom });
  await rest(page, 'element:1');
  await expect(tip(page)).toBeVisible();
};
// The boxes of the tooltip, the element and the plan, as left, top, width and height
const boxes = async page => {
  const [box, plan] = await Promise.all([tip(page), page.locator('.topology-plan')].map(async found => {
    const { x, y, width, height } = await found.boundingBox();

    return { left: x, top: y, width, height };
  }));

  return { box, plan, web: await frame(page, 'element:1') };
};
const end = box => at(box.left + box.width, box.top + box.height);

test('the tooltip is on the right of its element, their tops in line', async ({ page }) => {
  await draw(page, [web()]);
  await restAt(page, 500, 350);
  const { box, plan, web: shown } = await boxes(page);

  expectInside(box, plan);
  expect(box.left).toBeGreaterThan(end(shown).x);
  expect(Math.abs(box.top - shown.top)).toBeLessThan(5);
});

test('without room on the right the tooltip is on the left, below or above its element', async ({ page }) => {
  await draw(page, [web()]);
  await restAt(page, 890, 350);
  let now = await boxes(page);
  expectInside(now.box, now.plan);
  expect(end(now.box).x).toBeLessThan(now.web.left);

  // Too narrow for both beside each other
  await page.evaluate(() => { cy.container().style.width = '260px'; cy.resize(); });
  await restAt(page, 130, 200);
  now = await boxes(page);
  expectInside(now.box, now.plan);
  expect(now.box.top).toBeGreaterThan(end(now.web).y);

  await restAt(page, 130, 640);
  now = await boxes(page);
  expectInside(now.box, now.plan);
  expect(end(now.box).y).toBeLessThan(now.web.top);
});

test('the tooltip is in the view when its element is larger than that', async ({ page }) => {
  await draw(page, [web({ label: 'Webserver '.repeat(8), rows: Array.from({ length: 20 }, (_, i) => [`value ${i}`, '1']) })]);
  await restAt(page, 500, 350, 3);
  const { box, plan, web: shown } = await boxes(page);

  expectInside(plan, shown);
  expectInside(box, plan);
  // The mouse goes through it
  expect(await page.evaluate(({ x, y }) => document.elementFromPoint(x, y).tagName, at(box.left + 5, box.top + 5)))
    .toBe('CANVAS');
});

test('the tooltip stays in the column of the plan when a host is open beside it', async ({ page }) => {
  await draw(page, [web({ tip: { ...down, output: 'PING CRITICAL - Packet loss = 100% '.repeat(5) } })]);
  await page.evaluate(() => {
    document.querySelector('#col1').style.right = '50%';
    cy.container().style.width = 'auto';
    cy.resize();
  });
  for (const x of [100, 300, 500]) {
    await restAt(page, x, 350);
    const { box, plan } = await boxes(page);
    expect(plan.width).toBe(600);
    expectInside(box, plan);
  }

  // Narrower than the tooltip would be
  await page.evaluate(() => { cy.container().style.width = '200px'; cy.resize(); });
  await restAt(page, 100, 350);
  const { box, plan } = await boxes(page);
  expectInside(box, plan);
});

test('the tooltip does not move with the mouse inside its element', async ({ page }) => {
  await draw(page, [web()]);
  await restAt(page, 500, 350);
  const { box } = await boxes(page);
  const { x, y } = await spot(page, 'element:1');
  await page.mouse.move(x + 40, y + 10, { steps: 5 });
  await wait(page);

  expect((await boxes(page)).box).toEqual(box);
});

test('the edit mode has tooltips, but not during a drag', async ({ page }) => {
  await draw(page, [web()], { edit: true });
  await rest(page, 'element:1');
  await expect(tip(page)).toBeVisible();
  const from = await spot(page, 'element:1');
  await drag(page, from, at(from.x + 60, from.y + 40), { during: async () => {
    await wait(page);
    await expect(tip(page)).toHaveCount(0);
  } });
});

test('the tooltip stays when Icinga loads the plan again', async ({ page }) => {
  await draw(page, [web()]);
  await rest(page, 'element:1');
  await expect(tip(page)).toBeVisible();
  await page.evaluate(() => {
    const old = document.querySelector('.topology-plan');
    const fresh = old.cloneNode();
    fresh.dataset.elements = fresh.dataset.elements.replace('5m 3s', '5m 13s');
    old.replaceWith(fresh);
    window.cy = window.topology.draw(fresh);
  });

  await expect(tip(page)).toContainText('for 5m 13s');
});

test('the tooltip is not in the picture of the plan', async ({ page }) => {
  await draw(page, [web()]);
  const before = await picture(page);
  await rest(page, 'element:1');
  await expect(tip(page)).toBeVisible();

  expect(await picture(page)).toEqual(before);
});
