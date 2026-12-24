/**
 * What the other scripts use of the Topology below
 *
 * @typedef {{icinga: IcingaApp, plans: Map<HTMLElement, cytoscape.Core>, hovered: ?string, resting: ?Resting,
 *     before: ?Before, drawn: (element: Element) => ?cytoscape.Core,
 *     show: (container: HTMLElement, url: URL) => void}} TopologyApp
 */

define([
    "./elements", "./layout", "./style", "./theme", "./text", "./art", "./renderer", "./image", "./collapse", "./pointer"
], function (Elements, Layout, Style, Theme, Text, Art, Renderer, Image, Collapse, Pointer) {

    "use strict";

    const $ = jQuery;

    cytoscape.use(cytoscapeElk);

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
            // The id of what the mouse is on, it stays when Icinga reloads the plan
            /** @type {?string} */
            this.hovered = null;
            // What has a tooltip, or gets one in a moment, see Tip.watch()
            /** @type {?Resting} */
            this.resting = null;
            // Icinga reloads the plan every 10s, keep the layout and the view
            /** @type {Map<string, {positions: Positions, viewport: Viewport}>} */
            this.views = new Map();
            // Where a plan was before a group collapsed or expanded, see Collapse.toggle()
            /** @type {?Before} */
            this.before = null;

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

            /** @type {?HTMLElement} */
            const container = target.querySelector(':scope > .content > .topology-plan');
            if (! container) {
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
            const { plan, lines, direction, focus, highlight } = container.dataset;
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

            const all = Elements.sum(Elements.split(JSON.parse(/** @type {string} */ (container.dataset.elements))));
            const elements = Elements.collapse(all, collapsed);
            /** @type {Drawing} */
            const drawing = { theme, ruler: Text.ruler(theme), arts: new Map() };
            /** @type {Item[]} */
            const drawn = elements.filter((/** @type {Item} */ { data }) => ! data.source);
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
                autounselectify: true,
                boxSelectionEnabled: false
            });
            this.plans.set(container, cy);
            cy.nodes().ungrabify().panify();
            if (! Renderer.extend(cy, drawing)) {
                this.icinga.logger.error('Topology: Cytoscape has no drawNode() to extend, see renderer.js');
                this.icinga.loader.createNotice('error', container.dataset.undrawn ?? '');
            }

            cy.on('viewport layoutstop', () => this.views.set(key, Collapse.places(cy)));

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
                }
            } else {
                cy.layout(Layout.options(cy, direction, () => {
                    if (before) {
                        Collapse.arrive(cy, before, Collapse.places(cy).viewport);
                    }
                })).run();
            }

            // A reload would end a drag
            const refresh = /** @type {HTMLElement} */ (container.closest('.container')).dataset;
            cy.on('tapstart', () => { refresh.suspendAutorefresh = ''; });
            cy.on('tapend', () => { delete refresh.suspendAutorefresh; });

            Pointer.pointer(this, container, cy, { focus, highlight });

            return cy;
        }

        /**
         * Shows the plan with another view
         *
         * @param {HTMLElement} container
         * @param {URL} url
         */
        show(container, url)
        {
            const target = /** @type {HTMLElement} */ (container.closest('.container'));
            this.icinga.loader.loadUrl(url.pathname + url.search, $(target));
        }
    }

    return Topology;
});
