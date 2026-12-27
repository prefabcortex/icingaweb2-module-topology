/**
 * A plan in the edit mode, see Topology.draw()
 *
 * @typedef {{container: HTMLElement, cy: cytoscape.Core, view: string, placed: () => Positions,
 *     save: () => void}} Plan
 */

/**
 * What the other scripts use of the Editor below
 *
 * @typedef {{icinga: IcingaApp, topology: TopologyApp, remark: string[], kept: ?HTMLElement, scroll: number,
 *     shown: ?string, focus: ?string, render: (target: HTMLElement) => void,
 *     start: (plan: Plan) => Editing}} EditMode
 * @typedef {{moving: () => boolean, add: (added: Added, at: cytoscape.Position) => void}}
 *     Editing What Pointer.pointer() asks: whether something is being dragged or sized, and adds an element
 */

/**
 * A drag that is going on, see Drag.begin()
 *
 * @typedef {{main: cytoscape.NodeSingular, by: string, dragged: boolean, drag: {nodes: cytoscape.NodeCollection,
 *     move: (to: cytoscape.Position, shift: boolean) => void,
 *     end: (shift: boolean) => string|null|undefined}}} Dragging
 */

define([
    "./constants", "./parts", "./layout", "./drag", "./resize", "./hosts", "./marking", "./properties", "./picker"
], function (constants, Parts, Layout, Drag, Resize, Hosts, Marking, Properties, Picker) {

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

    // What has an undo of its own
    const TYPED = 'input:not([type=checkbox], [type=radio], [type=button], [type=submit]), textarea,'
        + ' [contenteditable]';

    // How much wider a sidebar can be dragged, in pixels
    const SIDEBAR_WIDER = 100;

    // The same for the keys with Ctrl, and Shift
    /** @type {Object<string, string>} */
    const STEPS = { z: 'undo', 'shift+z': 'redo', y: 'redo' };

    /**
     * The edit mode: what is dragged moves and may change its group, the places are saved for everyone, hosts can be
     * dropped onto the plan, and what is marked can be changed. module.js creates it when the edit mode starts.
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
            // The properties while the plan is drawn again after they saved a change, see onProperties()
            /** @type {?HTMLElement} */
            this.kept = null;
            this.scroll = 0;
            // The URL the properties show
            /** @type {?string} */
            this.shown = null;
            // The field the properties focus when they show, like "info" after a click above an element
            /** @type {?string} */
            this.focus = null;
            // The newest step of undo and redo when each edit session started, those up to it are not its own
            /** @type {Map<string|undefined, number>} */
            this.since = new Map();
            // What the list of hosts shows, it is new after each change
            this.hosts = { text: '', group: '' };

            this.on('beforerender', '#main > .container', this.onBeforeRender, this);
            this.on('beforerender', '.topology-properties', this.onProperties, this);
            this.on('rendered', '.topology-properties', this.onPropertiesRendered, this);
            this.on('keydown', this.onKey, this);
            this.on('pointerdown', '.topology-grip', this.onGrip, this);
            this.on('click', '.topology-reset', this.onReset, this);
            this.on('click', '.topology-undo', this.onUndo, this);
            this.on('submit', '#modal form[action*="/topology/plan/snapshots"]', this.onRestore, this);
            this.on('dragstart', '.topology-host', Hosts.drag, this);
            this.on('input', '.topology-hosts input', Hosts.search, this);
            this.on('change', '.topology-hosts select', Hosts.search, this);
            this.on('input focusin', Properties.ICON, this.onIcon, this);
            this.on('change', '.topology-properties textarea.autosubmit', this.onText, this);
        }

        /**
         * A container was rendered, see Topology.render()
         *
         * @param {HTMLElement} target
         */
        render(target)
        {
            target.querySelectorAll(Properties.ICON).forEach(Properties.preview);
            target.querySelectorAll('.topology-hosts').forEach(list => Hosts.restore(list, this.hosts));
            this.pictures(target);
        }

        /**
         * Shows the shapes of the shape field as pictures
         *
         * @param {HTMLElement} target The properties, or what they are in
         */
        pictures(target)
        {
            /** @type {NodeListOf<HTMLSelectElement>} */
            const fields = target.querySelectorAll(Picker.FIELD);
            fields.forEach(select => {
                // The properties are a container of Icinga themselves, the plan is beside them
                const beside = select.closest('.topology-properties')?.parentElement ?? select;
                Picker.add(select, this.topology.drawn(beside)?.scratch('drawing') ?? null);
            });
        }

        /**
         * The properties leave the plan before it is replaced, Properties.sidebar() puts them back
         *
         * @param {JQuery.TriggeredEvent} event
         */
        onBeforeRender(event)
        {
            const self = event.data.self;
            if (event.target !== event.currentTarget) {
                return;
            }

            if (self.kept?.isConnected) {
                self.scroll = self.kept.scrollTop;
                // Not jQuery's remove(), it would drop the data of the properties, like their URL
                self.kept.remove();
            } else {
                self.kept = null;
            }
        }

        /**
         * A change was sent: the plan loads again to show it, the properties stay as they are
         *
         * @param {JQuery.TriggeredEvent} event
         * @param {unknown} content
         * @param {unknown} action
         * @param {unknown} autorefresh
         * @param {unknown} scripted
         * @param {boolean} autoSubmit
         */
        onProperties(event, content, action, autorefresh, scripted, autoSubmit)
        {
            if (autoSubmit) {
                const self = event.data.self;
                const plan = jQuery(event.currentTarget.parentElement).closest('.container');
                self.kept = event.currentTarget;
                self.icinga.loader.loadUrl(plan.data('icingaUrl'), plan);
            }
        }

        /**
         * @param {JQuery.TriggeredEvent} event
         */
        onPropertiesRendered(event)
        {
            Properties.focus(event.data.self, event.currentTarget);
            event.data.self.pictures(event.currentTarget.parentElement ?? event.currentTarget);
        }

        /**
         * Icinga sets the icon only after the field got the focus
         *
         * @param {JQuery.TriggeredEvent} event
         */
        onIcon(event)
        {
            setTimeout(() => Properties.preview(event.currentTarget));
        }

        /**
         * @param {JQuery.TriggeredEvent} event
         */
        onText(event)
        {
            Properties.submit(event.currentTarget);
        }

        /**
         * @param {JQuery.TriggeredEvent} event
         */
        onKey(event)
        {
            /** @type {?HTMLElement} */
            const container = document.querySelector('#col1 > .content > .topology-plan[data-edit]');
            const cy = container && event.data.self.topology.plans.get(container);
            const { key, ctrlKey, metaKey, altKey, shiftKey, target } = event;
            const name = (key ?? '').toLowerCase();
            const step = ctrlKey || metaKey ? STEPS[(shiftKey ? 'shift+' : '') + name] : null;
            // Not while typing, not below a modal, and not for a key pressed elsewhere on the page
            if (! container || ! cy || altKey || document.querySelector('#modal.active')
                || target.closest(step ? TYPED : 'input, select, textarea, [contenteditable]')
                || (target !== document.body && ! target.closest('#col1, #col2'))) {
                return;
            }

            if (step) {
                event.data.self.step(step);
            } else if (ctrlKey || metaKey) {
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
         * Widens the sidebar beside a grip while the grip is dragged. The width is set on the container, which Icinga
         * keeps when the plan is drawn again after a change, so it stays until the page is loaded again.
         *
         * @param {JQuery.TriggeredEvent} event
         */
        onGrip(event)
        {
            /** @type {HTMLElement} */
            const grip = event.currentTarget;
            /** @type {?HTMLElement} */
            const holder = grip.closest('.container');
            if (! holder) {
                return;
            }

            const { topology } = event.data.self;
            const down = /** @type {PointerEvent} */ (event.originalEvent);
            const name = `--topology-${grip.dataset.sidebar}-more`;
            // The properties grow to the left
            const sign = grip.dataset.sidebar === 'tools' ? 1 : -1;
            const start = down.clientX - sign * parseFloat(holder.style.getPropertyValue(name) || '0');
            /** @param {PointerEvent} moved */
            const move = moved => {
                const more = Math.max(0, Math.min(SIDEBAR_WIDER, sign * (moved.clientX - start)));
                holder.style.setProperty(name, `${more}px`);
                // The plan has less room now
                topology.drawn(grip)?.resize();
            };

            // The grip gets the moves, not the plan below the mouse
            grip.setPointerCapture(down.pointerId);
            grip.classList.add('active');
            grip.addEventListener('pointermove', move);
            // However the drag ends: the button is let go, or the browser takes the pointer away
            grip.addEventListener('lostpointercapture', () => {
                grip.removeEventListener('pointermove', move);
                grip.classList.remove('active');
            }, { once: true });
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
            // Unlike opening the plan, this is a change, see store()
            cy?.layout({ ...Layout.options(cy, cy.container().dataset.direction), reset: true }).run();
        }

        /**
         * @param {JQuery.TriggeredEvent} event
         */
        onUndo(event)
        {
            event.data.self.step(event.currentTarget.dataset.action);
        }

        /**
         * A snapshot is restored, then the plan loads again
         *
         * @param {JQuery.TriggeredEvent} event
         */
        onRestore(event)
        {
            event.data.self.topology.forget();
        }

        /**
         * Undo or redo, if its button is enabled
         *
         * @param {string} action
         */
        step(action)
        {
            // A click leaves the field that was typed in, that change is saved and shown first
            const { col1, 'topology-properties': properties } = this.icinga.loader.requests;
            const pending = [properties, col1].find(request => request?.state() === 'pending');
            if (pending) {
                pending.always(() => setTimeout(() => this.step(action)));
                return;
            }

            const button = document.querySelector(`#col1 .topology-undo[data-action="${action}"]:not(:disabled)`);
            const container = button && this.topology.drawn(button)?.container();
            if (! container) {
                return;
            }

            const { session } = container.dataset;
            const form = /** @type {HTMLFormElement} */ (container.parentElement?.querySelector('.topology-step'));
            this.topology.submit(container, form, { step: action, session }, () => this.topology.forget());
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
            const { session } = container.dataset;
            const [undo, redo] = /** @type {HTMLButtonElement[]} */ (['undo', 'redo'].map(
                action => container.parentElement?.querySelector(`.topology-undo[data-action=${action}]`)
            ));
            const newest = [undo, redo].map(button => Number(button.dataset.step));
            const since = this.since.get(session) ?? Math.max(...newest);
            this.since.set(session, since);
            [undo, redo].forEach((button, i) => { button.disabled = newest[i] <= since; });
            /** @param {cytoscape.EventObject} [event] */
            const store = event => {
                // Opening the plan lays it out, that is no change
                const change = event?.type !== 'layoutstop' || event.layout.options.reset;
                topology.send(container, form, {
                    view,
                    positions: JSON.stringify(placed()),
                    ...(change ? { session } : {})
                }).then(() => {
                    if (change) {
                        undo.disabled = false;
                    }
                }, () => {});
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

            // Restoring a snapshot is a change of this edit session too
            const snapshots = /** @type {HTMLAnchorElement} */ (
                container.parentElement?.querySelector('.topology-snapshots')
            );
            const restore = new URL(snapshots.href);
            restore.searchParams.set('session', session ?? '');
            snapshots.href = restore.pathname + restore.search;

            grid(container, cy);
            const add = Hosts.adding(topology, plan);
            Hosts.accept(plan, add);
            Marking.marking(this, plan);

            return { moving: () => dragging !== null || sizing !== null, add };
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
                session: container.dataset.session,
                positions: JSON.stringify(placed())
            }, save);

            return true;
        };
    }

    return Editor;
});
