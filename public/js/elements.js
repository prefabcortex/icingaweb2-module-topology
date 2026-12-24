/**
 * One item of a plan as the server sends it, see library/Topology/Graph. The scripts add the last nine, and
 * those of the looks, see Looks.apply().
 * type, content, sized, bare, steady: of an element of a type of an extension, see ElementNode.php.
 * problems: the states of its host, its service and those an extension gave it that are a problem nobody handles.
 * tip: what its tooltip says about its host or service, see Tip.php.
 * rows, badges, tips, actions, acts: what the extensions add, see Item.php.
 * expand: the room around its frame that is drawn on, as top, right, bottom and left.
 * size: of an element the user sized, see Typed.prepare().
 * inside: what is in a collapsed group, for its tooltip.
 *
 * @typedef {{label: string, url: string, icon?: string}} ActionData
 * @typedef {{name: string, confirm: ?string}} ActData
 * @typedef {{id: string, parent?: string, source?: string, target?: string, label?: LabelData, above?: AboveData,
 *     state?: string, severity?: number, handled?: true, problems?: string[], tip?: TipData, url?: string,
 *     services?: Object<string, number>, type?: string, content?: Object<string, unknown>, sized?: true, bare?: true,
 *     steady?: true, rows?: {name: string, value: string}[], badges?: {text: string, color: string}[],
 *     tips?: {name: string, value: string}[], actions?: ActionData[], acts?: ActData[], look?: LookData,
 *     lookOpacity?: number, lookFaded?: number, lookLine?: string, lookStroke?: string,
 *     lookLineColor?: string, lookLineWidth?: number, lookBackground?: string,
 *     lookPulse?: number, lookFlow?: number, minWidth?: number, aboveHeight?: number, width?: number,
 *     height?: number, expand?: number[], unique?: string, beside?: boolean, size?: {w: number, h: number},
 *     inside?: ItemData[]}} ItemData
 * @typedef {{data: ItemData, classes?: string, selectable?: boolean, grabbable?: boolean}} Item
 */

/**
 * Where nodes are, by id
 *
 * @typedef {Object<string, cytoscape.Position>} Positions
 */

define(["./constants"], function (constants) {

    "use strict";

    const { CORNER } = constants;

    /**
     * The group around each element and group, by id
     *
     * @param {Item[]} elements
     * @return {Map<string, string|undefined>}
     */
    function parentsOf(elements)
    {
        return new Map(elements.filter(({ data }) => ! data.source).map(({ data }) => [data.id, data.parent]));
    }

    /**
     * A connection with a label becomes a node with a line to each end, so the layout makes room for it.
     * Two elements connected from the same one (database and replica) get the connection beside them.
     *
     * @param {Item[]} elements
     * @return {Item[]}
     */
    function split(elements)
    {
        /** @type {Map<string|undefined, Set<string>>} */
        const sources = new Map();
        for (const { data: { source, target } } of elements.filter(({ data }) => data.source)) {
            sources.set(target, (sources.get(target) ?? new Set()).add(/** @type {string} */ (source)));
        }

        const parents = parentsOf(elements);
        /** @param {string} id */
        const groups = id => {
            /** @type {string[]} */
            const all = [];
            for (let group = parents.get(id); group; group = parents.get(group)) {
                all.push(group);
            }

            return all;
        };

        return elements.flatMap(element => {
            const { id, source, target, label, ...rest } = element.data;
            const before = source && [...sources.get(source) ?? []].find(from => sources.get(target)?.has(from));
            const beside = before ? 'beside' : undefined;
            if (! source || ! target || ! label) {
                return [before ? { ...element, classes: beside } : element];
            }

            const parent = groups(source).find(group => groups(target).includes(group));
            const node = { ...rest, id, label, ...(parent ? { parent } : {}), beside: Boolean(before) };

            return [
                { data: node, classes: 'connection' },
                { data: { ...rest, id: id + ':from', source, target: id }, classes: beside },
                { data: { ...rest, id: id + ':to', source: id, target }, classes: beside },
                ...(before ? [{ data: { id: id + ':layout', source: before, target: id }, classes: 'layout' }] : [])
            ];
        });
    }

    /**
     * The rows the extensions add to an element or connection become the last table of its label
     *
     * @param {Item[]} elements
     */
    function rows(elements)
    {
        for (const { data } of elements.filter(item => item.data.rows?.length && item.classes !== 'group')) {
            const added = { rows: (data.rows ?? []).map(row => ({ ...row, suffix: '' })) };
            data.label = { title: '', ...data.label, tables: [...data.label?.tables ?? [], added] };
        }

        return elements;
    }

    /**
     * A group counts the services of all elements in it, also in groups in it, for its tile
     *
     * @param {Item[]} elements
     */
    function sum(elements)
    {
        /** @type {Map<string|undefined, ItemData>} */
        const groups = new Map(elements.filter(({ classes }) => classes === 'group').map(({ data }) => [
            data.id,
            data
        ]));
        for (const { data } of elements) {
            for (let group = groups.get(data.parent); group && data.services; group = groups.get(group.parent)) {
                group.services ??= {};
                for (const [state, count] of Object.entries(data.services)) {
                    group.services[state] = (group.services[state] ?? 0) + Number(count);
                }
            }
        }

        return elements;
    }

    /**
     * A collapsed group becomes a tile in the worst state of what was in it.
     * A connection to something in it goes to the tile, once, in the worst state of them.
     * Of collapsed groups in each other, the outer one wins.
     *
     * @param {Item[]} elements
     * @param {Set<string>} collapsed
     * @return {Item[]}
     */
    function collapse(elements, collapsed)
    {
        const parents = parentsOf(elements);
        /** @param {string} id */
        const tileOf = id => {
            let tile = null;
            for (let group = parents.get(id); group; group = parents.get(group)) {
                tile = collapsed.has(group) ? group : tile;
            }

            return tile;
        };
        // By Icinga's severity, like the worst state of a host group. The first one stays if they are the same.
        /** @type {(a: ItemData|undefined, b: ItemData) => ItemData|undefined} */
        const worse = (a, b) => ((a?.severity ?? -1) >= (b?.severity ?? -1) ? a : b);

        /** @type {Map<string, ItemData|undefined>} */
        const worst = new Map();
        /** @type {Map<string, ItemData[]>} */
        const inside = new Map();
        /** @type {Item[]} */
        const nodes = [];
        /** @type {Map<string, Item>} */
        const edges = new Map();
        for (const element of elements) {
            const { data } = element;
            if (data.source && data.target) {
                const source = tileOf(data.source) ?? data.source;
                const target = tileOf(data.target) ?? data.target;
                const key = source + ' ' + target;
                const moved = source !== data.source || target !== data.target;
                if (source !== target && ! (moved && element.classes === 'layout')
                    && (! edges.has(key) || worse(edges.get(key)?.data, data) === data)
                ) {
                    edges.set(key, { ...element, data: { ...data, source, target } });
                }
            } else if (tileOf(data.id)) {
                // As they look when open, the badges of the services count apart
                const tile = /** @type {string} */ (tileOf(data.id));
                worst.set(tile, worse(worst.get(tile), data));
                inside.set(tile, [...inside.get(tile) ?? [], data]);
            } else {
                nodes.push(element);
            }
        }

        return [
            ...nodes.map(element => (collapsed.has(element.data.id) ? {
                // The badges are its label, see Art.create()
                data: {
                    ...element.data,
                    state: worst.get(element.data.id)?.state,
                    severity: worst.get(element.data.id)?.severity,
                    handled: worst.get(element.data.id)?.handled,
                    inside: inside.get(element.data.id)
                },
                classes: 'tile'
            } : element)),
            ...edges.values()
        ];
    }

    /**
     * The corner a group is sized to: a node in it that is not seen, where its frame ends on the right and bottom,
     * less the padding. Cytoscape sizes a group by what is in it.
     *
     * @param {string} group
     */
    function corner(group)
    {
        return { data: { id: group + CORNER, parent: group }, classes: 'corner', selectable: false, grabbable: false };
    }

    /**
     * The groups that were sized get their corners
     *
     * @param {Item[]} elements
     * @param {Positions} known
     * @return {Item[]}
     */
    function corners(elements, known)
    {
        return [...elements, ...elements
            .filter(({ data, classes }) => classes === 'group' && known[data.id + CORNER])
            .map(({ data }) => corner(data.id))];
    }

    return { parents: parentsOf, rows, split, sum, collapse, corner, corners };
});
