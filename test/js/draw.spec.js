const { test, expect } = require('@playwright/test');
const { element, group, connection, draw, frame, labelBox, prims, colors, rendered } = require('./plan');

const at = (x, y) => ({ x, y });

// renderer.js wraps a method of Cytoscape that is not documented. An update of Cytoscape that drops it fails here.
test('Cytoscape still draws nodes the way the module extends', async ({ page }) => {
  await draw(page, [element(1, { label: 'web01' })]);

  expect(await page.evaluate(() => typeof cytoscape('renderer', 'canvas').prototype.drawNode)).toBe('function');
  // The frame alone has two colors, its fill and the page behind its round corners
  expect(new Set(await colors(page, await labelBox(page, 'element:1'))).size).toBeGreaterThan(2);
  expect(await page.evaluate(() => window.notices)).toEqual([]);
});

test('without that method of Cytoscape the user is told that the plan is not drawn', async ({ page }) => {
  await draw(page, [element(1, { label: 'web01' })]);
  await page.evaluate(() => {
    const renderer = cytoscape('renderer', 'canvas').prototype;
    const { drawNode } = renderer;
    delete renderer.drawNode;
    const container = cy.container();
    cy.destroy();
    window.topology.plans.delete(container);
    window.topology.draw(container).destroy();
    renderer.drawNode = drawNode;
  });

  expect(await page.evaluate(() => window.notices)).toEqual(['Not drawn']);
});

// SHAPES in shapes.js, add a new one here
const shapes = ['box', 'junction', 'ellipse', 'hexagon', 'diamond', 'cloud', 'database', 'queue', 'stack', 'shield',
  'document', 'virtual'];

for (const shape of shapes) {
  test(`an element with the shape ${shape} is drawn with its label`, async ({ page }) => {
    await draw(page, [element(1, { label: 'Webserver web01', rows: [['requests', '1115']], shape })]);

    // Text has many colors where its edges are smoothed
    expect(new Set(await colors(page, await labelBox(page, 'element:1'))).size).toBeGreaterThan(10);
    const drawn = new Set(await colors(page, await frame(page, 'element:1')));
    drawn.delete(0);
    expect(drawn.size).toBeGreaterThan(10);
  });
}

// Cytoscape copies the picture of a node to those of the same style and size, see Renderer.unique()
test('two elements of the same size show their own labels', async ({ page }) => {
  await draw(page, [element(1, { label: 'web01' }), element(2, { label: 'db02' })], {
    positions: { 'element:1': at(100, 100), 'element:2': at(400, 100) }
  });

  expect((await frame(page, 'element:1')).width).toBe((await frame(page, 'element:2')).width);
  expect(await colors(page, await labelBox(page, 'element:1')))
    .not.toEqual(await colors(page, await labelBox(page, 'element:2')));
});

test('all that an element shows is drawn: icon, title, address, values, what is above it and its badges', async ({ page }) => {
  await draw(page, [element(1, {
    label: 'web01', address: '10.0.0.1', rows: [['requests', '1115', '/ 2000']], above: [['load5', '0.3']],
    problem: 'Disk full', services: { ok: 3, critical: 1 }
  })]);

  const texts = (await prims(page, 'element:1')).map(prim => prim.text).filter(Boolean);
  expect(texts).toEqual(['S', 'web01', '10.0.0.1', 'requests', '1115', '/ 2000', 'load5', '0.3', 'Disk full', '1', '3']);
});

test('a marked element with its own frame is drawn in the color of marking', async ({ page }) => {
  await draw(page, [element(1, { label: 'web01', shape: 'cloud', state: 'up' })], { edit: true });
  const before = await colors(page, await frame(page, 'element:1'));
  await page.evaluate(() => { cy.getElementById('element:1').select(); });
  await rendered(page);

  expect(await colors(page, await frame(page, 'element:1'))).not.toEqual(before);
});

test('the room above an element shows in the edit mode only', async ({ page }) => {
  const web = [element(1, { label: 'web01', above: [['load5', '0.3']] })];
  const dashed = async () => (await prims(page, 'element:1')).filter(prim => prim.dash).length;
  await draw(page, web, { edit: true });
  expect(await dashed()).toBe(1);
  await draw(page, web);

  expect(await dashed()).toBe(0);
});

// What an attacker could put into a field. It must only ever be drawn as text.
const EVIL = '"><img src=x onerror="window.hacked=1"><script>window.hacked=1</script>';

test('no text of a plan is read as HTML', async ({ page }) => {
  const evil = id => element(id, {
    label: EVIL, icon: EVIL, address: EVIL, rows: [[EVIL, EVIL, EVIL]], above: [[EVIL, EVIL, EVIL]], problem: EVIL,
    state: EVIL, services: { critical: EVIL, [EVIL]: 2 }, shape: id === 1 ? 'cloud' : EVIL
  });
  await draw(page, [
    group(1, { label: EVIL, icon: EVIL }),
    group(2, { label: EVIL, icon: EVIL }),
    { ...evil(1), data: { ...evil(1).data, parent: 'group:1' } },
    { ...evil(2), data: { ...evil(2).data, parent: 'group:2' } },
    evil(3),
    connection(1, 'element:1', 'element:3', { label: EVIL })
  ], { collapse: [2], edit: true, name: EVIL });
  await page.waitForTimeout(300);

  expect(await page.evaluate(() => window.hacked)).toBeUndefined();
  expect(await page.locator('img, .topology-plan script').count()).toBe(0);
  // Only Cytoscape's canvases and the element the icon font is asked with
  expect(await page.locator('.topology-plan *:not(canvas, div, i)').count()).toBe(0);
  expect((await prims(page, 'element:1')).filter(prim => prim.text === EVIL).length).toBeGreaterThanOrEqual(8);
  expect((await prims(page, 'group:1')).filter(prim => prim.text === EVIL)).toHaveLength(1);
  expect((await prims(page, 'connection:1')).filter(prim => prim.text === EVIL)).toHaveLength(1);
  // As wide as its text
  expect((await labelBox(page, 'group:1', 'title')).width).toBeGreaterThan(100);
});
