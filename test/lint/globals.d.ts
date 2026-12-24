// What Icinga Web and the libraries in public/js/vendor provide to the scripts of the module. Cytoscape brings its own
// types, see tsconfig.json.
declare const cytoscapeElk: import('cytoscape').Ext;
declare const Icinga: any;
declare function define(requirements: string[], factory: (...requirements: any[]) => unknown): void;
declare function define(factory: () => unknown): void;
// What require() returns, see define.js of Icinga Web
declare module 'topology/*';
// The script of an extension, see extension.js
interface Window { require(name: string): (topology: TopologyExtension) => void }

// What the scripts use of the Icinga object
interface IcingaApp {
    config: { baseUrl: string };
    logger: { error(message: string): void };
    utils: {
        parseUrl(url: string): { path: string, params: unknown[] },
        arraysEqual(a: unknown[], b: unknown[]): boolean
    };
    ui: { isOneColLayout(): boolean, hasOnlyOneColumn(): boolean, layout1col(): void };
    history: { pushCurrentState(): void };
    loader: {
        requests: Record<string, { autosubmit?: boolean, state(): string, always(run: () => void): unknown } | undefined>,
        loadUrl(
            url: string, target: JQuery, data?: unknown, method?: string, action?: string, autorefresh?: boolean
        ): unknown,
        createNotice(severity: string, message: string): void,
        getLinkTargetFor(element: JQuery): JQuery
    };
}
