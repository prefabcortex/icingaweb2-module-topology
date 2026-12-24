/**
 * What is known of the plan in a container of Icinga Web. It stays when Icinga loads the plan again.
 * id: of the plan.
 * planFor: the plan for the scripts of a module, always the same object.
 * data: the items as the server sent them, by id.
 * on: the buttons of the extensions that are on.
 * contents: what the extensions gave the plan on the server, by module.
 *
 * @typedef {{id: string, planFor: (module: string) => TopologyPlan, container: HTMLElement, cy: cytoscape.Core,
 *     data: Map<string, ItemData>, items: readonly TopologyPlanItem[], on: string[],
 *     contents: Object<string, TopologyPlan['content']>}} Shown
 */

define([
    "./constants", "./layout", "./pointer", "./extension"
], function (constants, Layout, Pointer, Extension) {

    "use strict";

    /** @type {{PROBLEMS: string[]}} */
    const { PROBLEMS } = constants;

    // What of an item is a change
    /** @type {(keyof TopologyPlanItem)[]} */
    const COMPARED = ['state', 'handled', 'problems', 'worst'];

    /**
     * The items as the scripts of the extensions see them, see TopologyPlanItem in extension.d.ts
     *
     * @param {Map<string, ItemData>} data
     * @return {readonly TopologyPlanItem[]}
     */
    function itemsOf(data)
    {
        // How many problems of each state an item has. The services of a group are those in it already, see
        // Elements.sum()
        /** @type {Map<string|undefined, Object<string, number>>} */
        const counts = new Map([...data.values()].map(({ id, services }) => [id, { ...services }]));
        for (const { id, problems = [] } of data.values()) {
            for (let at = data.get(id); at; at = data.get(at.parent ?? '')) {
                const count = counts.get(at.id) ?? {};
                problems.forEach(state => { count[state] = (count[state] ?? 0) + 1; });
            }
        }

        return Object.freeze([...data.values()].map(({ id, label, state, handled }) => {
            const count = counts.get(id) ?? {};

            return Object.freeze({
                id,
                kind: /** @type {TopologyPlanItem['kind']} */ (id.split(':')[0]),
                label: label?.title ?? '',
                state,
                handled: Boolean(handled),
                problems: PROBLEMS.reduce((sum, name) => sum + Number(count[name] ?? 0), 0),
                worst: PROBLEMS.find(name => count[name]) ?? null
            });
        }));
    }

    /**
     * The plan for the scripts of a module, see TopologyPlan in extension.d.ts
     *
     * @param {IcingaApp} icinga
     * @param {string} module
     * @param {string} id
     * @param {() => ?Shown} current What is shown now, null once the plan is gone
     * @return {TopologyPlan}
     */
    function planOf(icinga, module, id, current)
    {
        // What is drawn for an item: itself, or the tile of the collapsed group it is in
        /** @type {(shown: Shown, item: string) => ?cytoscape.SingularElementArgument} */
        const drawn = ({ cy, data }, item) => {
            for (let next = data.get(item); next; next = data.get(next.parent ?? next.source ?? '')) {
                const target = cy.getElementById(next.id);
                if (target.nonempty()) {
                    return target;
                }
            }

            return null;
        };
        /** @param {string} item */
        const zoomTo = item => {
            const shown = current();
            const target = shown && drawn(shown, item);
            if (target) {
                Pointer.zoomTo(shown.cy, target);
            }
        };

        /** @type {TopologyPlan} */
        const plan = {
            id,
            get items() {
                return current()?.items ?? [];
            },
            get content() {
                return current()?.contents[module] ?? {};
            },
            isOn: name => current()?.on.includes(`${module}-${name}`) ?? false,
            zoomTo,
            fit() {
                const shown = current();
                if (shown) {
                    Layout.fit(shown.cy);
                }
            },
            open(item) {
                const shown = current();
                const url = shown?.data.get(item)?.url;
                // Nothing that would take the place of the plan
                if (shown && url && ! shown.container.dataset.edit && ! icinga.ui.hasOnlyOneColumn()
                    && ! Pointer.planUrl(icinga, shown.container, url)) {
                    Pointer.openBeside(icinga, shown.container, url);
                    zoomTo(item);
                }
            },
            close() {
                const shown = current();
                if (shown) {
                    Pointer.close(icinga, shown.container);
                }
            }
        };

        return Object.freeze(plan);
    }

    /**
     * After a plan was drawn: tells the scripts of the extensions which buttons were switched, which items
     * changed and which are new
     *
     * @param {TopologyApp} topology
     * @param {HTMLElement} container
     * @param {cytoscape.Core} cy
     * @param {Item[]} items
     */
    function update(topology, container, cy, items)
    {
        // Loaded again while it was laid out
        if (cy.destroyed()) {
            return;
        }

        const page = /** @type {HTMLElement} */ (container.closest('.container'));
        const id = container.dataset.plan ?? '';
        const last = topology.shown.get(page);
        const before = last?.id === id ? last : null;
        /** @type {Map<string, TopologyPlan>} */
        const plans = new Map();
        /** @type {Shown['planFor']} */
        const planFor = before?.planFor ?? (module => {
            const plan = plans.get(module) ?? planOf(topology.icinga, module, id, () => {
                const now = topology.shown.get(page);

                return now?.planFor === planFor && now.container.isConnected ? now : null;
            });
            plans.set(module, plan);

            return plan;
        });
        const data = new Map(items.map(item => [item.data.id, item.data]));
        /** @type {Shown} */
        const shown = {
            id, planFor, container, cy, data, items: itemsOf(data), on: JSON.parse(container.dataset.buttons ?? '[]'),
            contents: JSON.parse(container.dataset.contents ?? '{}')
        };
        topology.shown.set(page, shown);

        const was = before?.on ?? [];
        was.filter(name => ! shown.on.includes(name)).forEach(name => Extension.run('button', name, false, planFor));
        shown.on.filter(name => ! was.includes(name)).forEach(name => Extension.run('button', name, true, planFor));

        const old = new Map((before?.items ?? []).map(item => [item.id, item]));
        const changes = shown.items.flatMap(to => {
            const from = old.get(to.id);

            return from && COMPARED.some(key => from[key] !== to[key]) ? [{ from, to }] : [];
        });
        const added = before ? shown.items.filter(item => ! old.has(item.id)) : [];
        if (changes.length > 0 || added.length > 0) {
            Extension.run('change', changes, added, planFor);
        }
    }

    return { update };
});
