const { test, expect } = require('@playwright/test');
const {
  element, group, connection, draw, frame, prims, colors, picture, rendered, mark, planColor
} = require('./plan');

// What an extension can ask for, see Look.php and looks.js

const at = (x, y) => ({ x, y });
const positions = { 'element:1': at(100, 100), 'element:2': at(500, 100) };
const pair = (first = {}, line = {}) => [
  element(1, { label: 'web01', ...first }),
  element(2, { label: 'db01' }),
  connection(1, 'element:1', 'element:2', line)
];
// A style of an element as Cytoscape has it now
const style = (page, id, name) => page.evaluate(([id, name]) => cy.getElementById(id).style(name), [id, name]);
// How often the plan is drawn again in some time, once it has been drawn. Cytoscape may draw once more by itself.
const draws = async (page, ms) => {
  await rendered(page);

  return page.evaluate(ms => new Promise(resolve => {
    let count = 0;
    cy.on('render', () => count++);
    setTimeout(() => resolve(count), ms);
  }), ms);
};

test('an element with an opacity is drawn paler, in the same place', async ({ page }) => {
  await draw(page, pair(), { positions });
  const box = await frame(page, 'element:1');
  const plain = await colors(page, box);
  await draw(page, pair({ look: { opacity: 0.4 } }), { positions });

  expect(await frame(page, 'element:1')).toEqual(box);
  expect(await page.evaluate(() => cy.getElementById('element:1').effectiveOpacity())).toBeCloseTo(0.4);
  expect(await colors(page, box)).not.toEqual(plain);
});

test('what is faded by the plan and has an opacity is faded by both', async ({ page }) => {
  await draw(page, pair({ look: { opacity: 0.4 } }), { positions });
  await page.evaluate(() => {
    cy.getElementById('element:1').addClass('faded');
  });
  // The plan fades in 150 ms
  await expect.poll(async () => Number(await style(page, 'element:1', 'opacity'))).toBeCloseTo(0.15 * 0.4);
  expect(Number(await style(page, 'element:2', 'opacity'))).toBe(1);
});

test('what is in a group with an opacity fades with it', async ({ page }) => {
  await draw(page, [group(1, { label: 'DMZ', look: { opacity: 0.5 } }), element(1, { label: 'web01', parent: 1 })]);

  expect(await page.evaluate(() => cy.getElementById('element:1').effectiveOpacity())).toBeCloseTo(0.5);
});

for (const shape of ['box', 'ellipse', 'cloud', 'database']) {
  test(`an element with the shape ${shape} gets a background, its text stays`, async ({ page }) => {
    await draw(page, [element(1, { label: 'web01', shape })]);
    const box = await frame(page, 'element:1');
    const plain = await colors(page, box);
    await draw(page, [element(1, { label: 'web01', shape, look: { background: 'red' } })]);
    const tinted = await colors(page, box);

    expect(await frame(page, 'element:1')).toEqual(box);
    expect(tinted).not.toEqual(plain);
    // Not one flat color: the text is still there
    expect(new Set(tinted).size).toBeGreaterThan(10);
  });
}

test('the background of an element is a tint between its own color and the color asked for', async ({ page }) => {
  await draw(page, [element(1, { label: 'web01', look: { background: 'green' } })]);
  const mixed = await page.evaluate(() => {
    const { theme } = cy.scratch('drawing');

    return [theme.mix('element', 'ok', 0), theme.mix('element', 'ok', 0.25), theme.mix('element', 'ok', 1)];
  });

  expect(await page.evaluate(() => cy.getElementById('element:1').data('lookBackground'))).toBe(mixed[1]);
  expect(new Set(mixed).size).toBe(3);
  expect(mixed[1]).toMatch(/^#[0-9a-f]{6}$/);
});

test('a group gets a background and keeps the dashed frame, a tile too', async ({ page }) => {
  const plan = [group(1, { label: 'DMZ', look: { background: 'blue' } }), element(1, { label: 'web01', parent: 1 })];
  await draw(page, plan);
  const color = await style(page, 'group:1', 'background-color');

  expect(await style(page, 'element:1', 'background-color')).not.toBe(color);
  expect(await style(page, 'group:1', 'border-style')).toBe('dashed');
  await draw(page, plan, { collapse: ['group:1'] });
  expect(await style(page, 'group:1', 'background-color')).toBe(color);
});

test('a line style changes the line of a connection and the frame of an element', async ({ page }) => {
  await draw(page, pair({ look: { line: 'dotted' } }, { look: { line: 'dashed' } }), { positions });

  expect(await style(page, 'connection:1', 'line-style')).toBe('dashed');
  expect(await style(page, 'element:1', 'border-style')).toBe('dotted');
  expect(await style(page, 'element:2', 'border-style')).toBe('solid');
});

test('an element that draws its own frame gets the line style too', async ({ page }) => {
  await draw(page, [element(1, { label: 'db01', shape: 'database', look: { line: 'dashed' } })]);
  const outline = (await prims(page, 'element:1')).find(prim => prim.frame);

  expect(outline.dash).toEqual([6, 3]);
});

test('a marked element is marked the same with a line style', async ({ page }) => {
  await draw(page, pair({ look: { line: 'dashed' } }), { positions, edit: true });
  await mark(page, 'element:1');

  expect(await style(page, 'element:1', 'border-width')).toBe('3px');
});

test('a connection with a label takes the look on both of its lines, its label only fades', async ({ page }) => {
  await draw(page, pair({}, { label: 'Replication', look: { line: 'dashed', opacity: 0.5, flow: 0 } }));

  for (const id of ['connection:1:from', 'connection:1:to']) {
    expect(await style(page, id, 'line-style')).toBe('dashed');
    expect(Number(await style(page, id, 'opacity'))).toBeCloseTo(0.5);
  }

  expect(Number(await style(page, 'connection:1', 'opacity'))).toBeCloseTo(0.5);
  expect(await page.evaluate(() => cy.getElementById('connection:1').data('lookLine'))).toBeUndefined();
});

test('a connection that flows has dashes that move from its start to its end', async ({ page }) => {
  await draw(page, pair({}, { look: { flow: 0.8 } }), { positions });
  // It moves 20 times a second
  const offset = () => page.evaluate(() => new Promise(resolve => setTimeout(
    () => resolve(cy.getElementById('connection:1').numericStyle('line-dash-offset')),
    120
  )));

  expect(await style(page, 'connection:1', 'line-style')).toBe('dashed');
  expect(await page.evaluate(() => cy.getElementById('connection:1').data('lookFlow'))).toBeGreaterThan(100);
  const first = await offset();
  expect(await offset()).not.toBe(first);
  // Toward the end of the line the offset goes down
  expect(first).toBeLessThanOrEqual(0);
});

test('a faster flow moves further in the same time, a reverse one the other way', async ({ page }) => {
  const speed = look => draw(page, pair({}, { look }), { positions })
    .then(() => page.evaluate(() => cy.getElementById('connection:1').data('lookFlow')));
  const slow = await speed({ flow: 0.1 });
  const fast = await speed({ flow: 1 });

  expect(slow).toBeGreaterThan(0);
  expect(fast).toBeGreaterThan(slow);
  expect(await speed({ flow: 1, reverse: true })).toBe(-fast);
});

test('a plan is only drawn again and again while something flows', async ({ page }) => {
  await draw(page, pair({ look: { opacity: 0.5 } }, { look: { line: 'dashed' } }), { positions });
  expect(await draws(page, 500)).toBeLessThanOrEqual(1);

  // Standing still, the dashes are there and nothing moves
  await draw(page, pair({}, { look: { flow: 0 } }), { positions });
  expect(await style(page, 'connection:1', 'line-style')).toBe('dashed');
  expect(await draws(page, 500)).toBeLessThanOrEqual(1);

  await draw(page, pair({}, { look: { flow: 0.5 } }), { positions });
  const moving = await draws(page, 1000);
  expect(moving).toBeGreaterThan(10);
  // Not with each picture of the screen: each one draws the whole plan
  expect(moving).toBeLessThanOrEqual(22);
});

test('what pulses fades out and in, also while the plan fades it', async ({ page }) => {
  await draw(page, pair({ look: { pulse: 1 } }), { positions });
  const seen = () => page.evaluate(() => new Promise(resolve => {
    const values = [];
    const timer = setInterval(() => values.push(Number(cy.getElementById('element:1').style('opacity'))), 60);
    setTimeout(() => {
      clearInterval(timer);
      resolve([Math.min(...values), Math.max(...values)]);
    }, 900);
  }));

  const [least, most] = await seen();
  expect(least).toBeLessThan(0.5);
  expect(least).toBeGreaterThanOrEqual(0.29);
  expect(most).toBeGreaterThan(0.9);
  expect(Number(await style(page, 'element:2', 'opacity'))).toBe(1);

  await page.evaluate(() => {
    cy.getElementById('element:1').addClass('faded');
  });
  // The plan fades in 150 ms
  await expect.poll(async () => (await seen())[1]).toBeLessThanOrEqual(0.16);
});

test('a line and a frame get the color and the width of a look', async ({ page }) => {
  await draw(page, pair({ look: { lineColor: 'red', lineWidth: 5 } }, { look: { lineColor: 'blue', lineWidth: 6 } }), {
    positions
  });
  const color = (id, name) => style(page, id, name).then(value => value.replace(/\s/g, ''));

  expect(await color('element:1', 'border-color')).toBe(await planColor(page, 'critical'));
  expect(await style(page, 'element:1', 'border-width')).toBe('5px');
  expect(await color('connection:1', 'line-color')).toBe(await planColor(page, 'select'));
  expect(await style(page, 'connection:1', 'width')).toBe('6px');
  expect(await style(page, 'element:2', 'border-width')).toBe('2px');
});

test('an element that draws its own frame draws it in the color and width of a look', async ({ page }) => {
  await draw(page, [element(1, { label: 'db01', shape: 'database', look: { lineColor: 'green', lineWidth: 4 } })]);
  const outline = (await prims(page, 'element:1')).find(prim => prim.frame);

  expect(outline).toMatchObject({ stroke: 'ok', line: 4 });
});

test('nothing moves for who asked the system for less motion', async ({ page }) => {
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await draw(page, pair({}, { look: { flow: 0.5 } }), { positions });

  expect(await style(page, 'connection:1', 'line-style')).toBe('dashed');
  expect(await draws(page, 500)).toBeLessThanOrEqual(1);
});

test('the flow ends with the plan', async ({ page }) => {
  await draw(page, pair({}, { look: { flow: 0.5 } }), { positions });
  const frames = await page.evaluate(() => new Promise(resolve => {
    cy.destroy();
    let count = 0;
    const request = window.requestAnimationFrame;
    window.requestAnimationFrame = callback => {
      count++;

      return request(callback);
    };
    setTimeout(() => resolve(count), 300);
  }));

  // The one that was waiting when the plan went
  expect(frames).toBeLessThanOrEqual(1);
});

test('the picture of a plan has the looks, a flow stands still in it', async ({ page }) => {
  await draw(page, pair(), { positions });
  const plain = await picture(page);
  await draw(page, pair({ look: { background: 'red', line: 'dashed' } }, { look: { flow: 1 } }), { positions });
  const first = await picture(page);
  await rendered(page);
  const second = await picture(page);

  expect(first.sum).not.toBe(plain.sum);
  expect(first.width).toBe(plain.width);
  expect(second.sum).toBe(first.sum);
});

test('a look that is not known changes nothing', async ({ page }) => {
  await draw(page, pair({ look: { background: 'pink', glow: 3 } }), { positions });

  expect(await page.evaluate(() => cy.getElementById('element:1').data('lookBackground'))).toBeUndefined();
  expect(await page.evaluate(() => window.notices)).toEqual([]);
});
