/**
 * What is drawn: a text, or a path as SVG writes it. The colors are names of the theme. x and y are where the text
 * starts on its baseline, or where 0, 0 of the path is.
 * frame: it is blue and wider if its element is marked. edit: only drawn in the edit mode. marked: only drawn if
 * its element is marked. when: only drawn if it says so. A prim with draw paints itself, 0, 0 is its x and y.
 *
 * @typedef {{text: string, x: number, y: number, size: number, fill: string, bold?: boolean, icon?: boolean,
 *     align?: CanvasTextAlign, when?: () => boolean}} TextPrim
 * @typedef {{path: string, x: number, y: number, fill?: string, stroke?: string, line?: number, opacity?: number,
 *     dash?: number[], frame?: boolean, edit?: boolean, marked?: boolean}} PathPrim
 * @typedef {{draw: (ctx: CanvasRenderingContext2D) => void, x: number, y: number}} DrawPrim
 * @typedef {TextPrim|PathPrim|DrawPrim} Prim
 */

/**
 * A part of a label with its size. Its prims are placed from its top left corner.
 *
 * @typedef {{w: number, h: number, prims: Prim[]}} Block
 */

/**
 * One performance data value, see Metric.php. With a series, it has the color of its curve.
 *
 * @typedef {{name: string, value: string, suffix: string, series?: number}} Row
 * @typedef {{duration: string, curves: {series: number, points: [number, number][]}[]}} TrendData
 */

define(["./text"], function (Text) {

    "use strict";

    const { LINE } = Text;

    // The size of the text of a label, its title is bigger
    const SIZE = 11;

    // The height of the curves of a trend, and its width if the label is not wider
    const CHART = { width: 160, height: 36 };

    /**
     * The prims moved by x and y
     *
     * @param {Prim[]} prims
     * @param {number} x
     * @param {number} y
     * @return {Prim[]}
     */
    function move(prims, x, y)
    {
        return prims.map(prim => ({ ...prim, x: prim.x + x, y: prim.y + y }));
    }

    /**
     * One line of texts side by side
     *
     * @param {Ruler} ruler
     * @param {(Omit<TextPrim, 'x'|'y'> & {gap?: number, rise?: number})[]} parts gap: room after it, rise: how far
     *     above the baseline it is
     * @return {Block}
     */
    function line(ruler, parts)
    {
        const size = Math.max(...parts.map(part => part.size));
        let w = 0;
        const prims = parts.map(({ gap = 0, rise = 0, ...part }) => {
            const x = w;
            w += ruler.width(part.text, part) + gap;

            return { ...part, x, y: ruler.baseline(size) - rise };
        });

        return { w, h: size * LINE, prims };
    }

    /**
     * A table of the rows: the names, the values up to the same right edge, then "/ max unit"
     *
     * @param {Ruler} ruler
     * @param {Row[]} rows
     * @param {{bold?: boolean, fill?: string}} look fill: the color of the values
     * @return {Block}
     */
    function table(ruler, rows, { bold = false, fill = 'text-light' } = {})
    {
        const style = { size: SIZE, bold };
        /** @param {(row: Row) => string} cell */
        const widest = cell => Math.max(0, ...rows.map(row => ruler.width(cell(row), style)));
        const value = widest(row => row.name) + SIZE + widest(row => row.value);
        const suffix = value + 0.3 * SIZE;

        return {
            w: suffix + widest(row => row.suffix),
            h: rows.length * SIZE * LINE,
            prims: rows.flatMap((row, i) => {
                const y = i * SIZE * LINE + ruler.baseline(SIZE);
                const name = row.series === undefined ? 'text-light' : `series-${row.series}`;

                return [
                    { ...style, text: row.name, fill: name, x: 0, y },
                    { ...style, text: row.value, fill, x: value, y, align: /** @type {const} */ ('end') },
                    { ...style, text: row.suffix, fill, x: suffix, y }
                ];
            })
        };
    }

    /**
     * The curves of a trend over a width, each above its area, and below them how long ago they start
     *
     * @param {Ruler} ruler
     * @param {TrendData} trend
     * @param {number} width
     * @return {Block}
     */
    function chart(ruler, trend, width)
    {
        const { height } = CHART;
        const curves = trend.curves.filter(({ points }) => points.length).flatMap(({ series, points }) => {
            // The line is 2 wide
            const path = points.map(([x, y]) => `${x * width},${(1 - y) * (height - 1) + 1}`).join('L');
            const color = `series-${series}`;

            return [
                {
                    path: `M${points[0][0] * width},${height}L${path}L${points[points.length - 1][0] * width},${height}Z`,
                    x: 0, y: 0, fill: color, opacity: 0.2
                },
                { path: 'M' + path, x: 0, y: 0, stroke: color, line: 2 }
            ];
        });

        return { w: width, h: height + 10 * LINE, prims: [
            ...curves,
            { text: trend.duration, size: 10, fill: 'text-light', x: 0, y: height + ruler.baseline(10) }
        ] };
    }

    /**
     * Blocks below each other
     *
     * @param {{block: Block, top?: number, left?: boolean}[]} blocks top: room above it, left: not in the middle
     * @param {number} [least] The least width
     * @return {Block}
     */
    function stack(blocks, least = 0)
    {
        const w = Math.max(least, ...blocks.map(({ block }) => block.w));
        let h = 0;
        const prims = blocks.flatMap(({ block, top = 0, left = false }) => {
            const y = h + top;
            h = y + block.h;

            return move(block.prims, left ? 0 : (w - block.w) / 2, y);
        });

        return { w, h, prims };
    }

    return { SIZE, CHART, move, line, table, chart, stack };
});
