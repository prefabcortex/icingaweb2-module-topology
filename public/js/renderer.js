define(["./art", "./paint"], function (Art, Paint) {

    "use strict";

    /**
     * Makes Cytoscape draw the labels: after it has drawn the frame of a node, the label and all around it is
     * drawn into the same canvas. So the labels zoom, fade and are in a picture of the plan like the rest.
     *
     * Cytoscape has no way to add this from outside. This wraps drawNode() of its canvas renderer, a method that is
     * not part of its documented API. If an update of Cytoscape removes or changes it, this returns false, or the
     * test "Cytoscape still draws nodes the way the module extends" in test/js fails.
     *
     * @param {cytoscape.Core} cy
     * @param {Drawing} drawing
     * @return {boolean} Whether the labels are drawn
     */
    function extend(cy, drawing)
    {
        const renderer = /** @type {any} */ (cy).renderer?.();
        const drawNode = renderer?.drawNode;
        if (typeof drawNode !== 'function') {
            return false;
        }

        cy.scratch('drawing', drawing);
        /**
         * @param {CanvasRenderingContext2D} ctx
         * @param {cytoscape.NodeSingular} node
         * @param {{x1: number, y1: number}} [shift] If set, the canvas starts at this point of the plan
         * @param {boolean} [label]
         * @param {boolean} [overlay]
         * @param {boolean} [opacity] If false, the caller fades what was drawn
         */
        renderer.drawNode = function (ctx, node, shift, label, overlay, opacity = true) {
            drawNode.call(this, ctx, node, shift, label, overlay, opacity);
            const arts = Art.of(node);
            if (arts.length === 0 || (opacity && ! node.visible())) {
                return;
            }

            const { x, y } = node.position();
            ctx.save();
            ctx.translate(x - (shift?.x1 ?? 0), y - (shift?.y1 ?? 0));
            if (opacity) {
                ctx.globalAlpha *= node.effectiveOpacity();
            }

            for (const art of arts) {
                Paint.paint(ctx, art.prims, drawing, node.selected());
            }

            ctx.restore();
        };

        return true;
    }

    /**
     * Cytoscape draws nodes of the same style and size only once and copies the picture. Their labels differ, so
     * each node needs a style of its own: this is a value for 'shape-polygon-points', which only a polygon uses.
     *
     * @param {number} index Of the node in the plan
     */
    function unique(index)
    {
        return `${(index % 1000) / 1000} ${Math.floor(index / 1000) / 1000}`;
    }

    return { extend, unique };
});
