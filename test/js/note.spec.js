const { test, expect } = require('@playwright/test');
const { draw, element, frame, colors, picture } = require('./plan');

// A sticky note, see NoteElement.php and note.js

const SCRIPTS = { scripts: ['topology/note'] };
const at = (x, y) => ({ x, y });
const note = (id, content, more = {}) => element(id, {
  label: '', type: 'topology-note', content, sized: true, bare: true, steady: true, ...more
});
// The colors of the paper, as the canvas has them: 0xAABBGGRR
const YELLOW_DARK = 0xff52c5d6;
const BLUE_DARK = 0xffe3b07f;
const corner = async (page, id) => {
  const box = await frame(page, id);

  return colors(page, { left: box.left + 3, top: box.top + 3, width: 2, height: 2 });
};
const height = (page, id) => page.evaluate(id => cy.getElementById(id).height(), id);

test('a note is paper in its color, yellow if it has none or one that is not known', async ({ page }) => {
  await draw(page, [note(1, { text: 'Hi' }), note(2, { text: 'Hi', paper: 'blue' }), note(3, { paper: 'black' })], {
    ...SCRIPTS, positions: { 'element:1': at(100, 100), 'element:2': at(350, 100), 'element:3': at(600, 100) }
  });

  expect(new Set(await corner(page, 'element:1'))).toEqual(new Set([YELLOW_DARK]));
  expect(new Set(await corner(page, 'element:2'))).toEqual(new Set([BLUE_DARK]));
  expect(new Set(await corner(page, 'element:3'))).toEqual(new Set([YELLOW_DARK]));
});

test('a note is 170 by 90 and grows with its text, never below it', async ({ page }) => {
  const long = 'A long text that needs many lines on a small note. '.repeat(8);
  await draw(page, [note(1, {}), note(2, { title: 'Read me', text: long }), note(3, { text: long })], {
    ...SCRIPTS, positions: {
      'element:1': at(100, 100), 'element:2': at(350, 100), 'element:3': at(600, 100), 'element:3:size': at(100, 20)
    }
  });

  expect(await page.evaluate(() => cy.getElementById('element:1').width())).toBe(170);
  expect(await height(page, 'element:1')).toBe(90);
  expect(await height(page, 'element:2')).toBeGreaterThan(200);
  // Sized by the user to 100 by 20
  expect(await page.evaluate(() => cy.getElementById('element:3').width())).toBe(100);
  expect(await height(page, 'element:3')).toBeGreaterThan(await height(page, 'element:2'));
});

test('text that looks like HTML and an icon that is not known are drawn as they are', async ({ page }) => {
  const logged = [];
  page.on('console', message => message.type() === 'error' && logged.push(message.text()));
  page.on('pageerror', error => logged.push(error.message));
  await draw(page, [note(1, { title: '<img src=x onerror=alert(1)>', text: '<script>alert(1)</script>', icon: 'no-such' })], SCRIPTS);

  expect(await page.locator('img, script:not([src])').evaluateAll(all => all.filter(one => /alert/.test(one.outerHTML)))).toEqual([]);
  expect(await height(page, 'element:1')).toBeGreaterThanOrEqual(90);
  expect(logged).toEqual([]);
});

test('a note is in the picture of the plan', async ({ page }) => {
  await draw(page, [element(1, { label: 'web01' })], { positions: { 'element:1': at(0, 0) } });
  const plain = await picture(page);
  await draw(page, [element(1, { label: 'web01' }), note(2, { text: 'Hi' })], {
    ...SCRIPTS, positions: { 'element:1': at(0, 0), 'element:2': at(0, 150) }
  });
  const withNote = await picture(page);

  expect(withNote.height).toBeGreaterThan(plain.height);
  expect(withNote.sum).not.toBe(plain.sum);
});
