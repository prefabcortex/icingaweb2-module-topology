define(["./constants", "./extension", "./tools", "./label"], function (constants, Extension, Tools, Label) {

    "use strict";

    const { SIZE } = constants;

    // The size of an element of a type, whatever its script says
    const LEAST = { width: 30, height: 20 };
    const MOST = 4000;

    // The size of the corner one is sized by
    const CORNER = 14;

    /**
     * Before the plan is drawn: an element of a type gets the size the user gave it. One whose type no script has
     * registered becomes a box with its label, so it can be seen and deleted.
     *
     * @param {Item[]} items
     * @param {Positions} known The places of the plan, the size of an element is in them as x and y
     */
    function prepare(items, known)
    {
        for (const item of items.filter(({ data }) => data.type)) {
            const { data } = item;
            if (item.classes !== 'typed' || ! Extension.type(data.type)) {
                item.classes = undefined;
                data.label = { ...data.label, title: data.label?.title || String(data.type) };
                delete data.bare;
                delete data.sized;
                continue;
            }

            const size = known[data.id + SIZE];
            if (data.sized && size?.x > 0 && size?.y > 0) {
                data.size = { w: size.x, h: size.y };
            }
        }
    }

    /**
     * @param {number} value
     * @param {number} least
     */
    const within = (value, least) => (Number.isFinite(value) ? Math.max(least, Math.min(MOST, Math.round(value))) : 0);

    /**
     * What is drawn for an element of a type: its script says how big it is and paints it. If the script fails,
     * the element is a box with its label.
     *
     * @param {Drawing} drawing
     * @param {ItemData} data Gets the size
     * @return {Art}
     */
    function create(drawing, data)
    {
        const type = /** @type {TopologyElementType} */ (Extension.type(data.type));
        const tools = Tools.of(drawing);
        const name = `The type ${data.type}`;
        /** @type {TopologyElement} */
        const element = {
            id: data.id,
            label: data.label?.title ?? '',
            content: data.content ?? {},
            state: data.state,
            width: data.size?.w,
            height: data.size?.h
        };
        const sized = Extension.attempt(name, () => type.size(element, tools));
        const width = within(Number(sized?.width), LEAST.width) || 170;
        const height = within(Number(sized?.height), LEAST.height) || 60;
        let failed = ! sized;
        const fallback = Label.title(drawing.theme, drawing.ruler, {
            title: element.label || String(data.type), icon: 'circle-exclamation'
        }, Label.TITLE, 'text');

        /** @type {Art} */
        const art = { prims: [{
            x: -width / 2, y: -height / 2, draw: ctx => {
                if (! failed) {
                    ctx.save();
                    failed = Extension.attempt(name, () => {
                        type.paint(ctx, { x: 0, y: 0, w: width, h: height }, element, tools);

                        return true;
                    }) !== true;
                    ctx.restore();
                }

                // Over what a script that failed has left
                if (failed) {
                    ctx.fillStyle = tools.color('element');
                    ctx.strokeStyle = tools.color('line');
                    ctx.lineWidth = 2;
                    ctx.fillRect(1, 1, width - 2, height - 2);
                    ctx.strokeRect(1, 1, width - 2, height - 2);
                }
            }
        }], boxes: {} };
        art.prims.push(...fallback.prims.map((/** @type {Prim} */ prim) => ({
            ...prim, x: prim.x - fallback.w / 2, y: prim.y - fallback.h / 2, when: () => failed
        })));
        if (data.bare) {
            art.prims.push({
                path: Label.round(width + 4, height + 4, 3), x: -width / 2 - 2, y: -height / 2 - 2,
                stroke: 'select', line: 2, marked: true
            });
        }

        if (data.sized) {
            art.boxes.corner = { x: width / 2 - CORNER, y: height / 2 - CORNER, w: CORNER, h: CORNER };
            art.prims.push({
                path: `M${CORNER - 3} 2V${CORNER - 3}H2Z`, x: art.boxes.corner.x, y: art.boxes.corner.y,
                fill: 'text-light', opacity: 0.6, edit: true
            });
        }

        // Where a click does something on the server, all of it if the script does not say, see act.js
        const box = { x: 0, y: 0, w: width, h: height };
        const places = type.buttons && ! failed
            ? Extension.attempt(name, () => type.buttons?.(element, box, tools)) ?? {}
            : null;
        for (const { name: act } of data.acts ?? []) {
            const place = places ? places[act] : box;
            if (place) {
                art.boxes['act:' + act] = { ...place, x: place.x - width / 2, y: place.y - height / 2 };
            }
        }

        Object.assign(data, { width, height });

        return art;
    }

    return { prepare, create };
});
