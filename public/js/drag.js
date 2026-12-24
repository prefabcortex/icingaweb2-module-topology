/**
 * A box in the units of the plan
 *
 * @typedef {{x1: number, y1: number, x2: number, y2: number}} Box
 */

/**
 * Another node a dragged one may snap to
 *
 * @typedef {{id: string, box: Box, connected: boolean, group: boolean}} Other
 */

/**
 * A line another one snapped to, across the box and those on it
 *
 * @typedef {{axis: 'x'|'y', at: number, from: number, to: number}} Guide
 */

define(["./constants", "./elements", "./layout"], function (constants, Elements, Layout) {

    "use strict";

    // How close a line comes on the screen before it snaps, in pixels
    const SNAP = 8;

    const { CORNER, GROUP_PADDING, MOVABLE } = constants;

    /**
     * The box of a node with its middle at a point, without what is drawn around it
     *
     * @param {cytoscape.NodeSingular} node
     * @param {cytoscape.Position} middle
     * @return {Box}
     */
    function boxAt(node, { x, y })
    {
        const w = node.outerWidth() / 2;
        const h = node.outerHeight() / 2;

        return { x1: x - w, y1: y - h, x2: x + w, y2: y + h };
    }

    /**
     * The sides and the middle of a box on an axis
     *
     * @param {Box} box
     * @param {'x'|'y'} axis
     * @return {number[]}
     */
    function lines(box, axis)
    {
        return axis === 'x' ? [box.x1, (box.x1 + box.x2) / 2, box.x2] : [box.y1, (box.y1 + box.y2) / 2, box.y2];
    }

    /**
     * The sides and the middle of another box that a box snaps to, each with the index of the same one of its own.
     * Of two about as wide (or high), only the middle counts: their sides are as close, it would jump between them.
     * Else, of a group around others only the sides count, unless it is connected.
     *
     * @param {Box} box
     * @param {Other} other
     * @param {'x'|'y'} axis
     * @param {number} within How close, in the units of the plan
     * @return {Array<[number, number]>}
     */
    function targets(box, other, axis, within)
    {
        const [start, end] = /** @type {Array<keyof Box>} */ (axis === 'x' ? ['x1', 'x2'] : ['y1', 'y2']);
        const alike = Math.abs((box[end] - box[start]) - (other.box[end] - other.box[start])) < within;

        return lines(other.box, axis)
            .map((line, i) => /** @type {[number, number]} */ ([line, i]))
            .filter(([, i]) => (alike ? i === 1 : i !== 1 || ! other.group || other.connected));
    }

    /**
     * Where a box snaps to others: on each axis, its side or middle goes to the same one of another, the closest one.
     * Those connected to it come first and snap from twice as far, so that their line gets straight.
     *
     * @param {Box} box
     * @param {Other[]} others
     * @param {number} within How close, in the units of the plan
     * @return {{x: number, y: number, guides: Guide[], ids: string[]}} How far it moves, the lines it snapped to,
     *     and the others on them
     */
    function snap(box, others, within)
    {
        /** @type {{x: ?{off: number, at: number}, y: ?{off: number, at: number}}} */
        const found = { x: null, y: null };
        for (const axis of /** @type {Array<'x'|'y'>} */ (['x', 'y'])) {
            const own = lines(box, axis);
            for (const connected of [true, false]) {
                const reach = connected ? 2 * within : within;
                for (const other of others.filter(candidate => candidate.connected === connected)) {
                    for (const [line, i] of targets(box, other, axis, within)) {
                        const off = line - own[i];
                        const closer = found[axis] === null || Math.abs(off) < Math.abs(found[axis].off);
                        if (Math.abs(off) <= reach && closer) {
                            found[axis] = { off, at: line };
                        }
                    }
                }

                if (found[axis] !== null) {
                    break;
                }
            }
        }

        const x = found.x?.off ?? 0;
        const y = found.y?.off ?? 0;
        const moved = { x1: box.x1 + x, y1: box.y1 + y, x2: box.x2 + x, y2: box.y2 + y };
        /** @type {Guide[]} */
        const guides = [];
        /** @type {Set<string>} */
        const ids = new Set();
        for (const axis of /** @type {Array<'x'|'y'>} */ (['x', 'y'])) {
            if (found[axis] === null) {
                continue;
            }

            const { at } = found[axis];
            const on = others.filter(other => targets(box, other, axis, within)
                .some(([line]) => Math.abs(line - at) < 0.5));
            const across = [moved, ...on.map(other => other.box)];
            const [start, end] = /** @type {Array<keyof Box>} */ (axis === 'x' ? ['y1', 'y2'] : ['x1', 'x2']);
            guides.push({
                axis,
                at,
                from: Math.min(...across.map(other => other[start])),
                to: Math.max(...across.map(other => other[end]))
            });
            on.forEach(other => ids.add(other.id));
        }

        return { x, y, guides, ids: [...ids] };
    }

    /**
     * The group a node goes into if dropped where it is now: the innermost one its middle is in, by the frames from
     * the start of the drag, or none. Its own group grew with it while dragged, so it only leaves it for another
     * group. Free, it goes by the frames alone, also out of its group.
     *
     * @param {Frame[]} frames
     * @param {cytoscape.NodeSingular} main
     * @param {boolean} free
     * @return {string|null|undefined} The id of the group, null for none, undefined if it stays where it is
     */
    function targetOf(frames, main, free)
    {
        if (! MOVABLE.test(main.id())) {
            return undefined;
        }

        const { x, y } = main.position();
        // Not into itself or what is in it
        const skip = new Set(main.union(main.descendants()).map(node => node.id()));
        const target = frames
            .filter(({ id, box }) => ! skip.has(id) && x >= box.x1 && x <= box.x2 && y >= box.y1 && y <= box.y2)
            .sort((a, b) => b.depth - a.depth)[0]?.id ?? null;
        const outwards = target === null || main.ancestors().map(group => group.id()).includes(target);
        if (target === (main.data('parent') ?? null) || (outwards && ! free)) {
            return undefined;
        }

        return target;
    }

    /**
     * A drag of an element, or of a group by its header. All that is marked moves along, groups with what is in
     * them. Unless free, what the mouse holds snaps to the others: the lines it snapped to are shown, and the others
     * on them are marked. The group it would go into is marked as well.
     *
     * @param {cytoscape.Core} cy
     * @param {cytoscape.NodeSingular} main What the mouse holds
     * @param {HTMLElement} container
     * @param {cytoscape.Position} mouse Where the mouse was pressed, in the units of the plan
     */
    function begin(cy, main, container, mouse)
    {
        const nodes = main.selected() ? cy.nodes(':selected') : main;
        const moving = nodes.union(nodes.descendants()).filter(':childless');
        const frames = Layout.frames(cy);
        // Not to itself, what moves along, or the groups that grow with it
        const fixed = nodes.union(moving).union(moving.ancestors());
        const neighbors = main.neighborhood('node');
        /** @type {cytoscape.NodeCollection} */
        const staying = cy.nodes(':visible').not(fixed);
        const others = staying.map(node => ({
            id: node.id(),
            box: boxAt(node, node.position()),
            connected: neighbors.has(node),
            group: node.isParent()
        }));

        const guides = document.createElement('div');
        guides.className = 'topology-guides';
        container.append(guides);

        const start = { ...main.position() };
        let last = start;
        let free = false;
        let snapped = cy.collection();
        let target = cy.collection();

        /** @param {{guides: Guide[], ids: string[]}} found */
        const show = found => {
            const zoom = cy.zoom();
            const pan = cy.pan();
            guides.replaceChildren(...found.guides.map(({ axis, at, from, to }) => {
                const guide = document.createElement('div');
                guide.className = 'topology-guide ' + axis;
                const [along, across] = /** @type {Array<'left'|'top'>} */ (
                    axis === 'x' ? ['left', 'top'] : ['top', 'left']
                );
                guide.style[along] = `${at * zoom + pan[axis]}px`;
                guide.style[across] = `${from * zoom + pan[axis === 'x' ? 'y' : 'x']}px`;
                guide.style[axis === 'x' ? 'height' : 'width'] = `${(to - from) * zoom}px`;

                return guide;
            }));

            snapped.removeClass('snapped');
            // Cytoscape takes an array of elements, its types do not know that
            const on = /** @type {cytoscape.CollectionArgument} */ (
                /** @type {unknown} */ (found.ids.map(id => cy.getElementById(id)))
            );
            snapped = cy.collection(on).addClass('snapped');
        };

        const mark = () => {
            const id = targetOf(frames, main, free);
            target.removeClass('target');
            target = id ? cy.getElementById(id).addClass('target') : cy.collection();
        };

        return {
            nodes,

            /**
             * The mouse moved. What it holds goes as far, Cytoscape's own steps leave out the first one.
             *
             * @param {cytoscape.Position} to Where the mouse is now, in the units of the plan
             * @param {boolean} shift Whether Shift is held: free, without snapping
             */
            move(to, shift)
            {
                free = shift;
                const raw = { x: start.x + to.x - mouse.x, y: start.y + to.y - mouse.y };
                const found = free
                    ? { x: 0, y: 0, guides: [], ids: [] }
                    : snap(boxAt(main, raw), others, SNAP / cy.zoom());
                const at = { x: raw.x + found.x, y: raw.y + found.y };
                // Cytoscape moved what it holds already, the rest is where it was put last
                const grabbed = moving.filter(':grabbed');
                const now = main.grabbed() ? main.position() : last;
                cy.batch(() => {
                    grabbed.shift({ x: at.x - now.x, y: at.y - now.y });
                    moving.not(grabbed).shift({ x: at.x - last.x, y: at.y - last.y });
                });
                last = at;
                show(found);
                mark();
            },

            /**
             * Where it was dropped
             *
             * @param {boolean} shift
             * @return {string|null|undefined} The group it goes into, see targetOf()
             */
            end(shift)
            {
                free = shift;
                guides.remove();
                snapped.removeClass('snapped');
                target.removeClass('target');

                return targetOf(frames, main, free);
            }
        };
    }

    /**
     * Sizing a group by dragging its corner, see Elements.corner(). The group goes around what is in it, so it gets
     * no smaller than that: then it needs no corner.
     *
     * @param {cytoscape.Core} cy
     * @param {cytoscape.NodeSingular} group
     * @param {cytoscape.Position} mouse Where the mouse was pressed, in the units of the plan
     */
    function size(cy, group, mouse)
    {
        const id = group.id() + CORNER;
        const content = group.children().not(cy.getElementById(id))
            .boundingBox({ includeLabels: false, includeOverlays: false });
        const frame = boxAt(group, group.position());
        const start = cy.getElementById(id).nonempty()
            ? { ...cy.getElementById(id).position() }
            : { x: frame.x2 - GROUP_PADDING, y: frame.y2 - GROUP_PADDING };
        let moved = false;

        return {
            /**
             * @param {cytoscape.Position} to Where the mouse is now
             */
            move(to)
            {
                // Never above or left of what is in it, the group would grow there
                const position = {
                    x: Math.max(content.x1, start.x + to.x - mouse.x),
                    y: Math.max(content.y1, start.y + to.y - mouse.y)
                };
                if (cy.getElementById(id).empty()) {
                    cy.add({ ...Elements.corner(group.id()), position });
                } else {
                    cy.getElementById(id).position(position);
                }

                moved = true;
            },

            /**
             * @param {cytoscape.Position} to Where the mouse let go: Cytoscape reports no drag close to where it was
             *     pressed
             * @return {boolean} Whether the group was sized
             */
            end(to)
            {
                if (moved) {
                    this.move(to);
                }

                const corner = cy.getElementById(id);
                if (corner.nonempty() && corner.position('x') <= content.x2 && corner.position('y') <= content.y2) {
                    corner.remove();
                }

                return moved;
            }
        };
    }

    return { begin, size };
});
