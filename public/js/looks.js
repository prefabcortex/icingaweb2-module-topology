/**
 * How an extension wants an item to look, see Look.php
 *
 * @typedef {{opacity?: number, background?: string, line?: string, lineColor?: string, lineWidth?: number,
 *     pulse?: number, flow?: number, reverse?: true}} LookData
 */

define(function () {

    "use strict";

    // The color of the theme for each color a look can have, see Color.php
    /** @type {Object<string, string>} */
    const COLORS = { green: 'ok', yellow: 'warning', red: 'critical', purple: 'unknown', blue: 'select', gray: 'line' };

    // How much of the background of an element is its tint, the rest stays so the text can be read
    const TINT = 0.25;

    // How much is seen of what is faded, see Pointer.pointer()
    const FADED = 0.15;

    // The dashes of a frame that an element draws itself, see Art.create(), like those of Cytoscape
    /** @type {Object<string, number[]>} */
    const DASHES = { dashed: [6, 3], dotted: [2, 4] };

    // The dashes of a connection that flows, and how far they move in a second: slow and fast
    const FLOW = { dashes: [10, 8], slow: 12, fast: 150 };

    // How long what pulses takes to fade out and in, in seconds: slow and fast. And how much is seen of it then.
    const PULSE = { slow: 3, fast: 0.7, least: 0.3 };

    // The least time between two pictures of what moves, in ms. Each one draws the whole plan again, the eye needs
    // no more than these 20 a second.
    const FRAME = 50;

    /**
     * Gives each item the looks as data that the style and the drawing read: lookOpacity, lookFaded, lookLine,
     * lookLineColor with its name lookStroke, lookLineWidth, lookBackground, lookPulse and lookFlow. The label of a
     * connection only fades and pulses, it has its own frame.
     *
     * @param {Item[]} items
     * @param {Theme} theme
     */
    function apply(items, theme)
    {
        for (const { data, classes } of items) {
            const { opacity, background, line, lineColor, lineWidth, pulse, flow: speed, reverse } = data.look ?? {};
            if (opacity !== undefined) {
                data.lookOpacity = opacity;
                // Faded twice, by the extension and by the plan
                data.lookFaded = FADED * opacity;
            }

            if (pulse !== undefined) {
                data.lookPulse = PULSE.slow + pulse * (PULSE.fast - PULSE.slow);
            }

            if (classes === 'connection') {
                continue;
            }

            if (line) {
                data.lookLine = line;
            }

            if (lineColor && COLORS[lineColor]) {
                data.lookStroke = COLORS[lineColor];
                data.lookLineColor = theme.color(COLORS[lineColor]);
            }

            if (lineWidth) {
                data.lookLineWidth = lineWidth;
            }

            if (speed !== undefined && data.source) {
                data.lookFlow = (reverse ? -1 : 1) * (speed > 0 ? FLOW.slow + speed * (FLOW.fast - FLOW.slow) : 0);
            }

            const color = background && COLORS[background];
            if (color && ! data.source) {
                // A group is nearly see-through already, see Style.stylesheet()
                data.lookBackground = classes === 'group' || classes === 'tile'
                    ? theme.color(color)
                    : theme.mix('element', color, TINT);
            }
        }
    }

    /**
     * The style of the looks, for after the style of the states and before that of what is marked
     */
    function styles()
    {
        return [
            { selector: '[lookOpacity]', style: {
                'opacity': 'data(lookOpacity)'
            } },
            { selector: 'node[lookBackground]', style: {
                'background-color': 'data(lookBackground)'
            } },
            { selector: 'node[lookLine]', style: {
                'border-style': 'data(lookLine)'
            } },
            { selector: 'edge[lookLine]', style: {
                'line-style': 'data(lookLine)'
            } },
            { selector: 'node[lookLineColor]', style: {
                'border-color': 'data(lookLineColor)'
            } },
            { selector: 'edge[lookLineColor]', style: {
                'line-color': 'data(lookLineColor)'
            } },
            { selector: 'node[lookLineWidth]', style: {
                'border-width': 'data(lookLineWidth)'
            } },
            { selector: 'edge[lookLineWidth]', style: {
                'width': 'data(lookLineWidth)'
            } },
            { selector: 'edge[lookFlow]', style: {
                'line-style': 'dashed',
                'line-dash-pattern': FLOW.dashes
            } }
        ];
    }

    /**
     * The style of what is faded and has an opacity of its own, for after the style of what is faded
     */
    function faded()
    {
        return [{ selector: '.faded[lookFaded]', style: {
            'opacity': 'data(lookFaded)'
        } }];
    }

    /**
     * Moves the dashes of the connections that flow and fades what pulses, as long as the plan is there. A plan
     * without them costs nothing. The browser calls this only while the page is seen. Who asked the system for
     * less motion sees all stand still.
     *
     * @param {cytoscape.Core} cy
     * @return {boolean} Whether something moves
     */
    function animate(cy)
    {
        const flowing = cy.edges('[lookFlow][lookFlow != 0]');
        const pulsing = cy.elements('[lookPulse]');
        if ((flowing.empty() && pulsing.empty()) || matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return false;
        }

        const period = FLOW.dashes[0] + FLOW.dashes[1];
        let last = performance.now();
        let moved = 0;
        /** @param {number} now */
        const step = now => {
            if (cy.destroyed()) {
                return;
            }

            requestAnimationFrame(step);
            if (now - last < FRAME) {
                return;
            }

            // Not in one jump after the page was hidden
            moved += Math.min(now - last, 100) / 1000;
            last = now;
            cy.batch(() => {
                flowing.forEach(edge => {
                    edge.style('line-dash-offset', -(moved * edge.data('lookFlow')) % period);
                });
                pulsing.forEach(ele => {
                    const wave = (1 + Math.cos(2 * Math.PI * moved / ele.data('lookPulse'))) / 2;
                    const most = ele.hasClass('faded') ? ele.data('lookFaded') ?? FADED : ele.data('lookOpacity') ?? 1;
                    ele.style('opacity', most * (PULSE.least + (1 - PULSE.least) * wave));
                });
            });
        };
        requestAnimationFrame(step);

        return true;
    }

    return { COLORS, DASHES, apply, styles, faded, animate };
});
