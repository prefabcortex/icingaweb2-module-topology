/**
 * A drag that is going on, see Drag.begin()
 *
 * @typedef {{main: cytoscape.NodeSingular, by: string, dragged: boolean, drag: {nodes: cytoscape.NodeCollection,
 *     move: (to: cytoscape.Position, shift: boolean) => void,
 *     end: (shift: boolean) => string|null|undefined}}} Dragging
 */

define(["./constants", "./parts", "./drag", "./resize"], function (constants, Parts, Drag, Resize) {

    "use strict";

    const { GROUP, MOVABLE } = constants;

    /**
     * What the mouse moves in the edit mode: elements and groups are dragged, a group also by its header, and a
     * group or an element of a type is sized by its corner. It returns whether something is being dragged or sized.
     *
     * @param {TopologyApp} topology
     * @param {Plan} plan
     * @param {() => void} store Saves the places for everyone, see Editor.start()
     * @return {() => boolean}
     */
    function moving(topology, plan, store)
    {
        const { container, cy, save } = plan;

        // Cytoscape would draw a box to mark things, also when Shift is held while dragging
        /** @param {boolean} enabled */
        const panning = enabled => {
            cy.userPanningEnabled(enabled);
            cy.boxSelectionEnabled(enabled);
        };
        // Cytoscape takes the end of a drag by a header or corner for a click beside everything, that would
        // unmark all
        const keepMarked = () => {
            const kept = cy.nodes(':selected').unselectify();
            setTimeout(() => kept.selectify());
        };

        // Dropped into another group or out of all groups, that is saved with the places
        const moved = regroup(topology, plan);
        /** @type {?Dragging} */
        let dragging = null;
        /** @type {(main: cytoscape.NodeSingular, by: string, mouse: cytoscape.Position) => void} */
        const begin = (main, by, mouse) => {
            dragging = { main, by, drag: Drag.begin(cy, main, container, mouse), dragged: false };
            panning(false);
        };
        // Where the mouse let go: Cytoscape reports no drag close to where it was pressed
        /** @param {cytoscape.EventObject} event */
        const end = event => {
            const { main, drag, dragged } = /** @type {Dragging} */ (dragging);
            const shift = event.originalEvent.shiftKey;
            dragging = null;
            if (dragged) {
                drag.move(event.position, shift);
            }

            panning(true);
            const target = drag.end(shift);
            if (dragged && ! moved(main, drag.nodes, target)) {
                save();
                store();
            }
        };

        // Cytoscape moves the marked elements, the drag the rest. Cytoscape lets go of each dragged node, only
        // the first one counts.
        // Not by the corner an element is sized by
        /** @type {(position: cytoscape.Position) => ?cytoscape.NodeSingular} */
        const cornerOf = position => Parts.at(cy, position, ['corner']);
        cy.on('grabon', event => {
            if (cornerOf(event.position) !== event.target) {
                begin(event.target, 'cytoscape', event.position);
            }
        });
        cy.on('drag', event => {
            if (dragging && dragging.main === event.target) {
                dragging.dragged = true;
                dragging.drag.move(event.position, event.originalEvent.shiftKey);
            }
        });
        cy.on('freeon', event => {
            if (dragging?.main === event.target) {
                end(event);
            }
        });

        // A group with something in it is sized by its corner, and an element of a type that can be
        /** @type {?{move: (to: cytoscape.Position) => void, end: (to: cytoscape.Position) => boolean}} */
        let sizing = null;
        cy.on('tapstart', event => {
            const sized = cornerOf(event.position);
            if (sized?.isParent()) {
                sizing = Drag.size(cy, sized, event.position);
                panning(false);
            } else if (sized?.data('sized')) {
                sizing = Resize.begin(cy, sized, event.position);
                panning(false);
            }
        });
        cy.on('tapdrag', event => sizing?.move(event.position));
        cy.on('tapend', event => {
            if (sizing) {
                keepMarked();
                panning(true);
                const sized = sizing.end(event.position);
                sizing = null;
                if (sized) {
                    save();
                    store();
                }
            }
        });

        // The header is above the frame, where Cytoscape knows nothing: the drag moves the group
        cy.on('tapstart', event => {
            const group = Parts.at(cy, event.position, ['header']);
            if (group) {
                begin(group, 'header', event.position);
            }
        });
        cy.on('tapdrag', event => {
            if (dragging?.by === 'header') {
                dragging.dragged = true;
                dragging.drag.move(event.position, event.originalEvent.shiftKey);
            }
        });
        cy.on('tapend', event => {
            if (dragging?.by === 'header') {
                keepMarked();
                end(event);
            }
        });

        return () => dragging !== null || sizing !== null;
    }

    /**
     * Returns a function for a dropped element or group, with those marked along that were in the same group. It
     * puts them into the group it was dropped into, see Drag.begin(). It returns whether it sent that.
     *
     * @param {TopologyApp} topology
     * @param {Plan} plan
     * @returns {(main: cytoscape.NodeSingular, nodes: cytoscape.NodeCollection, target: string|null|undefined)
     *     => boolean}
     */
    function regroup(topology, plan)
    {
        const { container, view, placed, save } = plan;
        const form = /** @type {HTMLFormElement} */ (
            container.parentElement?.querySelector('.topology-edit')
        );
        /** @param {cytoscape.NodeSingular} node */
        const parentOf = node => node.data('parent') ?? null;

        return (main, nodes, target) => {
            if (target === undefined) {
                return false;
            }

            const moved = nodes.filter(node => MOVABLE.test(node.id()) && parentOf(node) === parentOf(main));
            topology.submit(container, form, {
                change: 'move',
                ids: JSON.stringify(moved.map(node => node.id())),
                group: target ? target.slice(GROUP.length) : '',
                view,
                session: container.dataset.session,
                positions: JSON.stringify(placed())
            }, save);

            return true;
        };
    }

    return { moving };
});
