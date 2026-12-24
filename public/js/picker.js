define(["./shapes", "./tools"], function (SHAPES, Tools) {

    "use strict";

    const $ = jQuery;

    // The field of the properties that chooses the shape, see ElementPropertiesForm
    const FIELD = '.topology-properties select[name="shape"]';

    // The size of a shape in the picker, with room for its border
    const SIZE = { w: 44, h: 28 };
    const ROOM = 2;

    /**
     * The outline of a shape for the picker: its own, else that of the shape its lines end at
     *
     * @param {string} name
     * @return {string} A path of SVG from 0 0
     */
    function outline(name)
    {
        const { w, h } = SIZE;
        const shape = SHAPES[name];
        if (shape?.outline) {
            return shape.outline(w, h);
        }

        const lines = name === 'junction' ? 'junction' : shape?.lines ?? '';
        if (lines.includes('ellipse')) {
            return `M0 ${h / 2}A${w / 2} ${h / 2} 0 1 1 ${w} ${h / 2}A${w / 2} ${h / 2} 0 1 1 0 ${h / 2}Z`;
        }

        if (lines.includes('hexagon')) {
            return `M0 ${h / 2}L${w / 4} 0H${0.75 * w}L${w} ${h / 2}L${0.75 * w} ${h}H${w / 4}Z`;
        }

        if (lines.includes('diamond')) {
            return `M0 ${h / 2}L${w / 2} 0L${w} ${h / 2}L${w / 2} ${h}Z`;
        }

        if (lines === 'junction') {
            return `M${w / 2 - 7} ${h / 2}L${w / 2} ${h / 2 - 7}L${w / 2 + 7} ${h / 2}L${w / 2} ${h / 2 + 7}Z`;
        }

        return `M3 0H${w - 3}A3 3 0 0 1 ${w} 3V${h - 3}A3 3 0 0 1 ${w - 3} ${h}H3A3 3 0 0 1 0 ${h - 3}V3A3 3 0 0 1 3 0Z`;
    }

    /**
     * A small picture of a shape
     *
     * @param {string} name
     * @param {?Drawing} drawing Of the plan, for what a shape paints inside
     * @param {string} color
     */
    function picture(name, drawing, color)
    {
        const scale = window.devicePixelRatio || 1;
        const canvas = document.createElement('canvas');
        canvas.width = (SIZE.w + 2 * ROOM) * scale;
        canvas.height = (SIZE.h + 2 * ROOM) * scale;
        canvas.style.width = SIZE.w + 2 * ROOM + 'px';
        canvas.style.height = SIZE.h + 2 * ROOM + 'px';
        const ctx = /** @type {CanvasRenderingContext2D} */ (canvas.getContext('2d'));
        ctx.scale(scale, scale);
        ctx.translate(ROOM, ROOM);
        ctx.strokeStyle = color;
        ctx.lineWidth = 1.5;
        ctx.lineJoin = 'round';
        if (name === 'virtual') {
            ctx.setLineDash([4, 3]);
        }

        ctx.stroke(new Path2D(outline(name)));
        const paint = SHAPES[name]?.paint;
        if (paint && drawing) {
            paint(ctx, SIZE.w, SIZE.h, Tools.of(drawing), color);
        }

        return canvas;
    }

    /**
     * Shows the shapes to choose from as pictures below the field. A click on one chooses it like the field does.
     *
     * @param {HTMLSelectElement} select
     * @param {?Drawing} drawing
     */
    function add(select, drawing)
    {
        if (select.nextElementSibling?.classList.contains('topology-shapes')) {
            return;
        }

        const picker = document.createElement('div');
        picker.className = 'topology-shapes';
        const { color } = getComputedStyle(select);
        for (const option of select.options) {
            const button = document.createElement('button');
            button.type = 'button';
            button.title = option.textContent ?? '';
            button.className = option.value === select.value ? 'active' : '';
            button.append(picture(option.value, drawing, color));
            button.addEventListener('click', () => {
                if (select.value !== option.value) {
                    picker.querySelector('.active')?.classList.remove('active');
                    button.classList.add('active');
                    select.value = option.value;
                    // Saves the properties, like a choice in the field
                    $(select).trigger('change');
                }
            });
            picker.append(button);
        }

        select.after(picker);
    }

    return { FIELD, add, outline };
});
