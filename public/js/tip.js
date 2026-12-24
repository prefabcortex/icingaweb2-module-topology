/**
 * What the tooltip says about a host or service, see Tip.php
 *
 * @typedef {{name: string, state?: string, handled?: true}} Problem
 * @typedef {{name?: string, state: string, handled?: true, since?: string, output?: string, services?: Problem[],
 *     more?: number}} TipData
 */

/**
 * What the mouse rests on, and where in the view. It stays when Icinga reloads the plan.
 *
 * @typedef {{plan?: string, id: string, x: number, y: number}} Resting
 */

define(["./constants"], function (constants) {

    "use strict";

    const { PROBLEMS } = constants;

    // How long the mouse rests before the tooltip shows, in ms
    const DELAY = 400;

    // How far it is from its element, or from the mouse
    const DISTANCE = 14;

    // How many problems it names, like Tip::MAX_SERVICES
    const MOST = 5;

    /**
     * A connection is named by its service, an element by its label
     *
     * @param {ItemData} data
     */
    function nameOf({ id, label, tip, content })
    {
        const service = id.startsWith('connection:') ? tip?.name : null;

        // Without a label a plan, a host group or a gauge shows its own name
        return service || label?.title || tip?.name || String(content?.name ?? '');
    }

    /**
     * What has a problem in a collapsed group, the worst first
     *
     * @param {ItemData[]} inside
     * @return {Problem[]}
     */
    function problemsIn(inside)
    {
        /** @param {Problem} problem */
        const rank = ({ state, handled }) => PROBLEMS.indexOf(state ?? '') + (handled ? PROBLEMS.length : 0);

        return inside.flatMap(data => {
            const name = nameOf(data);
            const { state, handled } = data.tip ?? data;

            return [
                ...(PROBLEMS.includes(state ?? '') ? [{ name, state, handled }] : []),
                ...(data.tip?.services ?? []).map(service => ({ ...service, name: `${name}: ${service.name}` }))
            ];
        }).sort((a, b) => rank(a) - rank(b));
    }

    /**
     * @param {string} name Of its class
     * @param {...(string|HTMLElement)} content
     */
    function row(name, ...content)
    {
        const element = document.createElement('div');
        element.className = 'topology-tip-' + name;
        element.append(...content);

        return element;
    }

    /**
     * The tooltip of an element, connection or collapsed group, null if the plan shows all there is to say
     *
     * @param {ItemData} data
     * @param {Object<string, string>} words See TopologyPlan::words()
     * @return {?HTMLElement}
     */
    function create(data, words)
    {
        const { tip, tips = [], inside = [] } = data;
        const { state, handled } = tip ?? data;
        if (! state && tips.length === 0) {
            return null;
        }

        /** @param {Problem} problem */
        const dot = problem => {
            const element = document.createElement('i');
            element.style.backgroundColor = `var(--topology-${problem.state}${problem.handled ? '-handled' : ''})`;

            return element;
        };
        /** @param {Problem} problem */
        const inWords = problem => (words[problem.state ?? ''] ?? problem.state)
            + (problem.handled ? `, ${words.handled}` : '');

        const name = nameOf(data);
        const shown = { name, state, handled };
        const problems = [...tip?.services ?? [], ...problemsIn(inside)];
        const more = [data, ...inside].reduce((sum, item) => sum + (item.tip?.more ?? 0), 0)
            + Math.max(0, problems.length - MOST);

        return row(
            'box',
            ...(name ? [row('name', name)] : []),
            ...(tip?.name && tip.name !== name ? [row('host', tip.name)] : []),
            ...(state ? [row('state', dot(shown), inWords(shown), tip?.since ? ` ${tip.since}` : '')] : []),
            ...(tip?.output ? [row('output', tip.output)] : []),
            ...problems.slice(0, MOST).map(problem => row('problem', dot(problem), `${problem.name} (${inWords(problem)})`)),
            ...(more ? [row('more', words.more.replace('%d', String(more)))] : []),
            ...tips.map(added => row('added', row('key', added.name), row('value', added.value)))
        );
    }

    /**
     * Where the tooltip goes in the view of the plan: beside its element, the first side with room for all of it. Near
     * the mouse if there is none, like for an element that fills the view, and for a line.
     *
     * @param {HTMLElement} container
     * @param {any} target A node or an edge of Cytoscape
     * @param {Resting} mouse
     * @param {HTMLElement} box
     * @return {number[]} Its left and top
     */
    function place(container, target, mouse, { offsetWidth: w, offsetHeight: h })
    {
        const [right, bottom] = [container.clientWidth - w, container.clientHeight - h];
        /** @type {(value: number, most: number) => number} */
        const within = (value, most) => Math.max(0, Math.min(value, most));
        const { x1, y1, x2, y2 } = target.renderedBoundingBox({ includeOverlays: false });
        const beside = target.isEdge() ? [] : [
            [x2 + DISTANCE, y1],
            [x1 - DISTANCE - w, y1],
            [within(x1, right), y2 + DISTANCE],
            [within(x1, right), y1 - DISTANCE - h]
        ];
        const below = mouse.y + DISTANCE;

        return beside.find(([x, y]) => x >= 0 && x <= right && y >= 0 && y <= bottom)
            ?? [within(mouse.x + DISTANCE, right), within(below <= bottom ? below : mouse.y - DISTANCE - h, bottom)];
    }

    /**
     * Shows the tooltip when the mouse rests on something. It goes when the mouse leaves or a button is pressed, and
     * when the view moves.
     *
     * @param {TopologyApp} topology
     * @param {HTMLElement} container
     * @param {cytoscape.Core} cy
     * @param {(event: cytoscape.EventObject) => any} at What the mouse is on, the plan itself on an empty spot
     */
    function watch(topology, container, cy, at)
    {
        const { plan } = container.dataset;
        const words = JSON.parse(container.dataset.words ?? '{}');
        /** @type {?HTMLElement} */
        let box = null;
        let timer = 0;

        const hide = () => {
            clearTimeout(timer);
            box?.remove();
            box = null;
            topology.resting = null;
        };

        /** @param {Resting} mouse */
        const show = mouse => {
            const target = cy.getElementById(mouse.id);
            box = target.nonempty() ? create(target.data(), words) : null;
            if (! box) {
                return;
            }

            container.append(box);
            const [left, top] = place(container, target, mouse, box);
            box.style.left = `${left}px`;
            box.style.top = `${top}px`;
        };

        cy.on('mousemove', event => {
            const target = at(event);
            // With a button down something is dragged, sized or marked
            if (target === cy || target.isParent() || event.originalEvent.buttons
                || container.querySelector('.topology-menu')) {
                hide();
                return;
            }

            const id = target.id();
            if (box && topology.resting?.id === id) {
                return;
            }

            hide();
            const resting = { plan, id, ...event.renderedPosition };
            topology.resting = resting;
            timer = setTimeout(() => show(resting), DELAY);
        });
        cy.on('tapstart cxttapstart viewport', hide);
        container.addEventListener('mouseleave', hide);

        // Loaded again while the mouse rests
        const { resting } = topology;
        if (resting && resting.plan === plan) {
            show(resting);
        }
    }

    return { watch };
});
