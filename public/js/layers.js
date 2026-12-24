define(["./extension", "./tools"], function (Extension, Tools) {

    "use strict";

    // What the scripts of extensions draw behind a plan, see TopologyLayer in extension.d.ts

    /** @type {{module: string, layer: TopologyLayer}[]} */
    const layers = Extension.layers;

    /** @param {string} module */
    const named = module => `The layer of ${module}`;

    /**
     * The box around all items of a plan, null if there are none
     *
     * @param {cytoscape.Core} cy
     * @return {?TopologyBox}
     */
    function items(cy)
    {
        if (cy.elements().empty()) {
            return null;
        }

        const { x1, y1, w, h } = cy.elements().boundingBox();

        return { x: x1, y: y1, w, h };
    }

    /**
     * The area of a plan that has to be visible to see all of it: its items and what the layers ask for
     *
     * @param {cytoscape.Core} cy
     * @return {?TopologyBox} Null if there is nothing
     */
    function area(cy)
    {
        const contents = cy.scratch('drawing')?.contents ?? {};
        const asked = layers.map(({ module, layer }) => Extension.attempt(
            named(module),
            () => layer.area?.(contents[module] ?? {})
        ));
        const boxes = [items(cy), ...asked].filter(box => box && box.w > 0 && box.h > 0
            && [box.x, box.y, box.w, box.h].every(Number.isFinite));
        if (boxes.length === 0) {
            return null;
        }

        const [x, y] = [Math.min(...boxes.map(box => box.x)), Math.min(...boxes.map(box => box.y))];

        return {
            x,
            y,
            w: Math.max(...boxes.map(box => box.x + box.w)) - x,
            h: Math.max(...boxes.map(box => box.y + box.h)) - y
        };
    }

    /**
     * Paints all layers
     *
     * @param {CanvasRenderingContext2D} ctx In the coordinates of the plan
     * @param {cytoscape.Core} cy
     * @param {TopologyBox} visible
     * @param {() => void} redraw
     */
    function paint(ctx, cy, visible, redraw)
    {
        /** @type {Drawing} */
        const drawing = cy.scratch('drawing');
        const tools = Tools.of(drawing);
        for (const { module, layer } of layers) {
            ctx.save();
            Extension.attempt(named(module), () => layer.paint(ctx, {
                content: drawing.contents[module] ?? {}, items: items(cy), visible, redraw
            }, tools));
            ctx.restore();
        }
    }

    /**
     * Draws the layers into a canvas of their own below those of Cytoscape, each time it has drawn the plan
     *
     * @param {cytoscape.Core} cy
     */
    function extend(cy)
    {
        if (layers.length === 0) {
            return;
        }

        const canvas = document.createElement('canvas');
        canvas.className = 'topology-layers';
        /** @type {HTMLElement} */ (cy.container()).prepend(canvas);
        const ctx = /** @type {CanvasRenderingContext2D} */ (canvas.getContext('2d'));
        const redraw = () => {
            if (! cy.destroyed()) {
                cy.forceRender();
            }
        };
        cy.on('render', () => {
            const [zoom, { x, y }, ratio] = [cy.zoom(), cy.pan(), window.devicePixelRatio];
            // This also clears it
            canvas.width = Math.round(cy.width() * ratio);
            canvas.height = Math.round(cy.height() * ratio);
            ctx.setTransform(ratio * zoom, 0, 0, ratio * zoom, ratio * x, ratio * y);
            paint(ctx, cy, { x: -x / zoom, y: -y / zoom, w: cy.width() / zoom, h: cy.height() / zoom }, redraw);
        });
    }

    return { area, paint, extend };
});
