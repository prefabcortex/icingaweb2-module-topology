/**
 * What a host group shows, see HostGroupBoard.php and HostGroupElement::texts(). A count is a state and how many are
 * in it.
 *
 * @typedef {[string, number]} StateCount
 *
 * @typedef {{name?: string, hint?: string, count?: string, servicesLabel?: string, total?: number,
 *     hosts?: StateCount[], services?: StateCount[], list?: Array<[string, string]>, more?: number}} HostGroupBoard
 */

define(function () {

    "use strict";

    // A tile that was not sized, and how narrow it can get
    const WIDTH = 210;
    const LEAST = 150;

    // The room between the frame and what is in it, and between its rows
    const PAD = 10;
    const GAP = 7;

    // How high the bar of the states and tools.badge() are
    const BAR = 8;
    const BADGE = 16;

    /** @type {TopologyTextStyle} */
    const TITLE = { size: 12, bold: true };
    /** @type {TopologyTextStyle} */
    const SMALL = { size: 11, color: 'text-light' };
    /** @type {TopologyTextStyle} */
    const COUNT = { size: 11, bold: true };

    /**
     * The counts of a board that are a state and a number above zero
     *
     * @param {unknown} counts
     * @return {StateCount[]}
     */
    const counted = counts => (Array.isArray(counts) ? counts : [])
        .filter(count => Array.isArray(count) && typeof count[0] === 'string' && Number(count[1]) > 0)
        .map(([state, count]) => [state, Number(count)]);

    /**
     * @param {CanvasRenderingContext2D} ctx
     * @param {TopologyTools} tools
     * @param {number} x Its middle
     * @param {number} y Its middle
     * @param {string} state
     */
    function dot(ctx, tools, x, y, state)
    {
        ctx.beginPath();
        ctx.arc(x, y, 4, 0, 2 * Math.PI);
        ctx.fillStyle = tools.color(state);
        ctx.fill();
    }

    /**
     * One bar for all hosts, each state has its part of it. A state with few hosts is still seen.
     *
     * @param {CanvasRenderingContext2D} ctx
     * @param {TopologyTools} tools
     * @param {StateCount[]} hosts
     * @param {number} y
     * @param {number} width
     */
    function states(ctx, tools, hosts, y, width)
    {
        const total = hosts.reduce((sum, [, count]) => sum + count, 0);
        if (total === 0) {
            tools.bar(ctx, PAD, y, width, BAR, 0);
            return;
        }

        const least = Math.min(4, width / hosts.length);
        const rest = width - least * hosts.length;
        ctx.save();
        ctx.translate(PAD, y);
        ctx.clip(tools.round(width, BAR, BAR / 2));
        let x = 0;
        for (const [state, count] of hosts) {
            const part = least + rest * count / total;
            ctx.fillStyle = tools.color(state);
            ctx.fillRect(x, 0, part + 0.5, BAR);
            x += part;
        }

        ctx.restore();
    }

    /**
     * Draws a board from the top down, or only measures it
     *
     * @param {?CanvasRenderingContext2D} ctx Null to measure
     * @param {HostGroupBoard} board
     * @param {string} label Of the element, instead of the name of the group
     * @param {number} w
     * @param {TopologyTools} tools
     * @return {number} How high it is
     */
    function walk(ctx, board, label, w, tools)
    {
        const inner = w - 2 * PAD;
        const line = tools.lineHeight(SMALL.size);
        const count = typeof board.count === 'string' ? board.count : '';
        const space = inner - (count ? tools.width(count, SMALL) + 8 : 0);
        let y = PAD - 2;
        if (ctx) {
            tools.text(ctx, tools.fit(label || String(board.name ?? ''), space, TITLE), PAD, y, TITLE);
            tools.text(ctx, count, w - PAD, y + 1, { ...SMALL, align: 'end' });
        }

        y += tools.lineHeight(TITLE.size) + GAP - 2;
        if (typeof board.hint === 'string') {
            const lines = tools.wrap(board.hint, inner, SMALL);
            lines.forEach((text, i) => ctx && tools.text(ctx, text, PAD, y + i * line, SMALL));

            return y + lines.length * line + PAD;
        }

        const hosts = counted(board.hosts);
        if (ctx) {
            states(ctx, tools, hosts, y, inner);
        }

        y += BAR + GAP;
        let x = PAD;
        for (const [state, number] of hosts) {
            if (ctx) {
                dot(ctx, tools, x + 4, y + line / 2, state);
                tools.text(ctx, String(number), x + 12, y, COUNT);
            }

            x += 12 + tools.width(String(number), COUNT) + 12;
        }

        y += line;
        if (Array.isArray(board.services)) {
            y += GAP;
            x = PAD;
            if (ctx) {
                tools.text(ctx, String(board.servicesLabel ?? ''), x, y + (BADGE - line) / 2, SMALL);
            }

            x += tools.width(String(board.servicesLabel ?? ''), SMALL) + 8;
            const problems = counted(board.services);
            for (const [state, number] of problems) {
                const wide = tools.badge(null, String(number), x, y, state);
                if (x + wide <= w - PAD) {
                    tools.badge(ctx, String(number), x, y, state);
                }

                x += wide + 4;
            }

            if (ctx && problems.length === 0) {
                tools.text(ctx, tools.icon('check'), x, y + (BADGE - line) / 2, { size: 11, icon: true, color: 'ok' });
            }

            y += BADGE;
        }

        const list = Array.isArray(board.list) ? board.list.filter(host => Array.isArray(host)) : [];
        if (list.length) {
            y += GAP;
            for (const [name, state] of list) {
                if (ctx) {
                    dot(ctx, tools, PAD + 4, y + line / 2, String(state));
                    tools.text(ctx, tools.fit(String(name), inner - 14, { size: 11 }), PAD + 14, y, { size: 11 });
                }

                y += line + 2;
            }

            if (Number(board.more) > 0) {
                if (ctx) {
                    tools.text(ctx, `+${Number(board.more)}`, PAD + 14, y, SMALL);
                }

                y += line;
            }
        }

        return y + PAD;
    }

    /** @type {TopologyElementType} */
    const hostgroup = {
        // As wide as the user made it, and at least as high as what it shows
        size(element, tools) {
            const width = Math.max(LEAST, element.width ?? WIDTH);

            return {
                width,
                height: Math.max(element.height ?? 0, Math.ceil(walk(null, element.content, element.label, width, tools)))
            };
        },

        paint(ctx, { w }, element, tools) {
            walk(ctx, element.content, element.label, w, tools);
        }
    };

    /** @param {TopologyExtension} topology */
    return function (topology) {
        topology.type('hostgroup', hostgroup);
    };
});
