define(["./parts", "./collapse"], function (Parts, Collapse) {

    "use strict";

    // How long Icinga gets until the plan loads again to show what the click did, in ms
    const DELAY = 1000;

    /**
     * What a click at a point of an element does on the server, null if nothing. Typed.create() has the places.
     *
     * @param {any} target The plan itself or one of its elements
     * @param {cytoscape.Position} point In the plan
     * @return {?ActData}
     */
    function at(target, { x, y })
    {
        /** @type {ActData[]} */
        const acts = target.data('acts') ?? [];

        return acts.find(({ name }) => {
            const place = Parts.box(target, 'act:' + name);

            return place && x >= place.x && x <= place.x + place.w && y >= place.y && y <= place.y + place.h;
        }) ?? null;
    }

    /**
     * Asks if the extension wants that, sends the click, says what happened and loads the plan again. Until then,
     * another click on the element does nothing.
     *
     * @param {TopologyApp} topology
     * @param {HTMLElement} container
     * @param {cytoscape.NodeSingular} target
     * @param {ActData} act
     */
    function run(topology, container, target, { name, confirm })
    {
        const { acting, icinga: { loader } } = topology;
        const id = target.id();
        if (acting.has(id) || (confirm && ! window.confirm(confirm))) {
            return;
        }

        acting.add(id);
        target.addClass('acting');
        const { plan, words } = container.dataset;
        // They stay when Icinga reloads the plan, the container does not
        const page = /** @type {HTMLElement} */ (container.closest('.container'));
        const form = /** @type {HTMLFormElement} */ (container.parentElement?.querySelector('.topology-act'));
        const body = new FormData(form);
        body.set('element', id.split(':')[1]);
        body.set('action', name);

        fetch(form.getAttribute('action') ?? '', { method: 'POST', body })
            .then(response => {
                if (! response.ok) {
                    throw new Error(String(response.status));
                }

                return response.json();
            })
            .then(({ data }) => (data ?? []).forEach((/** @type {{type: string, message: string}} */ notice) => {
                loader.createNotice(notice.type, notice.message);
            }))
            .catch(() => loader.createNotice('error', JSON.parse(words ?? '{}').refused))
            .then(() => setTimeout(() => {
                acting.delete(id);
                /** @type {?HTMLElement} */
                const shown = page.querySelector('.topology-plan');
                // Not if the user went somewhere else, and a reload would end a drag
                if (shown?.dataset.plan === plan && ! shown?.dataset.edit && ! ('suspendAutorefresh' in page.dataset)) {
                    const { url } = Collapse.state(/** @type {HTMLElement} */ (shown));
                    // Like the reload every few seconds, so the view stays
                    loader.loadUrl(url.pathname + url.search, jQuery(page), undefined, undefined, undefined, true);
                }
            }, DELAY));
    }

    return { at, run };
});
