/**
 * What the other scripts use of the Topology below
 *
 * @typedef {Object<string, string|number|undefined>} Fields
 * @typedef {{icinga: IcingaApp, plans: Map<HTMLElement, cytoscape.Core>, shown: Map<HTMLElement, Shown>, editor: ?EditMode,
 *     acting: Set<string>, hovered: ?string, resting: ?Resting, before: ?Before, drawn: (element: Element) => ?cytoscape.Core, forget: () => void,
 *     show: (container: HTMLElement, url: URL) => void,
 *     load: (container: HTMLElement, url: URL) => void,
 *     submit: (container: HTMLElement, form: HTMLFormElement, fields: Fields, save: () => void, url?: URL) => void,
 *     send: (container: HTMLElement, form: HTMLFormElement, fields: Fields) => Promise<void>}} TopologyApp
 */

define([
    "./elements", "./layout", "./style", "./theme", "./text", "./art", "./looks", "./renderer", "./layers", "./image",
    "./collapse", "./pointer", "./shown", "./extension", "./typed"
], function (
    Elements, Layout, Style, Theme, Text, Art, Looks, Renderer, Layers, Image, Collapse, Pointer, Shown, Extension,
    Typed
) {

    "use strict";

    const $ = jQuery;

    cytoscape.use(cytoscapeElk);

    // The parameters of the view, see ViewForm
    const VIEW = ['worst', 'focus', 'highlight', 'lines', 'direction', 'collapse'];

    class Topology extends Icinga.EventListener {
        /**
         * @param {IcingaApp} icinga
         */
        constructor(icinga)
        {
            super(icinga);

            // The drawing of each plan on the page, by its container
            /** @type {Map<HTMLElement, cytoscape.Core>} */
            this.plans = new Map();
            // What the scripts of the extensions know of the plan in each container of Icinga Web, see shown.js
            /** @type {Map<HTMLElement, Shown>} */
            this.shown = new Map();
            // The edit mode, module.js sets it when its scripts are loaded, see editor.js
            /** @type {?EditMode} */
            this.editor = null;
            // The id of what the mouse is on, it stays when Icinga reloads the plan
            /** @type {?string} */
            this.hovered = null;
            // The ids of the elements whose click the server works on, see Act.run()
            /** @type {Set<string>} */
            this.acting = new Set();
            // What has a tooltip, or gets one in a moment, see Tip.watch()
            /** @type {?Resting} */
            this.resting = null;
            // Icinga reloads the plan every 10s, keep the layout and the view
            /** @type {Map<string, {positions: Positions, viewport: Viewport, edit?: string, size: Size}>} */
            this.views = new Map();
            // Where a plan was before a group collapsed or expanded, see Collapse.toggle()
            /** @type {?Before} */
            this.before = null;
            // The edit session of each plan, by its id: the server saves a snapshot at its first change, and only the
            // same session can undo its changes
            /** @type {Map<string|undefined, string>} */
            this.sessions = new Map();

            this.on('click', '.topology-fit', this.onFit, this);
            this.on('click', '.topology-download', this.onDownload, this);
        }

        /**
         * Draws the plan of a container that Icinga has rendered. module.js calls it when the scripts are loaded.
         *
         * @param {HTMLElement} target
         */
        render(target)
        {
            for (const [container, cy] of this.plans) {
                if (! container.isConnected) {
                    cy.destroy();
                    this.plans.delete(container);
                }
            }

            for (const shown of this.shown.keys()) {
                if (! shown.isConnected) {
                    this.shown.delete(shown);
                }
            }

            // A plan that was replaced during a drag never got its end
            delete target.dataset.suspendAutorefresh;

            this.editor?.render(target);
            /** @type {?HTMLElement} */
            const container = target.querySelector(':scope > .content > .topology-plan');
            if (! container) {
                this.shown.delete(target);
                return;
            }

            // A canvas draws with another font while one is not loaded yet, and the sizes would be wrong
            const theme = Theme.read(container);
            /** @type {string[]} */
            const fonts = Theme.fonts(theme);
            const draw = () => {
                // Not twice, if Icinga rendered twice while the scripts or fonts loaded
                if (container.isConnected && ! this.plans.has(container)) {
                    this.draw(container, theme);
                }
            };
            if (fonts.every(font => document.fonts.check(font))) {
                draw();
            } else {
                Promise.all(fonts.map(font => document.fonts.load(font))).then(draw, draw);
            }
        }

        /**
         * The drawing of the plan that is in the same container as an element
         *
         * @param {Element} element
         * @return {?cytoscape.Core}
         */
        drawn(element)
        {
            /** @type {?HTMLElement|undefined} */
            const container = element.closest('.container')?.querySelector('.topology-plan');

            return (container && this.plans.get(container)) ?? null;
        }

        /**
         * Forgets the places this browser knows: only those on the server count, also for what has none there
         */
        forget()
        {
            for (const view of this.views.values()) {
                view.positions = {};
            }
        }

        /**
         * @param {JQuery.TriggeredEvent} event
         */
        onFit(event)
        {
            const cy = event.data.self.drawn(event.currentTarget);
            if (cy) {
                Layout.fit(cy);
            }
        }

        /**
         * @param {JQuery.TriggeredEvent} event
         */
        onDownload(event)
        {
            const self = event.data.self;
            const cy = self.drawn(event.currentTarget);
            if (cy) {
                Image.download(cy).catch(() => {
                    self.icinga.loader.createNotice('error', cy.container()?.dataset.undrawn);
                });
            }
        }

        /**
         * @param {HTMLElement} container
         * @param {Theme} theme
         * @return {cytoscape.Core}
         */
        draw(container, theme = Theme.read(container))
        {
            const { plan, lines, direction, focus, highlight, edit } = container.dataset;
            // The same during one edit mode, a new one each time it starts
            if (edit) {
                const session = this.sessions.get(plan) ?? Date.now().toString(36) + Math.random();
                this.sessions.set(plan, session);
                container.dataset.session = session;
            } else {
                this.sessions.delete(plan);
            }

            const { groups: collapsed, saved: collapsedDefault } = Collapse.state(container);
            // Each direction and each set of collapsed groups has its own places
            /** @param {Iterable<string>} groups */
            const viewOf = groups => [direction, ...[...groups].sort()].join(':');
            const view = viewOf(collapsed);
            const key = plan + '/' + view;
            const saved = this.views.get(key);
            // Places known from this view, else from the plan as saved or with all groups open. Of each the one for
            // everyone wins over the one of this browser.
            const layouts = JSON.parse(/** @type {string} */ (container.dataset.layouts));
            const known = Object.assign({}, ...[viewOf([]), viewOf(collapsedDefault), view].flatMap(other => [
                this.views.get(plan + '/' + other)?.positions,
                JSON.parse(layouts[other] ?? 'null')
            ]));

            // The scripts of the extensions first: they add types and shapes, and may change what is drawn
            Extension.load(JSON.parse(container.dataset.scripts ?? '[]'));
            /** @type {Item[]} */
            const items = JSON.parse(/** @type {string} */ (container.dataset.elements));
            Extension.run('data', items, { id: plan, name: container.dataset.name, edit: Boolean(edit) });
            Typed.prepare(items, known);
            const all = Elements.sum(Elements.split(Elements.rows(items)));
            const elements = Elements.corners(Elements.collapse(all, collapsed), known);
            Looks.apply(elements, theme);
            /** @type {Drawing} */
            const drawing = {
                theme, ruler: Text.ruler(theme), arts: new Map(), edit: Boolean(edit),
                contents: JSON.parse(container.dataset.contents ?? '{}')
            };
            /** @type {Item[]} */
            const drawn = elements.filter((/** @type {Item} */ { data, classes }) => ! data.source
                && classes !== 'corner');
            drawn.forEach((element, index) => {
                drawing.arts.set(element.data.id, Art.create(drawing, element));
                element.data.unique = Renderer.unique(index);
            });

            const cy = cytoscape({
                container,
                elements,
                style: Style.stylesheet(theme.color, lines, direction),
                layout: { name: 'preset', fit: false },
                minZoom: 0.2,
                maxZoom: 3,
                // Marking is selecting, only in the edit mode
                autounselectify: ! edit,
                boxSelectionEnabled: Boolean(edit)
            });
            this.plans.set(container, cy);
            // Elements move in the edit mode only, groups and tiles by their header, see editor.js
            (edit ? cy.nodes('.group, .tile') : cy.nodes()).ungrabify().panify();
            if (Renderer.extend(cy, drawing)) {
                Layers.extend(cy);
            } else {
                this.icinga.logger.error('Topology: Cytoscape has no drawNode() to extend, see renderer.js');
                this.icinga.loader.createNotice('error', container.dataset.undrawn ?? '');
            }

            // Also the corner of a group, once it got one
            const placed = () => Collapse.places(cy).positions;
            const save = () => this.views.set(key, {
                ...Collapse.places(cy), edit, size: { w: cy.width(), h: cy.height() }
            });
            cy.on('dragfree viewport layoutstop', save);

            // Only loaded in the edit mode, see module.js. Before the layout, it saves the places of a new one.
            const editing = edit
                ? /** @type {EditMode} */ (this.editor)
                    .start({ container, cy, view, placed, save })
                : null;

            const tell = () => Shown.update(this, container, cy, items);
            const before = this.before?.plan === plan ? this.before : null;
            this.before = null;
            const nodes = cy.nodes(':childless');
            const positions = Layout.place(nodes, known, Elements.parents(all));
            if (positions) {
                nodes.positions(node => positions[node.id()]);
                if (before) {
                    // The view stays, it may have been anywhere then
                    Collapse.arrive(cy, before, before.viewport);
                } else {
                    cy.viewport(saved?.viewport ?? Layout.fitted(cy));
                    // The tools of the edit mode came or went
                    if (saved && saved.edit !== edit) {
                        Layout.resized(cy, saved.size);
                    }
                }
            } else {
                // ELK knows nothing of the size of a group, its corners are gone after a layout
                cy.remove('.corner');
                cy.layout(Layout.options(cy, direction, () => {
                    if (before) {
                        Collapse.arrive(cy, before, Collapse.places(cy).viewport);
                    }

                    tell();
                })).run();
            }

            // A reload would end a drag
            const refresh = /** @type {HTMLElement} */ (container.closest('.container')).dataset;
            cy.on('tapstart', () => { refresh.suspendAutorefresh = ''; });
            cy.on('tapend', () => { delete refresh.suspendAutorefresh; });

            Looks.animate(cy);
            Pointer.pointer(this, container, cy, { edit, focus, highlight }, editing);
            Extension.run('drawn', cy, container);
            // Without places it waits for the layout, see above
            if (positions) {
                tell();
            }

            return cy;
        }

        /**
         * Shows the plan with another view. In the edit mode, the view is saved for everyone, the URL keeps none of it.
         *
         * @param {HTMLElement} container
         * @param {URL} url
         */
        show(container, url)
        {
            /** @type {?HTMLFormElement} */
            const form = /** @type {HTMLElement} */ (container.parentElement).querySelector('.topology-view');
            if (! form) {
                this.load(container, url);
                return;
            }

            const fields = Object.fromEntries(VIEW.filter(name => url.searchParams.has(name))
                .map(name => [name, url.searchParams.get(name)]));
            VIEW.forEach(name => url.searchParams.delete(name));
            this.submit(container, form, { ...fields, session: container.dataset.session }, () => {}, url);
        }

        /**
         * Sends a hidden form of the edit mode with some fields set, then loads the plan again
         *
         * @param {HTMLElement} container
         * @param {HTMLFormElement} form
         * @param {Fields} fields
         * @param {() => void} save Called if the change was saved
         * @param {URL} url The plan to load then
         */
        submit(container, form, fields, save, url = Collapse.state(container).url)
        {
            this.send(container, form, fields).then(() => {
                save();
                this.load(container, url);
            }, () => {
                // As it is on the server
                this.before = null;
                this.load(container, Collapse.state(container).url);
            });
        }

        /**
         * Sends a hidden form of the edit mode with some fields set, and tells the user if that fails
         *
         * @param {HTMLElement} container
         * @param {HTMLFormElement} form
         * @param {Fields} fields
         * @return {Promise<void>} Rejected if the change was not saved
         */
        send(container, form, fields)
        {
            // A change: undo has to wait for it, then the plan loads again or the editor enables it
            if (fields.session) {
                /** @type {NodeListOf<HTMLButtonElement>|undefined} */
                const steps = container.parentElement?.querySelectorAll('.topology-undo');
                steps?.forEach(button => { button.disabled = true; });
            }

            const data = new FormData(form);
            for (const [name, value] of Object.entries(fields)) {
                data.set(name, String(value));
            }

            return fetch(form.getAttribute('action') ?? '', { method: 'POST', body: data }).then(response => {
                if (! response.ok) {
                    throw new Error(String(response.status));
                }
            }).catch(error => {
                this.icinga.loader.createNotice('error', container.dataset.failed);

                throw error;
            });
        }

        /**
         * @param {HTMLElement} container
         * @param {URL} url
         */
        load(container, url)
        {
            const target = /** @type {HTMLElement} */ (container.closest('.container'));
            this.icinga.loader.loadUrl(url.pathname + url.search, $(target));
        }
    }

    return Topology;
});
