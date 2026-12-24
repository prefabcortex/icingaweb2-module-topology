/**
 * The frame of a group, see frames()
 *
 * @typedef {{id: string, depth: number, box: cytoscape.BoundingBox12}} Frame
 * @typedef {{w: number, h: number}} Size
 */

define(["./constants", "./layers"], function (constants, Layers) {

    "use strict";

    const { GROUP_PADDING } = constants;

    const BETWEEN_LAYERS = 90;

    /**
     * At most real size, else a few elements fill the screen
     *
     * @param {cytoscape.Core} cy
     * @return {{zoom: number, pan: cytoscape.Position}}
     */
    function fitted(cy)
    {
        const area = Layers.area(cy);
        if (! area) {
            return { zoom: 1, pan: { x: 0, y: 0 } };
        }

        const padding = 40;
        const { x, y, w, h } = area;
        const zoom = Math.min(1, (cy.width() - 2 * padding) / w, (cy.height() - 2 * padding) / h);

        return {
            zoom,
            pan: { x: (cy.width() - zoom * (2 * x + w)) / 2, y: (cy.height() - zoom * (2 * y + h)) / 2 }
        };
    }

    /**
     * Shows the whole plan
     *
     * @param {cytoscape.Core} cy
     */
    function fit(cy)
    {
        cy.stop(true);
        // The column beside the plan may have opened or closed just now
        cy.resize();
        move(cy, fitted(cy));
    }

    /**
     * Moves the view. Until it is there, the scratch has where it goes: the plan may load again on the way, see
     * Collapse.places().
     *
     * @param {cytoscape.Core} cy
     * @param {Viewport} viewport
     */
    function move(cy, viewport)
    {
        cy.scratch('viewport', viewport);
        cy.animate({ ...viewport, duration: 300, complete: () => cy.removeScratch('viewport') });
    }

    /**
     * The room for the plan has another size than before: if all of the plan was in the view it is again, else the
     * view keeps its zoom and its middle
     *
     * @param {cytoscape.Core} cy
     * @param {Size} before
     */
    function resized(cy, { w, h })
    {
        const { x1, y1, x2, y2 } = cy.elements().renderedBoundingBox();
        if (x1 >= 0 && y1 >= 0 && x2 <= w && y2 <= h) {
            cy.viewport(fitted(cy));
        } else {
            cy.panBy({ x: (cy.width() - w) / 2, y: (cy.height() - h) / 2 });
        }
    }

    /**
     * Where the nodes go that have no place yet, the others stay: a tile in the middle of what was in its group, the
     * label of a connection in the middle of its ends. Null if one of them has neither, then the plan is laid out.
     *
     * @param {cytoscape.NodeCollection} nodes
     * @param {Positions} known
     * @param {Map<string, string|undefined>} parents See Elements.parents()
     * @return {?Positions}
     */
    function place(nodes, known, parents)
    {
        /** @param {cytoscape.Position[]} points */
        const middle = points => (points.length === 0 ? null : {
            x: (Math.min(...points.map(p => p.x)) + Math.max(...points.map(p => p.x))) / 2,
            y: (Math.min(...points.map(p => p.y)) + Math.max(...points.map(p => p.y))) / 2
        });
        /** @type {(id: string, group: string) => boolean} */
        const inside = (id, group) => {
            for (let parent = parents.get(id); parent; parent = parents.get(parent)) {
                if (parent === group) {
                    return true;
                }
            }

            return false;
        };

        const positions = { ...known };
        // Tiles first, a label may end at one
        const fresh = nodes.filter(node => ! known[node.id()])
            .sort((a, b) => Number(b.hasClass('tile')) - Number(a.hasClass('tile')));
        for (const node of /** @type {cytoscape.NodeSingular[]} */ (fresh.toArray())) {
            /** @type {(cytoscape.Position|undefined)[]} */
            let around = [];
            if (node.hasClass('tile')) {
                around = Object.keys(known).filter(id => inside(id, node.id())).map(id => known[id]);
            } else if (node.hasClass('connection')) {
                const ends = node.connectedEdges().not('.layout').connectedNodes().not(node);
                around = ends.map(end => positions[end.id()]);
            }

            const position = around.includes(undefined)
                ? null
                : middle(/** @type {cytoscape.Position[]} */ (around));
            if (! position) {
                return null;
            }

            positions[node.id()] = position;
        }

        return positions;
    }

    /**
     * The frames of the open groups with their depth, taken when a drag starts: Cytoscape grows a group with what is
     * dragged in it
     *
     * @param {cytoscape.Core} cy
     * @return {Frame[]}
     */
    function frames(cy)
    {
        return cy.nodes('.group').map(group => ({
            id: group.id(),
            depth: group.ancestors().length,
            box: group.boundingBox({ includeLabels: false, includeOverlays: false })
        }));
    }

    /**
     * The options of the layout by ELK
     *
     * @param {cytoscape.Core} cy
     * @param {string} [direction] "down", else it goes right
     * @param {() => void} then Called when the plan is laid out
     */
    function options(cy, direction, then = () => {})
    {
        const down = direction === 'down';
        const above = Math.max(0, ...cy.nodes().map(node => node.data('aboveHeight') ?? 0));
        // ELK reads these per group too
        const groupOptions = {
            'elk.layered.crossingMinimization.semiInteractive': true,
            'elk.spacing.nodeNode': 50,
            // Else lines end at different spots and show a step
            'elk.layered.mergeEdges': true,
            // Put an element with many connections in the middle of them
            'elk.layered.nodePlacement.strategy': 'SIMPLE',
            // Going down, what is above an element needs room between the rows
            'elk.layered.spacing.nodeNodeBetweenLayers': BETWEEN_LAYERS + (down ? above : 0),
            'elk.padding': '[top=50,left=30,bottom=30,right=30]'
        };
        const childless = cy.nodes(':childless').toArray();
        /** @type {(node: cytoscape.NodeSingular) => number} */
        const order = node => (node.data('beside')
            ? (order(node.incomers('edge.beside').source()) + order(node.outgoers('edge.beside').target())) / 2
            : childless.indexOf(node));

        return {
            name: 'elk',
            eles: cy.elements().not('edge.beside'),
            fit: false,
            stop: () => {
                cy.viewport(fitted(cy));
                then();
            },
            elk: {
                algorithm: 'layered',
                'elk.direction': down ? 'DOWN' : 'RIGHT',
                'elk.hierarchyHandling': 'INCLUDE_CHILDREN',
                ...groupOptions
            },
            nodeLayoutOptions: (/** @type {cytoscape.NodeSingular} */ node) => (node.isParent() ? {
                ...groupOptions,
                'elk.nodeSize.constraints': '[MINIMUM_SIZE]',
                'elk.nodeSize.minimum': `(${(node.data('minWidth') ?? 0) + 2 * GROUP_PADDING}, 0)`,
                'elk.contentAlignment': '[H_CENTER]'
            } : {
                'elk.position': `(${order(node)}, ${order(node)})`,
                'elk.alignment': 'CENTER',
                // Going right, what is above an element needs room to the one above it
                ...(down ? {} : { 'elk.spacing.individual': `elk.spacing.nodeNode:${
                    groupOptions['elk.spacing.nodeNode'] + (node.data('aboveHeight') ?? 0)
                }` })
            })
        };
    }

    return { fitted, fit, move, resized, place, frames, options };
});
