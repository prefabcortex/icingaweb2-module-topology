/**
 * Where a plan was before a group collapsed or expanded, see Collapse.toggle()
 *
 * @typedef {{zoom: number, pan: cytoscape.Position}} Viewport
 * @typedef {{plan?: string, origin: cytoscape.Position, positions: Positions, viewport: Viewport}} Before
 */

define(["./constants"], function (constants) {

    "use strict";

    const { GROUP, SIZE } = constants;
    const $ = jQuery;

    // How long a group takes to collapse or expand, in ms
    const TRANSITION = 400;

    /**
     * The URL of the plan, its collapsed groups and those it has as saved
     *
     * @param {HTMLElement} container
     * @return {{url: URL, groups: Set<string>, saved: Set<string>}}
     */
    function state(container)
    {
        // Icinga keeps the current URL in jQuery's data, the attribute is that of the first load
        const url = new URL($(container).closest('.container').data('icingaUrl'), location.origin);
        /** @param {string} [ids] */
        const groups = ids => new Set((ids ?? '').split(',').filter(Boolean).map(id => GROUP + id));
        const { collapse, collapseDefault } = container.dataset;

        return { url, groups: groups(collapse), saved: groups(collapseDefault) };
    }

    /**
     * Where the nodes are and where the view is or moves to, see Layout.move(), and how big the elements are that the
     * user sized, see Typed.prepare()
     *
     * @param {cytoscape.Core} cy
     * @return {{positions: Positions, viewport: Viewport}}
     */
    function places(cy)
    {
        return {
            positions: Object.fromEntries([
                ...cy.nodes(':childless').map(node => [node.id(), { ...node.position() }]),
                ...cy.nodes('[size]').map(node => [node.id() + SIZE, { x: node.data('size').w, y: node.data('size').h }])
            ]),
            viewport: cy.scratch('viewport') ?? { zoom: cy.zoom(), pan: { ...cy.pan() } }
        };
    }

    /**
     * What is in the group shrinks into it, then the plan loads and moves on, see arrive()
     *
     * @param {TopologyApp} topology
     * @param {HTMLElement} container
     * @param {cytoscape.Core} cy
     * @param {string} id
     */
    function toggle(topology, container, cy, id)
    {
        const group = cy.getElementById(id);
        const origin = { ...group.position() };
        topology.before = { plan: container.dataset.plan, origin, ...places(cy) };

        const inside = group.descendants(':childless');
        inside.animate({ position: origin }, { duration: TRANSITION / 2, queue: false });
        // A group in it fades with its header and all that is in it
        group.children().animate({ style: { opacity: 0 } }, { duration: TRANSITION / 2, queue: false });

        const { url, groups, saved } = state(container);
        if (! groups.delete(id)) {
            groups.add(id);
        }

        // Only if it differs from the plan, an empty parameter means none
        if (groups.size === saved.size && [...groups].every(other => saved.has(other))) {
            url.searchParams.delete('collapse');
        } else {
            url.searchParams.set('collapse', [...groups].map(other => other.slice(GROUP.length)).join(','));
        }

        setTimeout(() => topology.show(container, url), inside.empty() ? 0 : TRANSITION / 2);
    }

    /**
     * After a group collapsed or expanded, all move from where they were, new ones from the group
     *
     * @param {cytoscape.Core} cy
     * @param {Before} before See toggle()
     * @param {Viewport} viewport Where the view ends
     */
    function arrive(cy, before, viewport)
    {
        const nodes = cy.nodes(':childless');
        const { positions } = places(cy);
        const fresh = nodes.filter(node => ! before.positions[node.id()]);
        // A group of new ones is new, it appears with its header and all that is in it
        const groups = fresh.ancestors().filter(group => group.descendants(':childless').every(
            node => fresh.contains(node)
        ));
        const appearing = fresh.union(groups).nodes().filter(node => ! groups.contains(node.parent()));

        cy.viewport(before.viewport);
        nodes.positions(node => before.positions[node.id()] ?? before.origin);
        nodes.layout({ name: 'preset', positions, fit: false, animate: true, animationDuration: TRANSITION }).run();
        cy.animate(viewport, { duration: TRANSITION });
        appearing.style('opacity', 0).animate({ style: { opacity: 1 } }, {
            duration: TRANSITION,
            queue: false,
            // Fading on hover needs it removed
            complete: () => appearing.removeStyle('opacity')
        });
    }

    return { state, places, toggle, arrive };
});
