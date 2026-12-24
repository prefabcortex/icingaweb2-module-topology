/**
 * A place in the plan, x and y from the middle of its element
 *
 * @typedef {{x: number, y: number, w: number, h: number}} Place
 */

/**
 * What is drawn for an element, connection or group besides its frame, and where its parts are: "label", "above",
 * "badges" and "tags" of an element, "header", "title", "tags", "button" and "corner" of a group, "corner" of an element
 * that can be sized
 *
 * @typedef {{prims: Prim[], boxes: Object<string, Place>}} Art
 */

/**
 * What the drawing of a plan needs. arts: by id, what does not change with the size of its element.
 *
 * @typedef {{theme: Theme, ruler: Ruler, arts: Map<string, Art>, edit: boolean,
 *     contents: Object<string, Record<string, unknown>>}} Drawing
 */

define([
    "./constants", "./shapes", "./text", "./rows", "./label", "./looks", "./typed", "./tools"
], function (constants, SHAPES, Text, Rows, Label, Looks, Typed, Tools) {

    "use strict";

    const { GROUP_PADDING } = constants;
    const { TITLE } = Label;

    // Room around the title of a header, and the frame of the header
    const PAD = { x: 0.7 * TITLE, y: 0.3 * TITLE };
    const LINE = 1;

    // The height of the header of a group
    const HEADER = TITLE * Text.LINE + 2 * PAD.y + LINE;

    // Room between the title of a header and its button
    const GAP = TITLE;

    // How far the badges go below an element
    const BADGES_BELOW = 26;

    // How far the badges of the extensions are from the right edge of an element
    const TAGS_INSET = 8;

    // The size of the corner a group is sized by
    const CORNER = 14;

    // The color of a state, paler if handled, see GraphItem::state()
    /** @param {ItemData} data */
    const tone = ({ state, handled }) => (state ? state + (handled ? '-handled' : '') : 'line');

    /** @param {boolean} tile A tile is maximized, a group minimized, like a window */
    const button = tile => (tile ? 'window-maximize' : 'window-minimize');

    /**
     * The least width of the header of a group or tile
     *
     * @param {Drawing} drawing
     * @param {ItemData} data
     * @param {boolean} tile
     */
    function headerWidth({ theme, ruler }, data, tile)
    {
        const tags = data.badges?.length ? Label.tags(ruler, data.badges).w + GAP / 2 : 0;

        return Math.round(Label.title(theme, ruler, data.label ?? { title: '' }, TITLE, 'text-light').w + tags + GAP
            + ruler.width(theme.glyph(button(tile)), { size: TITLE, icon: true }) + 2 * (PAD.x + LINE));
    }

    /**
     * What is drawn for an item of the plan. Its data gets the size of its frame and the room around it.
     *
     * @param {Drawing} drawing
     * @param {Item} item
     * @return {Art}
     */
    function create(drawing, { data, classes = '' })
    {
        const { theme, ruler, edit } = drawing;
        /** @type {Art} */
        const art = { prims: [], boxes: {} };
        /** @type {(name: string, block: Block, x: number, y: number) => void} */
        const add = (name, block, x, y) => {
            art.prims.push(...Rows.move(block.prims, x, y));
            art.boxes[name] = { x, y, w: block.w, h: block.h };
        };
        const label = data.label ?? { title: '' };
        if (classes === 'group') {
            data.minWidth = headerWidth(drawing, data, false) - 2 * GROUP_PADDING;

            return art;
        }

        if (classes === 'connection') {
            const inner = Label.content(theme, ruler, label, Rows.SIZE);
            // The label has its own frame, with room around the text
            const width = Math.round(inner.w + Rows.SIZE + 2 * LINE);
            const height = Math.round(inner.h + 0.4 * Rows.SIZE + 2 * LINE);
            Object.assign(data, { width, height });
            art.prims.push({
                path: Label.round(width - LINE, height - LINE, 0.25 * Rows.SIZE),
                x: (LINE - width) / 2, y: (LINE - height) / 2,
                fill: 'body', stroke: data.state ? tone(data) : 'label-line', line: LINE, frame: true
            });
            add('label', inner, -inner.w / 2, -inner.h / 2);

            return art;
        }

        if (classes === 'tile') {
            // The badges of a tile are its label
            const inner = Label.badges(ruler, data.services ?? {});
            data.width = Math.max(170, Math.round(inner.w) + 20, headerWidth(drawing, data, true));
            data.height = Math.max(60, Math.round(inner.h) + 20);
            add('badges', inner, -inner.w / 2, -inner.h / 2);

            return art;
        }

        if (classes === 'typed') {
            return Typed.create(drawing, data);
        }

        const inner = Label.content(theme, ruler, label);
        const [w, h] = [Math.round(inner.w), Math.round(inner.h)];
        const shape = SHAPES[classes];
        const { width, height, shift = { x: 0, y: 0 } } = shape
            ? shape.size(w, h)
            : { width: Math.max(170, w + 20), height: Math.max(60, h + 20) };
        if (shape?.outline) {
            art.prims.push({
                path: shape.outline(width, height), x: -width / 2, y: -height / 2,
                fill: data.lookBackground ?? 'element', stroke: data.lookStroke ?? tone(data),
                line: data.lookLineWidth ?? 2, frame: true,
                dash: Looks.DASHES[data.lookLine ?? '']
            });
            const { paint } = shape;
            if (paint) {
                const tools = Tools.of(drawing);
                art.prims.push({ x: -width / 2, y: -height / 2, draw: ctx => {
                    paint(ctx, width, height, tools, theme.color(data.lookStroke ?? tone(data)));
                } });
            }
        }

        add('label', inner, shift.x - inner.w / 2, shift.y - inner.h / 2);
        // The frame is 2 wide, half of it is outside
        const [right, bottom] = [width / 2 + 1, height / 2 + 1];
        let wide = 0;
        if (data.above) {
            const above = Label.above(ruler, data.above, width + 2);
            const top = -bottom - above.h;
            add('above', above, -above.w / 2, top);
            data.aboveHeight = Math.round(above.h);
            wide = above.w;
            if (edit) {
                art.prims.push({
                    path: `M0 0H${above.w}V${above.h}H0Z`, x: -above.w / 2, y: top,
                    stroke: 'line', line: 1, dash: [3, 3], edit: true
                });
            }
        }

        if (data.services) {
            const badges = Label.badges(ruler, data.services);
            add('badges', badges, -badges.w / 2, height / 2 + BADGES_BELOW - badges.h);
            wide = Math.max(wide, badges.w);
        }

        // Those of the extensions are on its top edge, at the right
        let over = 0;
        if (data.badges?.length) {
            const tags = Label.tags(ruler, data.badges);
            over = Math.ceil(tags.h / 2);
            add('tags', tags, Math.max(-tags.w / 2, width / 2 - TAGS_INSET - tags.w), -height / 2 - tags.h / 2);
            wide = Math.max(wide, tags.w);
        }

        // What is drawn around the frame is part of the element: of its group, and of what Cytoscape draws of it
        const beside = Math.ceil(Math.max(0, wide / 2 - right));
        Object.assign(data, { width, height, expand: [
            Math.max(data.aboveHeight ?? 0, over), beside, data.services ? BADGES_BELOW : 0, beside
        ] });

        return art;
    }

    /**
     * The header of a group or tile, as wide as it is now. In the edit mode, a group with something in it has the
     * corner it is sized by.
     *
     * @param {Drawing} drawing
     * @param {cytoscape.NodeSingular} node
     * @return {Art}
     */
    function frame({ theme, ruler, edit }, node)
    {
        const [w, h] = [node.outerWidth(), node.outerHeight()];
        const tile = node.hasClass('tile');
        const [left, top] = [-w / 2, -h / 2 - HEADER];
        const title = Label.title(theme, ruler, node.data('label') ?? { title: '' }, TITLE, 'text-light');
        const glyph = theme.glyph(button(tile));
        const wide = ruler.width(glyph, { size: TITLE, icon: true });
        const inner = { x: left + LINE + PAD.x, y: top + LINE + PAD.y };
        // Round at the top, open at the bottom
        const r = 0.3 * TITLE;
        const outline = `M0 ${HEADER}V${r}A${r} ${r} 0 0 1 ${r} 0H${w - LINE - r}`
            + `A${r} ${r} 0 0 1 ${w - LINE} ${r}V${HEADER}`;
        const at = { x: left + LINE / 2, y: top + LINE / 2 };
        /** @type {Art} */
        const art = {
            prims: [
                { path: outline + 'Z', ...at, fill: 'header' },
                { path: outline, ...at, stroke: 'line', line: LINE, frame: true },
                ...Rows.move(title.prims, inner.x, inner.y),
                {
                    text: glyph, size: TITLE, fill: 'text-light', icon: true,
                    x: -inner.x - wide,
                    // Font Awesome draws the line of minimize at the bottom, like Windows
                    y: inner.y + ruler.baseline(TITLE) - (tile ? 0 : 0.3 * TITLE)
                }
            ],
            boxes: {
                header: { x: left, y: top, w, h: HEADER },
                title: { ...inner, w: title.w, h: title.h },
                button: { x: -inner.x - wide - 4, y: top, w: wide + 8, h: HEADER }
            }
        };

        // The badges of the extensions follow the title
        /** @type {{text: string, color: string}[]|undefined} */
        const badges = node.data('badges');
        if (badges?.length) {
            const tags = Label.tags(ruler, badges);
            const place = { x: inner.x + title.w + GAP / 2, y: top + (HEADER - tags.h) / 2 };
            art.prims.push(...Rows.move(tags.prims, place.x, place.y));
            art.boxes.tags = { ...place, w: tags.w, h: tags.h };
        }

        if (edit && ! tile && node.isParent()) {
            const corner = { x: w / 2 - CORNER, y: h / 2 - CORNER, w: CORNER, h: CORNER };
            art.boxes.corner = corner;
            art.prims.push({
                path: `M${CORNER - 1} 0V${CORNER - 5}A4 4 0 0 1 ${CORNER - 5} ${CORNER - 1}H0`,
                x: corner.x, y: corner.y, stroke: 'line', line: 2, edit: true
            });
        }

        return art;
    }

    /**
     * All that is drawn for a node besides its frame
     *
     * @param {cytoscape.NodeSingular} node
     * @return {Art[]}
     */
    function of(node)
    {
        /** @type {Drawing|undefined} */
        const drawing = node.cy().scratch('drawing');
        const made = drawing?.arts.get(node.id());
        if (! drawing || ! made) {
            return [];
        }

        if (! node.is('.group, .tile')) {
            return [made];
        }

        const size = `${node.outerWidth()} ${node.outerHeight()} ${node.isParent()}`;
        /** @type {{size: string, art: Art}|undefined} */
        let framed = node.scratch('frame');
        if (framed?.size !== size) {
            framed = { size, art: frame(drawing, node) };
            node.scratch('frame', framed);
        }

        return [made, framed.art];
    }

    return { HEADER, create, of };
});
