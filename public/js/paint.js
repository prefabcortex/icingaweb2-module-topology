define(["./text"], function (Text) {

    "use strict";

    /**
     * Draws prims into a canvas
     *
     * @param {CanvasRenderingContext2D} ctx
     * @param {Prim[]} prims
     * @param {Drawing} drawing
     * @param {boolean} marked Whether their element is marked
     */
    function paint(ctx, prims, { theme, ruler, edit }, marked)
    {
        ctx.textRendering = Text.RENDERING;
        ctx.textBaseline = 'alphabetic';
        ctx.lineJoin = 'round';
        for (const prim of prims) {
            if ('draw' in prim) {
                ctx.save();
                ctx.translate(prim.x, prim.y);
                prim.draw(ctx);
                ctx.restore();
                continue;
            }

            if ('text' in prim) {
                if (prim.when && ! prim.when()) {
                    continue;
                }

                ctx.font = ruler.font(prim);
                ctx.fillStyle = theme.color(prim.fill);
                ctx.textAlign = prim.align ?? 'start';
                ctx.fillText(prim.text, prim.x, prim.y);
                continue;
            }

            if ((prim.edit && ! edit) || (prim.marked && ! marked)) {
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
                const select = marked && prim.frame;
                ctx.strokeStyle = theme.color(select ? 'select' : prim.stroke);
                ctx.lineWidth = (prim.line ?? 1) + (select ? 1 : 0);
                ctx.setLineDash(prim.dash ?? []);
                ctx.stroke(path);
            }

            ctx.restore();
        }
    }

    return { paint };
});
