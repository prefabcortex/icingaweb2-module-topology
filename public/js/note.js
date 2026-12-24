/**
 * What a note shows, see Note.php
 *
 * @typedef {{title?: string, text?: string, paper?: string, icon?: string}} NoteContent
 */

define(function () {

    "use strict";

    // The paper and the ink of each color, on a light plan and on a dark one. Dark paper would be brown and
    // not yellow, so the paper of a dark plan is only less bright.
    /** @type {Object<string, {light: string[], dark: string[]}>} */
    const PAPERS = {
        yellow: { light: ['#fff3a3', '#3d3600'], dark: ['#d6c552', '#2b2600'] },
        orange: { light: ['#ffd9a8', '#452700'], dark: ['#d99f5f', '#301b00'] },
        pink: { light: ['#ffc9dc', '#4a0f26'], dark: ['#d98aa8', '#330a1a'] },
        purple: { light: ['#e0cffc', '#2c1657'], dark: ['#aa93dc', '#1e0f3d'] },
        blue: { light: ['#c4e0ff', '#0b2c4f'], dark: ['#7fb0e3', '#071e36'] },
        green: { light: ['#cdeeb5', '#17380a'], dark: ['#93c574', '#0f2706'] }
    };

    // A note that was not sized, the room around its text and the corner that is folded
    const SIZE = { width: 170, height: 90 };
    const PAD = 10;
    const FOLD = 14;

    const TITLE = { size: 12, bold: true };
    const TEXT = { size: 11 };

    /**
     * The lines of a note for a width: its title with its icon, then its text
     *
     * @param {NoteContent} content
     * @param {number} width
     * @param {TopologyTools} tools
     */
    function lines(content, width, tools)
    {
        const inner = Math.max(20, width - 2 * PAD);
        const glyph = content.icon ? tools.icon(content.icon) : '';
        const indent = glyph ? Math.ceil(tools.width(glyph, { ...TITLE, icon: true })) + 6 : 0;
        const title = content.title || glyph ? tools.wrap(content.title ?? '', inner - indent, TITLE) : [];
        const text = content.text ? tools.wrap(content.text, inner, TEXT) : [];
        const gap = title.length && text.length ? 4 : 0;

        return {
            glyph, indent, title, text, gap,
            height: title.length * tools.lineHeight(TITLE.size) + gap + text.length * tools.lineHeight(TEXT.size)
        };
    }

    /** @type {TopologyElementType} */
    const note = {
        // As wide as the user made it, and at least as high as its text needs
        size(element, tools) {
            const width = element.width ?? SIZE.width;
            const { height } = lines(element.content, width, tools);

            return { width, height: Math.max(element.height ?? SIZE.height, Math.ceil(height) + 2 * PAD) };
        },

        paint(ctx, { w, h }, element, tools) {
            /** @type {NoteContent} */
            const content = element.content;
            const [paper, ink] = (PAPERS[content.paper ?? ''] ?? PAPERS.yellow)[tools.dark ? 'dark' : 'light'];
            const { glyph, indent, title, text, gap } = lines(content, w, tools);

            // The paper with its bottom right corner folded up
            ctx.beginPath();
            ctx.moveTo(0, 0);
            ctx.lineTo(w, 0);
            ctx.lineTo(w, h - FOLD);
            ctx.lineTo(w - FOLD, h);
            ctx.lineTo(0, h);
            ctx.closePath();
            ctx.fillStyle = paper;
            ctx.fill();
            ctx.beginPath();
            ctx.moveTo(w, h - FOLD);
            ctx.lineTo(w - FOLD, h - FOLD);
            ctx.lineTo(w - FOLD, h);
            ctx.closePath();
            ctx.fillStyle = ink;
            ctx.globalAlpha *= 0.25;
            ctx.fill();
            ctx.globalAlpha /= 0.25;

            let y = PAD;
            if (glyph) {
                tools.text(ctx, glyph, PAD, y, { ...TITLE, icon: true, color: ink });
            }

            for (const line of title) {
                tools.text(ctx, line, PAD + indent, y, { ...TITLE, color: ink });
                y += tools.lineHeight(TITLE.size);
            }

            y += gap;
            for (const line of text) {
                tools.text(ctx, line, PAD, y, { ...TEXT, color: ink });
                y += tools.lineHeight(TEXT.size);
            }
        }
    };

    /** @param {TopologyExtension} topology */
    return function (topology) {
        topology.type('note', note);
    };
});
