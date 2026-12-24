define(["./style", "./renderer", "./layers"], function (Style, Renderer, Layers) {

    "use strict";

    // How many pixels a picture has for each unit of the plan, if the plan is not too big
    const SCALE = 2;

    // The most pixels a browser takes for one side of a canvas and for all of it, with some room
    const LIMIT = { side: 16000, area: 2e8 };

    // Room around the plan in the picture, in units of the plan
    const MARGIN = 20;

    // What the mouse did to an element is not part of the picture
    const TRANSIENT = /\b(faded|snapped|target)\b/g;

    // Not good in the name of a file
    const UNSAFE = /[\\/:*?"<>|\s]+/g;

    /**
     * How many pixels a picture has for each unit of a plan of this size
     *
     * @param {number} w
     * @param {number} h
     */
    function scale(w, h)
    {
        return Math.min(SCALE, LIMIT.side / w, LIMIT.side / h, Math.sqrt(LIMIT.area / (w * h)));
    }

    /**
     * The whole plan as a PNG, as it is without the edit mode: nothing marked, no corners. Zoom and place of the
     * view do not matter. A copy of the plan that is not shown is drawn for it, the picture is Cytoscape's own, put
     * over what the layers of the extensions paint.
     *
     * @param {cytoscape.Core} cy
     * @return {Promise<Blob>}
     */
    function picture(cy)
    {
        const container = /** @type {HTMLElement} */ (cy.container());
        /** @type {Drawing} */
        const drawing = { ...cy.scratch('drawing'), edit: false };
        const { lines, direction } = container.dataset;
        const holder = document.createElement('div');
        holder.className = 'topology-picture';
        container.append(holder);
        const copy = cytoscape({
            container: holder,
            elements: /** @type {cytoscape.ElementDefinition[]} */ (cy.elements().jsons()).map(json => ({
                ...json,
                selected: false,
                classes: String(json.classes ?? '').replace(TRANSIENT, '')
            })),
            style: Style.stylesheet(drawing.theme.color, lines, direction),
            layout: { name: 'preset', fit: false }
        });
        Renderer.extend(copy, drawing);
        const { x, y, w, h } = Layers.area(copy) ?? { x: 0, y: 0, w: 0, h: 0 };
        const all = { x: x - MARGIN, y: y - MARGIN, w: w + 2 * MARGIN, h: h + 2 * MARGIN };
        const pixels = scale(all.w, all.h);
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(all.w * pixels);
        canvas.height = Math.round(all.h * pixels);
        const context = /** @type {CanvasRenderingContext2D} */ (canvas.getContext('2d'));
        context.fillStyle = drawing.theme.color('body');
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.setTransform(pixels, 0, 0, pixels, -all.x * pixels, -all.y * pixels);
        Layers.paint(context, copy, all, () => {});
        context.resetTransform();
        const { x1, y1 } = copy.elements().boundingBox();
        const done = copy.png({ output: 'blob-promise', full: true, scale: pixels });
        copy.destroy();
        holder.remove();

        return done.then(createImageBitmap).then(image => new Promise((resolve, reject) => {
            context.drawImage(image, Math.round((x1 - all.x) * pixels), Math.round((y1 - all.y) * pixels));
            canvas.toBlob(blob => (blob ? resolve(blob) : reject(new Error('No picture'))), 'image/png');
        }));
    }

    /**
     * Saves the picture of the plan as a file with the name of the plan
     *
     * @param {cytoscape.Core} cy
     */
    function download(cy)
    {
        const name = /** @type {HTMLElement} */ (cy.container()).dataset.name ?? '';

        return picture(cy).then(blob => {
            const link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = (name.replace(UNSAFE, '-') || 'plan') + '.png';
            link.click();
            setTimeout(() => URL.revokeObjectURL(link.href), 1000);
        });
    }

    return { scale, picture, download };
});
