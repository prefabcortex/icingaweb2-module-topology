define([
    "./layout", "./parts", "./collapse", "./menu", "./tip", "./extension", "./act"
], function (Layout, Parts, Collapse, Menu, Tip, Extension, Act) {

    "use strict";

    const $ = jQuery;

    // How far a click zooms in at most
    const CLICK_ZOOM = 1.5;

    // Icinga's severity of a state not checked yet. Below are up and ok, above are the problems.
    const PENDING = 16;

    /**
     * Something with what it is connected to, a connection with its label and both of its ends
     *
     * @param {cytoscape.NodeSingular|cytoscape.EdgeSingular} target
     */
    function surrounding(target)
    {
        const eles = target.isEdge() ? target.connectedNodes().add(target) : target.closedNeighborhood();

        return eles.add(eles.nodes('.connection').closedNeighborhood());
    }

    /**
     * Whether an element or connection is not fine: its state, or any service of an element
     *
     * @param {cytoscape.SingularElementArgument} ele
     */
    function isProblem(ele)
    {
        return ele.data('severity') > PENDING
            || Object.keys(ele.data('services') ?? {}).some(state => ! ['ok', 'pending'].includes(state));
    }

    /**
     * Whether the column beside the plan shows the URL
     *
     * @param {IcingaApp} icinga
     * @param {string} url
     */
    function isOpen(icinga, url)
    {
        const open = icinga.utils.parseUrl($('#col2').data('icingaUrl') || '');
        const link = icinga.utils.parseUrl(url);

        return open.path === link.path && icinga.utils.arraysEqual(open.params, link.params);
    }

    /**
     * The URL as one of a plan of the module, null if it is none. A plan opens in place of the plan that is shown.
     *
     * @param {IcingaApp} icinga
     * @param {HTMLElement} container
     * @param {string|undefined} url
     * @return {?URL}
     */
    function planUrl(icinga, container, url)
    {
        const shown = icinga.utils.parseUrl($(container).closest('.container').data('icingaUrl') || '');

        return url && icinga.utils.parseUrl(url).path === shown.path ? new URL(url, location.origin) : null;
    }

    /**
     * Closes the column beside the plan
     *
     * @param {IcingaApp} icinga
     * @param {HTMLElement} container
     */
    function close(icinga, container)
    {
        if (! icinga.ui.isOneColLayout() && container.closest('#col1')) {
            icinga.ui.layout1col();
            icinga.history.pushCurrentState();
        }
    }

    /**
     * Zooms to an item: it goes to the middle, close enough to read it with what it is connected to
     *
     * @param {cytoscape.Core} cy
     * @param {cytoscape.NodeSingular|cytoscape.EdgeSingular} target
     */
    function zoomTo(cy, target)
    {
        cy.stop(true);
        // The column beside the plan may have opened or closed just now
        cy.resize();
        const { w, h } = surrounding(target).renderedBoundingBox();
        const fit = cy.zoom() * Math.min(cy.width() / (w + 120), cy.height() / (h + 120));
        const zoom = Math.max(cy.zoom(), Math.min(fit, CLICK_ZOOM));
        const { x1, y1, x2, y2 } = target.boundingBox();
        Layout.move(cy, {
            zoom,
            pan: { x: (cy.width() - zoom * (x1 + x2)) / 2, y: (cy.height() - zoom * (y1 + y2)) / 2 }
        });
    }

    /**
     * Opens a page beside the plan, if it is not open yet
     *
     * @param {IcingaApp} icinga
     * @param {HTMLElement} container
     * @param {string} url
     */
    function openBeside(icinga, container, url)
    {
        if (! isOpen(icinga, url)) {
            icinga.loader.loadUrl(url, icinga.loader.getLinkTargetFor($(container)));
        }
    }

    /**
     * What the mouse does on a plan: a click zooms to an element or marks it in the edit mode, two clicks open it,
     * the right button opens the menu. With highlight, the mouse shows what an element is connected to, and where it
     * rests a tooltip appears, see Tip.watch().
     *
     * The menu has the buttons of the page, the actions the extensions add to what the mouse is on, and on an empty
     * spot those of the plan. In the edit mode it also adds an element where the mouse is.
     *
     * @param {TopologyApp} topology
     * @param {HTMLElement} container
     * @param {cytoscape.Core} cy
     * @param {{edit?: string, focus?: string, highlight?: string}} mode As set at the plan, see TopologyPlan.php
     * @param {?Editing} editing In the edit mode, see editor.js
     */
    function pointer(topology, container, cy, mode, editing)
    {
        const { edit, focus, highlight } = mode;
        const moving = () => editing?.moving() ?? false;
        /** @type {(position: cytoscape.Position) => ?cytoscape.NodeSingular} */
        const header = position => Parts.at(cy, position, ['header']);

        // Faded is all but what is kept, without anything kept nothing. What is marked stays, and what an extension
        // keeps out of it, like a note.
        /** @param {?cytoscape.Collection} keep */
        const fade = keep => {
            cy.batch(() => cy.elements().forEach(ele => {
                ele.toggleClass('faded', keep !== null && ! ele.isParent() && ! keep.has(ele) && ! ele.selected()
                    && ! ele.data('steady'));
            }));
        };
        const problems = focus ? cy.elements().filter(isProblem) : null;
        const hovered = cy.getElementById(topology.hovered ?? '');
        fade(highlight && hovered.nonempty() ? surrounding(hovered) : problems);

        // The plan itself or one of its elements, as Cytoscape gives the target of an event.
        // Cytoscape knows the frames only, but a click on what is drawn around one counts for its element
        /** @param {cytoscape.EventObject} event */
        const at = event => Parts.at(cy, event.position) ?? event.target;

        // Does what a click there does on the server, see act.js. In the edit mode a click marks.
        /** @type {(target: any, position: cytoscape.Position) => boolean} */
        const acted = (target, position) => {
            const act = edit ? null : Act.at(target, position);
            if (act) {
                Act.run(topology, container, target, act);
            }

            return act !== null;
        };

        // The group whose button is there, or the tile: it expands by any spot
        /** @type {(target: any, position: cytoscape.Position) => ?cytoscape.NodeSingular} */
        const toggled = (target, position) => Parts.at(cy, position, ['button'])
            ?? (target !== cy && target.hasClass('tile') && ! (edit && header(position)) ? target : null);

        // onetap is a click that does not start a double click. In the edit mode it marks instead of zooming:
        // Cytoscape marks elements and lines, a group is marked by its header.
        cy.on('onetap', event => {
            const target = at(event);
            // An extension that returns true has done all there is to do
            if (target !== cy && Extension.run('click', { id: target.id(), data: target.data(), edit: Boolean(edit) })
                .includes(true)) {
                return;
            }

            if (acted(target, event.position)) {
                return;
            }

            const group = toggled(target, event.position);
            const above = edit ? Parts.at(cy, event.position, ['above']) : null;
            const marked = edit && (header(event.position) ?? above);
            if (group) {
                Collapse.toggle(topology, container, cy, group.id());
            } else if (marked) {
                const { shiftKey, ctrlKey, metaKey } = event.originalEvent;
                const more = shiftKey || ctrlKey || metaKey;
                /** @type {EditMode} */ (topology.editor).focus = above && ! more ? 'info' : null;
                if (! more) {
                    cy.$(':selected').not(marked).unselect();
                }

                if (more && marked.selected()) {
                    marked.unselect();
                } else {
                    marked.select();
                }
            } else if (target === cy || target.isParent()) {
                close(topology.icinga, container);
            } else if (! edit) {
                const plan = planUrl(topology.icinga, container, target.data('url'));
                if (plan) {
                    topology.load(container, plan);
                } else {
                    zoomTo(cy, target);
                }
            }
        });

        // The right mouse button opens the menu. In the edit mode, it first marks what it is on, if that is not
        // marked yet, and the menu has the buttons for what is marked.
        const page = /** @type {HTMLElement} */ (container.closest('.container'));
        /** @type {(selector: string) => HTMLElement[]} */
        const buttons = selector => Array.from(page.querySelectorAll(selector));
        container.addEventListener('contextmenu', event => event.preventDefault());
        // A page of Icinga Web opens beside the plan, any other in a new tab, see Action.php
        /** @type {(actions?: ActionData[]) => MenuEntry[]} */
        const actions = (all = []) => all.map(({ label, url, icon }) => ({
            label,
            icon,
            run: () => {
                if (/^https?:\/\//i.test(url)) {
                    window.open(url, '_blank', 'noopener');
                } else {
                    topology.icinga.loader.loadUrl(url, topology.icinga.loader.getLinkTargetFor($(container)));
                }
            }
        }));
        cy.on('cxttap', event => {
            const target = at(event);
            const node = edit
                ? header(event.position)
                    ?? (target !== cy && ! target.isParent() && ! target.hasClass('tile') ? target : null)
                : null;
            if (node && ! node.selected()) {
                cy.$(':selected').unselect();
                node.select();
            }

            const position = { ...event.position };
            // Nothing there but the plan, or the inside of a group
            const empty = target === cy || (target.isParent() && ! header(position));
            /** @type {MenuEntry[]} */
            const tools = edit && empty ? buttons('.topology-tool').map(tool => ({
                label: tool.dataset.here ?? '',
                icon: [...tool.querySelector('i')?.classList ?? []].find(name => name.startsWith('fa-'))?.slice(3),
                run: () => editing?.add({ type: tool.dataset.type }, position)
            })) : [];
            Menu.open(container, event.renderedPosition, [
                ...(node ? buttons('.topology-action') : []),
                ...actions(target === cy ? [] : target.data('actions')),
                ...tools,
                ...actions(empty ? JSON.parse(container.dataset.actions ?? '[]') : []),
                ...buttons(node ? '.topology-download' : '.topology-download, .topology-fit')
            ]);
        });

        // Cytoscape takes any two quick clicks for a double click, also on two things
        /** @type {cytoscape.Position[]} */
        const taps = [];
        cy.on('tap', event => {
            taps.unshift(event.renderedPosition);
            taps.length = 2;
        });
        cy.on('dbltap', event => {
            const [last, first] = taps;
            if (! first || Math.hypot(last.x - first.x, last.y - first.y) > 10) {
                return;
            }

            const target = at(event);
            // Two quick clicks on a button are one
            if (acted(target, event.position)) {
                return;
            }

            if (target === cy || target.isParent()) {
                Layout.fit(cy);
                return;
            }

            // Two quick clicks on a tile are still meant to expand it
            if (target.hasClass('tile')) {
                Collapse.toggle(topology, container, cy, target.id());
                return;
            }

            if (edit) {
                return;
            }

            const url = target.data('url');
            // Nothing to open: like a single click
            if (! url) {
                zoomTo(cy, target);
                return;
            }

            const plan = planUrl(topology.icinga, container, url);
            if (plan) {
                topology.load(container, plan);
                return;
            }

            if (isOpen(topology.icinga, url)) {
                close(topology.icinga, container);
                return;
            }

            openBeside(topology.icinga, container, url);
            zoomTo(cy, target);
        });

        cy.on('mousemove', event => {
            // Nothing is shown during a drag
            if (moving() || cy.nodes(':grabbed').nonempty()) {
                return;
            }

            const target = at(event);
            const id = target !== cy && target.data('url') ? target.id() : null;
            const position = event.position;
            const markable = edit && target !== cy && ! target.isParent();
            const cursor = edit && header(position) ? 'move' : '';
            container.style.cursor = id || markable || toggled(target, position) || (! edit && Act.at(target, position))
                ? 'pointer'
                : (edit && Parts.at(cy, position, ['corner']) ? 'nwse-resize' : cursor);
            if (id !== topology.hovered) {
                topology.hovered = id;
                if (highlight) {
                    fade(id ? surrounding(target) : problems);
                }
            }
        });
        cy.on('mouseout', event => {
            if (event.target === cy && topology.hovered) {
                topology.hovered = null;
                fade(problems);
            }
        });
        Tip.watch(topology, container, cy, at);
    }

    return { planUrl, close, zoomTo, openBeside, pointer };
});
