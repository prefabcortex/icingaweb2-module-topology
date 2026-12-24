/**
 * A plan in the edit mode, see Topology.draw()
 *
 * @typedef {{container: HTMLElement, cy: cytoscape.Core, view: string, placed: () => Positions,
 *     save: () => void}} Plan
 */

/**
 * What the other scripts use of the Editor below
 *
 * @typedef {{topology: TopologyApp, remark: string[], start: (plan: Plan) => Editing}} EditMode
 * @typedef {{moving: () => boolean}} Editing What Pointer.pointer() asks: whether something is being dragged or sized
 */

/**
 * A drag that is going on, see Drag.begin()
 *
 * @typedef {{main: cytoscape.NodeSingular, by: string, dragged: boolean, drag: {nodes: cytoscape.NodeCollection,
 *     move: (to: cytoscape.Position, shift: boolean) => void,
 *     end: (shift: boolean) => string|null|undefined}}} Dragging
 */

define([
    "./constants", "./parts", "./layout", "./drag", "./marking"
], function (constants, Parts, Layout, Drag, Marking) {

    "use strict";

    const { GROUP, MOVABLE } = constants;

    // Room between the dots of the grid, in the units of the plan
    const GRID = 20;

    // The action of the button each key presses, see the Editor widget
    /** @type {Object<string, string>} */
    const KEYS = {
        c: 'connect',
        g: 'group',
        u: 'ungroup',
        delete: 'delete',
        backspace: 'delete'
    };

    /**
     * The edit mode: what is dragged moves and may change its group, the places are saved for everyone, and what
     * is marked can be changed. module.js creates it when the edit mode starts.
     */
    class Editor extends Icinga.EventListener {
        /**
         * @param {IcingaApp} icinga
         * @param {TopologyApp} topology
         */
        constructor(icinga, topology)
        {
            super(icinga);

            this.topology = topology;
            // What was marked, it is marked again when the plan is drawn after a change
            /** @type {string[]} */
            this.remark = [];

            this.on('keydown', this.onKey, this);
            this.on('click', '.topology-reset', this.onReset, this);
        }

        /**
         * @param {JQuery.TriggeredEvent} event
         */
        onKey(event)
        {
            /** @type {?HTMLElement} */
            const container = document.querySelector('#col1 > .content > .topology-plan[data-edit]');
            const cy = container && event.data.self.topology.plans.get(container);
            const { key, ctrlKey, metaKey, altKey, target } = event;
            const name = (key ?? '').toLowerCase();
            // Not while typing, and not below a modal
            if (! container || ! cy || altKey || document.querySelector('#modal.active')
                || target.closest('input, select, textarea, [contenteditable]')) {
                return;
            }

            if (ctrlKey || metaKey) {
                if (name !== 'a') {
                    return;
                }

                // Not the lines that only place a label
                cy.elements().not('.layout').select();
            } else if (name === 'escape') {
                cy.$(':selected').unselect();
            } else if (name in KEYS) {
                /** @type {?HTMLElement} */
                const button = /** @type {HTMLElement} */ (container.closest('.container'))
                    .querySelector(`.topology-action[data-action="${KEYS[name]}"]:not(:disabled)`);
                button?.click();
            } else {
                return;
            }

            event.preventDefault();
        }

        /**
         * @param {JQuery.TriggeredEvent} event
         */
        onReset(event)
        {
            const cy = event.data.self.topology.drawn(event.currentTarget);
            // The groups go back to the size of what is in them
            cy?.remove('.corner');
            cy?.layout(Layout.options(cy, cy.container().dataset.direction)).run();
        }

        /**
         * Starts the edit mode of a plan that was drawn
         *
         * @param {Plan} plan
         * @return {Editing}
         */
        start(plan)
        {
            const { container, cy, view, placed, save } = plan;
            const topology = this.topology;

            // The places are saved for everyone
            const form = /** @type {HTMLFormElement} */ (
                container.parentElement?.querySelector('.topology-layout')
            );
            const store = () => {
                topology.send(container, form, { view, positions: JSON.stringify(placed()) }).catch(() => {});
            };
            cy.on('layoutstop', store);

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
            cy.on('grabon', event => begin(event.target, 'cytoscape', event.position));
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

            // A group with something in it is sized by its corner
            /** @type {?{move: (to: cytoscape.Position) => void, end: (to: cytoscape.Position) => boolean}} */
            let sizing = null;
            cy.on('tapstart', event => {
                const group = Parts.at(cy, event.position, ['corner']);
                if (group?.isParent()) {
                    sizing = Drag.size(cy, group, event.position);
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

            // The links that change the view are saved, the one that leaves the edit mode is followed
            const controls = /** @type {HTMLElement} */ (
                container.closest('.container')?.querySelector('.topology-controls')
            );
            controls.addEventListener('click', event => {
                /** @type {?HTMLAnchorElement} */
                const link = /** @type {Element} */ (event.target).closest('a[href]');
                const url = link && new URL(link.href);
                if (url?.searchParams.has('edit')) {
                    event.preventDefault();
                    event.stopPropagation();
                    topology.show(container, url);
                }
            });

            grid(container, cy);
            Marking.marking(this, plan);

            return { moving: () => dragging !== null || sizing !== null };
        }
    }

    /**
     * The dots of the grid move and grow with the view
     *
     * @param {HTMLElement} container
     * @param {cytoscape.Core} cy
     */
    function grid(container, cy)
    {
        const move = () => {
            const size = GRID * cy.zoom();
            const { x, y } = cy.pan();
            container.style.backgroundSize = `${size}px ${size}px`;
            // A dot is in the middle of its cell, one of them is at the origin
            container.style.backgroundPosition = `${x - size / 2}px ${y - size / 2}px`;
        };
        cy.on('viewport', move);
        move();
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
                positions: JSON.stringify(placed())
            }, save);

            return true;
        };
    }

    return Editor;
});
