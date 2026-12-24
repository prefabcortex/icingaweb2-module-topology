/**
 * What an element, connection or group shows, and what is above an element, as the server sends it, see Label.php
 * and Above.php
 *
 * @typedef {{title: string, icon?: string, address?: string, tables?: {service?: string, rows: Row[]}[],
 *     trend?: TrendData}} LabelData
 * @typedef {{lines: number, rows?: Row[],
 *     stat?: {state: string, handled?: true, name?: string, row?: Row}}} AboveData
 */

define(["./text", "./rows", "./looks"], function (Text, Rows, Looks) {

    "use strict";

    const { LINE } = Text;
    const { SIZE, CHART } = Rows;

    // The size of a title, the one of a connection is as small as its values
    const TITLE = 13;

    // The badges of the services in the order of Icinga's, the handled ones apart
    const BADGES = [
        'critical', 'critical-handled', 'warning', 'warning-handled', 'unknown', 'unknown-handled', 'ok', 'pending'
    ];
    const BADGE = { height: 18, gap: 4 };

    // The height of a badge of an extension
    const TAG = 16;

    // The states that color the line above an element
    const PROBLEMS = ['warning', 'critical', 'unknown'];

    /**
     * A rectangle with round corners as a path
     *
     * @param {number} w
     * @param {number} h
     * @param {number} r
     */
    function round(w, h, r)
    {
        return `M${r} 0H${w - r}A${r} ${r} 0 0 1 ${w} ${r}V${h - r}A${r} ${r} 0 0 1 ${w - r} ${h}H${r}`
            + `A${r} ${r} 0 0 1 0 ${h - r}V${r}A${r} ${r} 0 0 1 ${r} 0Z`;
    }

    /**
     * An icon and a text in one line
     *
     * @param {Theme} theme
     * @param {Ruler} ruler
     * @param {LabelData} label
     * @param {number} size
     * @param {string} fill
     * @return {Block}
     */
    function title(theme, ruler, label, size, fill)
    {
        const glyph = label.icon ? theme.glyph(label.icon) : '';

        return Rows.line(ruler, [
            ...(glyph ? [{ text: glyph, size, fill, icon: true, gap: size / 2 }] : []),
            ...(label.title ? [{ text: label.title, size, fill, bold: true }] : [])
        ]);
    }

    /**
     * The label of an element or connection: its title, the address, a table for each service and the trend
     *
     * @param {Theme} theme
     * @param {Ruler} ruler
     * @param {LabelData} label
     * @param {number} size Of its title
     * @return {Block}
     */
    function content(theme, ruler, label, size = TITLE)
    {
        const blocks = [];
        if (label.title || label.icon) {
            blocks.push({ block: title(theme, ruler, label, size, 'text') });
        }

        if (label.address) {
            blocks.push({ block: Rows.line(ruler, [{ text: label.address, size: SIZE, fill: 'text-light' }]) });
        }

        for (const { service, rows } of label.tables ?? []) {
            if (service) {
                const name = Rows.line(ruler, [{ text: service, size: SIZE, fill: 'text', bold: true }]);
                blocks.push({ block: name, top: 0.4 * SIZE });
            }

            blocks.push({ block: Rows.table(ruler, rows), top: 0.25 * SIZE });
        }

        if (label.trend) {
            const { w } = Rows.stack(blocks, CHART.width);
            blocks.push({ block: Rows.chart(ruler, label.trend, w), top: 0.3 * SIZE, left: true });
        }

        return Rows.stack(blocks);
    }

    /**
     * What is above an element, at the bottom of the room its lines keep
     *
     * @param {Ruler} ruler
     * @param {AboveData} above
     * @param {number} width Of the element, the room is not narrower
     * @return {Block}
     */
    function above(ruler, { lines, rows = [], stat }, width)
    {
        const blocks = rows.length ? [{ block: Rows.table(ruler, rows) }] : [];
        if (stat) {
            const fill = PROBLEMS.includes(stat.state) ? stat.state + (stat.handled ? '-handled' : '') : 'text';
            blocks.push({ block: stat.row
                ? Rows.table(ruler, [stat.row], { bold: true, fill })
                : Rows.line(ruler, [{ text: stat.name ?? '', size: SIZE, fill, bold: true }]) });
        }

        const shown = Rows.stack(blocks, width);
        // Between it and the element
        const below = 0.4 * SIZE;
        const h = Math.max(shown.h, lines * SIZE * LINE) + below;

        return { w: shown.w, h, prims: Rows.move(shown.prims, 0, h - below - shown.h) };
    }

    /**
     * The badges of the services, each with its number
     *
     * @param {Ruler} ruler
     * @param {Object<string, number>} services
     * @return {Block}
     */
    function badges(ruler, services)
    {
        let w = 0;
        const prims = BADGES.filter(state => services[state]).flatMap(state => {
            const count = String(Number(services[state]));
            const width = 12 + 7 * count.length;
            const x = w;
            w += width + BADGE.gap;

            return [
                { path: round(width, BADGE.height, 4), x, y: 0, fill: state },
                {
                    text: count, size: SIZE, fill: 'badge', bold: true, x: x + width / 2,
                    y: (BADGE.height - SIZE * LINE) / 2 + ruler.baseline(SIZE), align: /** @type {const} */ ('center')
                }
            ];
        });

        return { w: Math.max(0, w - BADGE.gap), h: prims.length ? BADGE.height : 0, prims };
    }

    /**
     * The badges an extension adds, each a short text in its color, see Item::badge()
     *
     * @param {Ruler} ruler
     * @param {{text: string, color: string}[]} added
     * @return {Block}
     */
    function tags(ruler, added)
    {
        const style = { size: 10, bold: true };
        let w = 0;
        const prims = added.flatMap(({ text, color }) => {
            const width = Math.round(ruler.width(text, style)) + 10;
            const x = w;
            w += width + BADGE.gap;

            return [
                { path: round(width, TAG, 4), x, y: 0, fill: Looks.COLORS[color] ?? 'line' },
                {
                    ...style, text, fill: 'badge', x: x + width / 2,
                    y: (TAG - style.size * LINE) / 2 + ruler.baseline(style.size),
                    align: /** @type {const} */ ('center')
                }
            ];
        });

        return { w: Math.max(0, w - BADGE.gap), h: prims.length ? TAG : 0, prims };
    }

    return { TITLE, round, title, content, above, badges, tags };
});
