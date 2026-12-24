define(["./text", "./label", "./looks"], function (Text, Label, Looks) {

    "use strict";

    // What a script of an extension draws with, see TopologyTools in extension.d.ts

    // The size of text if none is given, that of the values in a label
    const SIZE = 11;

    // The number in a badge, and how high the badge is
    /** @type {TopologyTextStyle & {size: number}} */
    const IN_BADGE = { size: 10, bold: true, color: 'body', align: 'center' };
    const BADGE = 16;

    // How many lines wrap() gives at most, a text of any length must not stop the plan
    const MAX_LINES = 200;

    /**
     * The letters of a text as a person counts them: an emoji is one
     *
     * @param {string} text
     * @return {string[]}
     */
    function letters(text)
    {
        return typeof Intl.Segmenter === 'function'
            ? Array.from(new Intl.Segmenter().segment(text), part => part.segment)
            : Array.from(text);
    }

    /**
     * @param {Drawing} drawing
     * @return {TopologyTools}
     */
    function of({ theme, ruler })
    {
        // The empty part of a bar or a dial: the text of the theme, so pale that it reads as empty on each background
        const track = `rgba(${theme.rgb('text-light').join(', ')}, 0.22)`;
        // What the theme does not know is a color of CSS itself
        /** @param {string} name */
        const color = name => (name === 'track' ? track : theme.color(Looks.COLORS[name] ?? name) || name);
        /** @param {TopologyTextStyle} style */
        const sized = style => ({ size: SIZE, ...style });
        /** @type {(text: string, style?: TopologyTextStyle) => number} */
        const width = (text, style = {}) => ruler.width(text, sized(style));
        // Draws one line of text, y is the top of the line
        /** @type {TopologyTools['text']} */
        const write = (ctx, text, x, y, style = {}) => {
            const { size } = sized(style);
            ctx.font = ruler.font(sized(style));
            ctx.fillStyle = color(style.color ?? 'text');
            ctx.textAlign = style.align ?? 'start';
            ctx.textBaseline = 'alphabetic';
            ctx.fillText(text, x, y + ruler.baseline(size));
        };
        const [red, green, blue] = theme.rgb('body');

        return {
            // Whether the plan is light on dark
            dark: 0.299 * red + 0.587 * green + 0.114 * blue < 128,
            color,
            font: (style = {}) => ruler.font(sized(style)),
            width,
            lineHeight: (size = SIZE) => size * Text.LINE,
            // The lines of a text that is no wider than the width: broken at its line breaks, then between words,
            // and a word that is too long between its letters
            wrap: (text, limit, style = {}) => {
                /** @type {string[]} */
                const lines = [];
                for (const paragraph of String(text).split('\n')) {
                    let line = '';
                    for (const word of paragraph.split(/[ \t]+/)) {
                        const longer = line === '' ? word : line + ' ' + word;
                        if (width(longer, style) <= limit) {
                            line = longer;
                            continue;
                        }

                        if (line !== '') {
                            lines.push(line);
                        }

                        line = '';
                        for (const letter of letters(word)) {
                            if (line !== '' && width(line + letter, style) > limit) {
                                lines.push(line);
                                line = '';
                            }

                            line += letter;
                        }

                        if (lines.length > MAX_LINES) {
                            return lines.slice(0, MAX_LINES);
                        }
                    }

                    lines.push(line);
                }

                return lines.slice(0, MAX_LINES);
            },
            fit: (text, limit, style = {}) => {
                if (width(text, style) <= limit) {
                    return text;
                }

                const cut = letters(text);
                while (cut.length > 1 && width(cut.join('') + '…', style) > limit) {
                    cut.pop();
                }

                return cut.join('') + '…';
            },
            text: write,
            // The letter of an icon of Font Awesome, to draw as text with icon set. Empty if there is none.
            icon: name => theme.glyph(name),
            round: (w, h, r) => new Path2D(Label.round(w, h, Math.max(0, Math.min(r, w / 2, h / 2)))),
            // A part of a circle as a line with round ends, the angles in radians from 3 o'clock, clockwise
            arc: (ctx, x, y, radius, from, to, style = {}) => {
                ctx.beginPath();
                ctx.arc(x, y, Math.max(0, radius), from, to);
                ctx.lineWidth = style.width ?? 6;
                ctx.lineCap = style.cap ?? 'round';
                ctx.strokeStyle = color(style.color ?? 'line');
                ctx.stroke();
            },
            // A bar that is filled from the left by a part of 0 to 1, on its track
            bar: (ctx, x, y, w, h, part, style = {}) => {
                const r = Math.min(h / 2, style.radius ?? h / 2);
                const filled = Math.max(0, Math.min(1, Number.isFinite(part) ? part : 0)) * w;
                ctx.save();
                ctx.translate(x, y);
                ctx.fillStyle = color(style.track ?? 'track');
                ctx.fill(new Path2D(Label.round(w, h, r)));
                if (filled > 0) {
                    // Cut to the track, so a short bar keeps the round end of it
                    ctx.clip(new Path2D(Label.round(w, h, r)));
                    ctx.fillStyle = color(style.color ?? 'line');
                    ctx.fillRect(0, 0, filled, h);
                }

                ctx.restore();
            },
            // A number in a box of the color of a state, x and y are its top left corner. Gives its width, without
            // a canvas it only measures.
            badge: (ctx, count, x, y, state) => {
                const wide = Math.max(BADGE + 4, width(count, IN_BADGE) + 10);
                if (ctx) {
                    ctx.save();
                    ctx.translate(x, y);
                    ctx.fillStyle = color(state);
                    ctx.fill(new Path2D(Label.round(wide, BADGE, 3)));
                    write(ctx, count, wide / 2, (BADGE - IN_BADGE.size * Text.LINE) / 2, IN_BADGE);
                    ctx.restore();
                }

                return wide;
            }
        };
    }

    return { of };
});
