define(["./text"], function (Text) {

    "use strict";

    /**
     * Draws prims into a canvas
     *
     * @param {CanvasRenderingContext2D} ctx
     * @param {Prim[]} prims
     * @param {Drawing} drawing
     */
    function paint(ctx, prims, { theme, ruler })
    {
        ctx.textRendering = Text.RENDERING;
        ctx.textBaseline = 'alphabetic';
        ctx.lineJoin = 'round';
        for (const prim of prims) {
            if ('text' in prim) {
                ctx.font = ruler.font(prim);
                ctx.fillStyle = theme.color(prim.fill);
                ctx.textAlign = prim.align ?? 'start';
                ctx.fillText(prim.text, prim.x, prim.y);
                continue;
            }

            const path = new Path2D(prim.path);
            ctx.save();
            ctx.translate(prim.x, prim.y);
            if (prim.fill) {
                ctx.globalAlpha *= prim.opacity ?? 1;
                ctx.fillStyle = theme.color(prim.fill);
                ctx.fill(path);
                ctx.globalAlpha /= prim.opacity ?? 1;
            }

            if (prim.stroke) {
                ctx.strokeStyle = theme.color(prim.stroke);
                ctx.lineWidth = prim.line ?? 1;
                ctx.stroke(path);
            }

            ctx.restore();
        }
    }

    return { paint };
});
