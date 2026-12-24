/**
 * What is added to a plan: the element of a host or of a type of an extension, or a group with the hosts of a host group
 *
 * @typedef {{host?: string, type?: string, hostgroup?: string}} Added
 */

define(["./constants"], function (constants) {

    "use strict";

    const { GROUP, HOST } = constants;

    /**
     * A host or tool of the list is dragged: an empty name is an element without host, a tool may have the type of
     * an extension. A host group becomes a group with its hosts.
     *
     * @param {JQuery.TriggeredEvent} event
     */
    function drag(event)
    {
        const transfer = /** @type {DataTransfer} */ (
            /** @type {DragEvent} */ (event.originalEvent).dataTransfer
        );
        transfer.effectAllowed = 'copy';
        const { host, type = '', hostgroup = '' } = event.currentTarget.dataset;
        transfer.setData(HOST, JSON.stringify({ host, type, hostgroup }));
    }

    /**
     * Shows the hosts of the list that have all the words typed and are in the host group chosen
     *
     * @param {Element} list
     * @param {{text: string, group: string}} shown
     */
    function filter(list, { text, group })
    {
        const words = text.toLowerCase().split(/\s+/).filter(Boolean);
        /** @type {NodeListOf<HTMLElement>} */
        const hosts = list.querySelectorAll('[data-search]');
        for (const host of hosts) {
            host.hidden = ! words.every(word => host.dataset.search?.includes(word))
                || (group !== '' && ! JSON.parse(host.dataset.groups ?? '[]').includes(group));
        }

        // All hosts of the chosen host group can be dragged at once
        /** @type {NodeListOf<HTMLElement>} */
        const all = list.querySelectorAll('[data-hostgroup]');
        for (const hostgroup of all) {
            hostgroup.hidden = hostgroup.dataset.hostgroup !== group;
        }
    }

    /**
     * The search or the host group of the list changed. The editor keeps both, the list is new after each change.
     *
     * @param {JQuery.TriggeredEvent} event
     */
    function search(event)
    {
        const list = /** @type {Element} */ (event.target.closest('.topology-hosts'));
        const shown = event.data.self.hosts;
        shown.text = /** @type {HTMLInputElement} */ (list.querySelector('input')).value;
        shown.group = list.querySelector('select')?.value ?? '';
        filter(list, shown);
    }

    /**
     * Gives a new list the search and the host group of the one before
     *
     * @param {Element} list
     * @param {{text: string, group: string}} shown
     */
    function restore(list, shown)
    {
        /** @type {HTMLInputElement} */ (list.querySelector('input')).value = shown.text;
        const choice = list.querySelector('select');
        if (choice) {
            choice.value = shown.group;
        }

        // A group that is gone shows all
        filter(list, { text: shown.text, group: choice?.value ?? '' });
    }

    /**
     * Returns a function that adds an element, or the hosts of a host group as a group, at a point of the plan, in
     * the innermost group at that spot.
     * The others go along, so that a view without layout keeps them where they are.
     *
     * @param {TopologyApp} topology
     * @param {Plan} plan
     * @return {(added: Added, at: cytoscape.Position) => void}
     */
    function adding(topology, plan)
    {
        const { container, cy, view, placed, save } = plan;
        const form = /** @type {HTMLFormElement} */ (
            container.parentElement?.querySelector('.topology-add')
        );

        return ({ host = '', type = '', hostgroup = '' }, { x, y }) => {
            /** @type {cytoscape.NodeCollection} */
            const groups = cy.nodes('.group').filter(node => Math.abs(x - node.position('x')) <= node.outerWidth() / 2
                && Math.abs(y - node.position('y')) <= node.outerHeight() / 2);
            const group = groups.max(node => node.ancestors().length).ele;

            topology.submit(container, form, {
                host,
                type,
                hostgroup,
                group: group ? group.id().slice(GROUP.length) : '',
                view,
                x,
                y,
                session: container.dataset.session,
                positions: JSON.stringify(placed())
            }, save);
        };
    }

    /**
     * A host or tool dropped on the plan becomes an element there
     *
     * @param {Plan} plan
     * @param {ReturnType<typeof adding>} add
     */
    function accept({ container, cy }, add)
    {
        container.addEventListener('dragover', event => {
            if (event.dataTransfer?.types.includes(HOST)) {
                event.preventDefault();
            }
        });
        container.addEventListener('drop', event => {
            const dropped = event.dataTransfer?.getData(HOST);
            if (! dropped) {
                return;
            }

            event.preventDefault();
            const { left, top } = container.getBoundingClientRect();
            const { x: panX, y: panY } = cy.pan();
            add(JSON.parse(dropped), {
                x: (event.clientX - left - panX) / cy.zoom(),
                y: (event.clientY - top - panY) / cy.zoom()
            });
        });
    }

    return { drag, search, restore, adding, accept };
});
