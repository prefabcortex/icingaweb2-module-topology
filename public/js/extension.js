/**
 * What can be hooked into, see TopologyExtension in extension.d.ts
 *
 * @typedef {'data'|'drawn'|'click'|'button'|'change'} HookName
 */

define(["./shapes"], function (SHAPES) {

    "use strict";

    // The scripts of the extensions add to the plans through this, see extension.d.ts for what they get. The
    // script of an extension defines a function that is called with it once.

    // Raised when something an extension uses changes or goes. What is added does not raise it.
    const VERSION = 1;

    const NAME = /^[a-z0-9]{1,30}$/;

    // The shapes of Cytoscape that the lines of a shape can end at
    const LINES = [
        'rectangle', 'round-rectangle', 'ellipse', 'diamond', 'round-diamond', 'hexagon', 'round-hexagon',
        'triangle', 'round-triangle', 'pentagon', 'round-pentagon', 'octagon', 'round-octagon', 'barrel', 'rhomboid'
    ];

    /** @type {Map<string, TopologyElementType>} */
    const types = new Map();

    /** @type {{module: string, layer: TopologyLayer}[]} */
    const layers = [];

    /** @type {Record<HookName, ((...args: any[]) => unknown)[]>} */
    const hooks = { data: [], drawn: [], click: [], button: [], change: [] };

    // The scripts that were asked, each is called once
    /** @type {Set<string>} */
    const loaded = new Set();

    // What failed and was reported, each once: a plan is drawn again and again
    /** @type {Set<string>} */
    const reported = new Set();

    /**
     * Reports that something of an extension failed, the plan goes on without it
     *
     * @param {string} what
     * @param {unknown} error
     */
    function report(what, error)
    {
        if (! reported.has(what)) {
            reported.add(what);
            console.error(`Topology: ${what} failed`, error);
        }
    }

    /**
     * Calls something of an extension
     *
     * @template T
     * @param {string} what For the report if it throws
     * @param {() => T} call
     * @return {T|undefined} Nothing if it throws
     */
    function attempt(what, call)
    {
        try {
            return call();
        } catch (error) {
            report(what, error);

            return undefined;
        }
    }

    /**
     * @param {string} module
     * @return {TopologyExtension}
     */
    function api(module)
    {
        /** @type {(name: string, given: unknown) => string} */
        const named = (name, given) => {
            if (! NAME.test(name) || typeof given !== 'object' || given === null) {
                throw new TypeError(`"${name}" needs a name of lower case letters and digits, and an object`);
            }

            return `${module}-${name}`;
        };

        return {
            version: VERSION,
            type(name, added) {
                const full = named(name, added);
                if (typeof added.size !== 'function' || typeof added.paint !== 'function') {
                    throw new TypeError(`The type "${name}" needs size() and paint()`);
                }

                types.set(full, added);
            },
            shape(name, shape) {
                const full = named(name, shape);
                if (typeof shape.outline !== 'function') {
                    throw new TypeError(`The shape "${name}" needs outline()`);
                }

                const { size, outline, paint } = shape;
                /** @type {Shape['size']} */
                const box = (width, height) => ({ width: Math.max(170, width + 20), height: Math.max(60, height + 20) });
                /** @type {Shape} */
                const added = {
                    lines: LINES.includes(shape.lines ?? '') ? /** @type {string} */ (shape.lines) : 'round-rectangle',
                    size: (width, height) => {
                        const sized = size && attempt(`The shape ${full}`, () => size(width, height));

                        return sized && sized.width > 0 && sized.height > 0 ? sized : box(width, height);
                    },
                    // Without it the element is a box
                    outline: (width, height) => {
                        const path = attempt(`The shape ${full}`, () => {
                            const drawn = outline(width, height);
                            // Throws if it is no path
                            new Path2D(drawn);

                            return drawn;
                        });

                        return typeof path === 'string' ? path : `M0 0H${width}V${height}H0Z`;
                    },
                    // What it has inside, left out if it throws
                    paint: typeof paint !== 'function' ? undefined : (ctx, width, height, tools, color) => {
                        attempt(`The shape ${full}`, () => paint(ctx, width, height, tools, color));
                    }
                };
                SHAPES[full] = added;
            },
            layer(layer) {
                if (typeof layer?.paint !== 'function') {
                    throw new TypeError('A layer needs paint()');
                }

                layers.push({ module, layer });
            },
            on(name, hook) {
                if (! (name in hooks) || typeof hook !== 'function') {
                    throw new TypeError(`"${name}" is nothing to hook into`);
                }

                // Each knows only its own buttons, by the names it gave them
                const call = /** @type {(...args: any[]) => unknown} */ (hook);
                /** @type {Object<string, (...args: any[]) => unknown>} */
                const own = {
                    button: (button, on, planFor) => button.startsWith(`${module}-`)
                        && call(button.slice(module.length + 1), on, planFor(module)),
                    change: (changes, added, planFor) => call(changes, planFor(module), added)
                };
                hooks[name].push(own[name] ?? call);
            }
        };
    }

    /**
     * Runs the scripts of the extensions that have not run yet
     *
     * @param {string[]} names As require() knows them, like "topologygauges/gauges"
     */
    function load(names)
    {
        for (const name of names.filter(script => ! loaded.has(script))) {
            loaded.add(name);
            // Not require() as it is: TypeScript would take this file for a module of Node.js
            attempt(`The script ${name}`, () => window.require(name)(api(name.split('/')[0])));
        }
    }

    /**
     * Calls the hooks of a name. One that throws is left out.
     *
     * @param {HookName} name
     * @param {...unknown} args
     * @return {unknown[]} What they returned
     */
    function run(name, ...args)
    {
        return hooks[name].map((hook, index) => attempt(`The hook ${name} ${index}`, () => hook(...args)));
    }

    /**
     * @param {string|undefined} name
     * @return {TopologyElementType|undefined}
     */
    function type(name)
    {
        return types.get(name ?? '');
    }

    return { VERSION, load, run, type, layers, attempt };
});
