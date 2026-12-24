/**
 * What a plan as an element shows, see PlanElement.php
 *
 * @typedef {{name?: string, critical?: number, warning?: number, hint?: string}} PlanTile
 */

define(function () {

    "use strict";

    const WIDTH = 170;

    // The room between the frame and what is in it, and between its rows
    const PAD = 10;
    const GAP = 6;

    // How high tools.badge() is
    const BADGE = 16;

    /** @type {TopologyTextStyle} */
    const TITLE = { size: 12, bold: true };
    /** @type {TopologyTextStyle} */
    const SMALL = { size: 11, color: 'text-light' };

    /**
     * The problems of the plan as on its tab: how many are critical, then how many are warning
     *
     * @param {PlanTile} tile
     * @return {Array<[string, string]>} The state and the number of each that is above zero
     */
    const badges = tile => /** @type {Array<[string, string]>} */ ([
        ['critical', tile.critical], ['warning', tile.warning]
    ].filter(([, count]) => Number(count) > 0).map(([state, count]) => [state, String(count)]));

    /**
     * Draws a tile from the top down, or only measures it: an icon and the name, below it the badges or a hint
     *
     * @param {?CanvasRenderingContext2D} ctx Null to measure
     * @param {TopologyElement} element
     * @param {TopologyTools} tools
     * @return {number} How high it is
     */
    function walk(ctx, element, tools)
    {
        /** @type {PlanTile} */
        const tile = element.content;
        const inner = WIDTH - 2 * PAD;
        const known = typeof tile.name === 'string';
        const style = known ? TITLE : { ...TITLE, color: 'text-light' };
        const lines = tools.wrap(element.label || tile.name || '', inner - 18, style);
        const height = tools.lineHeight(TITLE.size);
        let y = PAD - 2;
        if (ctx) {
            tools.text(ctx, tools.icon('sitemap'), PAD, y + 1, { size: 11, icon: true, color: style.color });
            lines.forEach((text, i) => tools.text(ctx, text, PAD + 18, y + i * height, style));
        }

        y += Math.max(1, lines.length) * height;
        if (typeof tile.hint === 'string') {
            const line = tools.lineHeight(SMALL.size);
            const hint = tools.wrap(tile.hint, inner, SMALL);
            hint.forEach((text, i) => ctx && tools.text(ctx, text, PAD, y + GAP + i * line, SMALL));

            return y + GAP + hint.length * line + PAD;
        }

        let x = PAD;
        for (const [state, count] of badges(tile)) {
            x += tools.badge(ctx, count, x, y + GAP, state) + 4;
        }

        return y + (x > PAD ? GAP + BADGE : 0) + PAD;
    }

    /** @type {TopologyElementType} */
    const plan = {
        size: (element, tools) => ({ width: WIDTH, height: Math.ceil(walk(null, element, tools)) }),
        paint(ctx, box, element, tools) {
            walk(ctx, element, tools);
        }
    };

    /** @param {TopologyExtension} topology */
    return function (topology) {
        topology.type('plan', plan);
    };
});
