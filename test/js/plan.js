const path = require('path');
const { expect } = require('@playwright/test');

const row = ([name, value, suffix = '']) => ({ name, value, suffix });

// An element as the module gets it from the server, see ElementNode.php
// rows: [name, value, suffix] in its label, above: the same above it
// problem: the line of the worst service above it, see Stat.php
// tip: what its tooltip says about its host, see Tip.php
// severity: Icinga's, above 16 is a problem, a handled one is lower than an unhandled one of the same state
// problems: the states of its host and those an extension gave it that nobody handles, see GraphItem.php
// look: what an extension wants of it, see Look.php
// added: what else an extension adds to it, see Item.php: { rows, badges, tips, actions, acts }
// type: of an extension, like 'sample-card', with its content, see ElementNode.php. sized: the user can size it,
// bare: it has no frame, steady: it does not fade
function element(id, {
  label, icon = 'server', rows = [], above = [], problem, shape, parent, state, severity, handled, problems, services, url,
  address, tip, look, added = {}, type, content, sized, bare, steady
} = {}) {
  const data = {
    id: `element:${id}`,
    parent: parent && `group:${parent}`,
    label: { title: label, icon, address, ...(rows.length && { tables: [{ rows: rows.map(row) }] }) },
    above: above.length || problem ? {
      lines: above.length + 1,
      ...(above.length && { rows: above.map(row) }),
      ...(problem && { stat: { state: 'critical', name: problem } })
    } : undefined,
    state,
    severity,
    handled,
    problems,
    services,
    url,
    tip,
    look,
    ...added,
    type,
    content,
    sized,
    bare,
    steady
  };

  return { data, ...((shape || type) && { classes: type ? 'typed' : shape }) };
}

// A group, see GroupNode.php
function group(id, { label, parent, icon, look, added = {} } = {}) {
  return {
    data: { id: `group:${id}`, parent: parent && `group:${parent}`, label: { title: label, icon }, look, ...added },
    classes: 'group'
  };
}

// A line between two ids, like 'element:1', see ConnectionEdge.php
function connection(id, source, target, { label, state, problems, tip, look, added = {} } = {}) {
  return { data: { id: `connection:${id}`, source, target, label: label && { title: label }, state, problems, tip, look, ...added } };
}

// Opens the plan and waits until it is laid out and drawn
// positions: { 'element:1': { x, y } } instead of the layout by ELK
// collapse: ids of the groups that are collapsed, focus: only the problems are not faded
// edit: with the buttons, forms and properties of the edit mode
// steps: the newest ones on the server, like { undo: 2, redo: 1 }
// since: the newest step when the edit session started, without it the session starts now
// name: of the plan, the file of its picture has it
// actions: what the extensions add to the menu of the plan, see Action.php
// buttons: those of the extensions that are on, like 'sample-watch'
// contents: what the extensions gave the plan, by module, like { sample: { seconds: 5 } }
// scripts: those of the extensions, the page has test/js/extension/sample.js
async function draw(page, elements, {
  direction = 'right', lines = 'curved', positions, collapse = [], focus = false, edit = false, steps = {}, since,
  name = 'Plan', actions = [], buttons = [], contents = {}, scripts = ['sample/sample']
} = {}) {
  // An extension tests on a page with its own scripts, see frontend.sh
  await page.goto('file://' + (process.env.TOPOLOGY_PAGE ?? path.join(__dirname, 'plan.html')));
  await page.evaluate(({
    elements, direction, lines, layouts, positioned, collapse, focus, edit, steps, since, name, actions, buttons,
    contents, scripts
  }) => {
    // Those of an extension under test, see extension/page.js
    scripts = [...scripts, ...(window.EXTENSION_SCRIPTS ?? [])];
    const container = document.createElement('div');
    container.className = 'topology-plan';
    Object.assign(container.dataset, {
      plan: '1', name, lines, direction, highlight: 'hover', collapse, collapseDefault: '', focus,
      layouts: JSON.stringify(layouts), undrawn: 'Not drawn', actions: JSON.stringify(actions),
      buttons: JSON.stringify(buttons),
      contents: JSON.stringify(contents),
      scripts: JSON.stringify(scripts),
      words: JSON.stringify({ refused: 'Refused', down: 'is down', critical: 'is critical', handled: 'is handled', more: '+%d others' })
    });
    container.dataset.elements = JSON.stringify(elements);
    const content = document.querySelector('.content');
    // The buttons of PlanControls.php that the menu shows too
    content.insertAdjacentHTML('beforebegin', `<div class="topology-controls">
      <button type="button" class="topology-download" data-label="Download image"><i></i></button>
      <button type="button" class="topology-fit" data-label="Show the whole plan"><i></i></button>
    </div>`);
    if (! edit) {
      content.insertAdjacentHTML('beforeend', '<form class="topology-act" action="/act"></form>');
    } else {
      const button = (action, text, more = '') => `<button type="button" class="topology-action" ${more}`
        + ` data-action="${action}" disabled><i></i><span>${text}</span></button>`;
      container.dataset.edit = 'edit';
      container.dataset.properties = JSON.stringify({ plan: '/p', element: '/e', group: '/g', connection: '/c' });
      content.insertAdjacentHTML('beforeend', `
        <form class="topology-edit" action="/edit"></form>
        <form class="topology-layout" action="/layout"></form>
        <form class="topology-add" action="/add"></form>
        <form class="topology-view" action="/view"></form>
        <form class="topology-step" action="/undo"></form>
        <div class="topology-host topology-tool" data-host="" data-type="" data-here="Add empty element here">
          <i class="icon fa fa-plus"></i>Empty element</div>
        <div class="topology-host topology-tool" data-host="" data-type="sample-card" data-here="Add here: Card">
          <i class="icon fa fa-note-sticky"></i>Card</div>
        <div class="topology-tools">
          <section class="topology-section" data-section="marked">
            <h3><button type="button" aria-expanded="true">Marked</button></h3>
            ${button('connect', 'Connect', 'data-disconnect="Disconnect"')}
            ${button('group', 'Group')}${button('ungroup', 'Ungroup')}${button('delete', 'Delete')}
          </section>
          <section class="topology-section folded" data-section="plan">
            <h3><button type="button" aria-expanded="false">Plan</button></h3>
            <button type="button" class="topology-undo" data-action="undo" data-step="${steps.undo ?? 0}" disabled>
              Undo</button>
            <button type="button" class="topology-undo" data-action="redo" data-step="${steps.redo ?? 0}" disabled>
              Redo</button>
            <a class="topology-snapshots" href="http://localhost/snapshots?plan=1">Snapshots</a>
          </section>
        </div>
        <div class="topology-properties" id="properties">Choose one</div>
        <div class="topology-grip" data-sidebar="tools"></div>
        <div class="topology-grip" data-sidebar="properties"></div>`);
    }

    content.append(container);
    // Icinga keeps the URL of the page here, toggleGroup() changes it
    $(content.parentElement).data('icingaUrl', '/topology?plan=1');

    if (since !== undefined) {
      window.topology.sessions.set('1', 'started');
      window.topology.editor.since.set('started', since);
    }

    const cy = window.topology.draw(container);
    window.cy = cy;
    const rendered = () => new Promise(resolve => {
      cy.one('render', () => resolve());
      cy.forceRender();
    });

    // With fixed positions there is no layout
    return (positioned ? Promise.resolve() : new Promise(resolve => cy.one('layoutstop', () => resolve())))
      .then(rendered);
  }, {
    elements,
    direction,
    lines,
    layouts: positions ? { [direction]: JSON.stringify(positions) } : {},
    // Else ELK lays the plan out, as the places of groups and labels are not needed
    positioned: Boolean(positions) && elements.every(({ data }) => ! data.id.startsWith('element:') || positions[data.id]),
    collapse: collapse.join(','),
    focus: focus ? '1' : '',
    edit,
    steps,
    since,
    name,
    actions,
    buttons,
    contents,
    scripts
  });
}

// What Cytoscape has of an id: whether it is drawn, its classes and the data of the state
function node(page, id) {
  return page.evaluate(id => {
    const ele = cy.getElementById(id);
    const { state, severity, handled } = ele.nonempty() ? ele.data() : {};

    return { found: ele.nonempty(), tile: ele.hasClass('tile'), faded: ele.hasClass('faded'), state, severity, handled };
  }, id);
}

// The lines as 'source>target'
function lines(page) {
  return page.evaluate(() => cy.edges().map(edge => `${edge.source().id()}>${edge.target().id()}`));
}

// All that is drawn for an id besides its frame: texts and paths, see rows.js
function prims(page, id) {
  return page.evaluate(id => require('topology/art').of(cy.getElementById(id)).flatMap(art => art.prims), id);
}

// The numbers of the badges of an element or tile
async function badgeCounts(page, id) {
  return (await prims(page, id)).filter(prim => prim.fill === 'badge').map(prim => prim.text);
}

// The color of the border and a color of the plan (--topology-down), both as Cytoscape writes colors
function borderColor(page, id) {
  return page.evaluate(id => cy.getElementById(id).style('border-color').replace(/\s/g, ''), id);
}

function planColor(page, name) {
  return page.evaluate(name => {
    const probe = document.createElement('i');
    probe.style.color = getComputedStyle(cy.container()).getPropertyValue('--topology-' + name);
    document.body.append(probe);
    const color = getComputedStyle(probe).color.replace(/\s/g, '');
    probe.remove();

    return color;
  }, name);
}

// The fields of what was sent to a form of the edit mode: '/edit', '/layout', '/add', '/undo'
function sent(page, action = '/edit') {
  return page.evaluate(action => window.sent.filter(({ url }) => url === action).map(({ fields }) => fields), action);
}

// The URLs Icinga was told to load
function loaded(page) {
  return page.evaluate(() => window.loaded);
}

// Waits until the plan is drawn again after the view changed
function rendered(page) {
  return page.evaluate(() => new Promise(resolve => {
    cy.one('render', () => resolve());
    cy.forceRender();
  }));
}

// Where an element is in the model, not on the screen
function position(page, id) {
  return page.evaluate(id => ({ ...cy.getElementById(id).position() }), id);
}

const centre = box => ({ x: box.left + box.width / 2, y: box.top + box.height / 2 });

// Moves the mouse from one point of the page to another with the button down
// shift: held once the drag started, until the button is let go
// during: runs before the button is let go
async function drag(page, from, to, { shift = false, during = async () => {} } = {}) {
  await page.mouse.move(from.x, from.y);
  await page.mouse.down();
  await page.mouse.move((from.x + to.x) / 2, (from.y + to.y) / 2, { steps: 5 });
  if (shift) {
    await page.keyboard.down('Shift');
  }

  await page.mouse.move(to.x, to.y, { steps: 5 });
  await during();
  await page.mouse.up();
  if (shift) {
    await page.keyboard.up('Shift');
  }
}

// The ids of what is marked, and of what is marked in the plan: the names of the enabled buttons
function marked(page) {
  return page.evaluate(() => cy.$(':selected').map(ele => ele.id()).sort());
}

function mark(page, ...ids) {
  return page.evaluate(ids => ids.forEach(id => cy.getElementById(id).select()), ids);
}

function enabled(page) {
  return page.evaluate(() => [...document.querySelectorAll('.topology-action:not(:disabled)')]
    .map(button => button.dataset.action).sort());
}

// Where the line of a connection starts and ends, in the page
function endpoints(page, id) {
  return page.evaluate(id => {
    const { left, top } = cy.container().getBoundingClientRect();
    const toPage = ({ x, y }) => ({ x: left + x * cy.zoom() + cy.pan().x, y: top + y * cy.zoom() + cy.pan().y });
    const edge = cy.getElementById(id);

    return { source: toPage(edge.sourceEndpoint()), target: toPage(edge.targetEndpoint()) };
  }, id);
}

// The box of an element or group as drawn, a group without its header
function frame(page, id) {
  return page.evaluate(id => {
    const node = cy.getElementById(id);
    const { x, y } = node.renderedPosition();
    const { left, top } = cy.container().getBoundingClientRect();
    const width = node.renderedOuterWidth();
    const height = node.renderedOuterHeight();

    return { left: left + x - width / 2, top: top + y - height / 2, width, height };
  }, id);
}

// Where a part of what is drawn for an element or group is on the page: 'label', 'above' or 'badges' of an element,
// 'header' of a group, or the 'title' or 'button' in it, or its 'corner'. Null if it has no such part.
function labelBox(page, id, part = 'label') {
  return page.evaluate(({ id, part }) => {
    const box = require('topology/parts').box(cy.getElementById(id), part);
    const { left, top } = cy.container().getBoundingClientRect();
    const [zoom, pan] = [cy.zoom(), cy.pan()];

    return box && {
      left: left + pan.x + box.x * zoom, top: top + pan.y + box.y * zoom, width: box.w * zoom, height: box.h * zoom
    };
  }, { id, part });
}

// The badges of an element: 18 high, in the middle, their bottom 26 below the box (see art.js)
const badgesBox = (page, id) => labelBox(page, id, 'badges');

// The colors Cytoscape has drawn in a box of the page, as numbers. Its canvas has more pixels than the page.
function colors(page, box) {
  return page.evaluate(({ left, top, width, height }) => {
    const canvas = cy.container().querySelector('canvas[data-id="layer2-node"]');
    const origin = canvas.getBoundingClientRect();
    const ratio = canvas.width / origin.width;
    const { data } = canvas.getContext('2d').getImageData(
      Math.round((left - origin.left) * ratio), Math.round((top - origin.top) * ratio),
      Math.round(width * ratio), Math.round(height * ratio)
    );

    return Array.from(new Uint32Array(data.buffer));
  }, box);
}

// The picture of the whole plan, see image.js: its size and a number that differs if a pixel does
function picture(page) {
  return page.evaluate(async () => {
    const bitmap = await createImageBitmap(await require('topology/image').picture(cy));
    const canvas = new OffscreenCanvas(bitmap.width, bitmap.height);
    const context = canvas.getContext('2d');
    context.drawImage(bitmap, 0, 0);
    const pixels = new Uint32Array(context.getImageData(0, 0, bitmap.width, bitmap.height).data.buffer);
    let sum = 0;
    for (let i = 0; i < pixels.length; i++) {
      sum = (Math.imul(sum, 31) + pixels[i]) | 0;
    }

    return { width: bitmap.width, height: bitmap.height, sum, colors: new Set(pixels).size };
  });
}

const right = box => box.left + box.width;
const bottom = box => box.top + box.height;

// Boxes may be 1px off: the browser rounds
const TOLERANCE = 1;

function expectInside(inner, outer) {
  expect(inner.left).toBeGreaterThanOrEqual(outer.left - TOLERANCE);
  expect(inner.top).toBeGreaterThanOrEqual(outer.top - TOLERANCE);
  expect(right(inner)).toBeLessThanOrEqual(right(outer) + TOLERANCE);
  expect(bottom(inner)).toBeLessThanOrEqual(bottom(outer) + TOLERANCE);
}

// A point on the border of a box, or of the ellipse in it, 3px off at most
function expectOnBorder({ x, y }, box, shape = 'box') {
  const [a, b] = [box.width / 2, box.height / 2];
  const [dx, dy] = [x - box.left - a, y - box.top - b];
  const off = shape === 'ellipse'
    ? Math.abs(Math.hypot(dx / a, dy / b) - 1) * Math.min(a, b)
    : Math.min(Math.abs(Math.abs(dx) - a), Math.abs(Math.abs(dy) - b));
  expect(off, `${JSON.stringify({ x, y })} is not on the border of ${JSON.stringify(box)}`).toBeLessThanOrEqual(3);
}

function expectApart(a, b) {
  const apart = right(a) <= b.left + TOLERANCE || right(b) <= a.left + TOLERANCE
    || bottom(a) <= b.top + TOLERANCE || bottom(b) <= a.top + TOLERANCE;
  expect(apart, `${JSON.stringify(a)} overlaps ${JSON.stringify(b)}`).toBe(true);
}

module.exports = {
  loaded, rendered, position, centre, drag, sent, marked, mark, enabled,
  element, group, connection, draw, node, lines, prims, badgeCounts, borderColor, planColor, frame, labelBox,
  badgesBox, colors, picture,
  expectInside, expectApart, expectOnBorder, endpoints
};
