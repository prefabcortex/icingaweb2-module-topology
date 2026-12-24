// The interface for the scripts of extensions, version 1, see doc/04-Extending.md. An extension that checks its
// scripts with TypeScript includes this file. Not sent to the browser.

/** What the script of an extension is called with */
interface TopologyExtension {
    /** The version of this interface. It is raised when something an extension uses changes or goes. */
    version: number;
    /** Adds how a type is drawn. The name is the one of ElementType.php, without the module. */
    type(name: string, type: TopologyElementType): void;
    /** Adds a shape. The name is the one of ExtensionHook::shapes(), without the module. */
    shape(name: string, shape: TopologyShape): void;
    /** Before a plan is drawn, each time: the items can be changed */
    on(name: 'data', hook: (items: TopologyItem[], plan: { id: string, name: string, edit: boolean }) => void): void;
    /** After a plan was drawn. cy is the drawing of Cytoscape, which is not part of this interface. */
    on(name: 'drawn', hook: (cy: unknown, container: HTMLElement) => void): void;
    /** A click on an item. If the hook returns true, the plan does nothing more with the click. */
    on(name: 'click', hook: (clicked: { id: string, data: TopologyItem['data'], edit: boolean }) => boolean | void): void;
}

/** An element of a type of an extension, as its script sees it */
interface TopologyElement {
    /** Like "element:12" */
    id: string;
    label: string;
    /** What the extension gave Item::content() on the server */
    content: Record<string, unknown>;
    /** Like "up" or "critical", if it has a host */
    state?: string;
    /** As the user sized it, if its type is resizable and the user did */
    width?: number;
    height?: number;
}

/** A type of element, see ElementType.php. If size() or paint() throws, the element is a box with its label. */
interface TopologyElementType {
    /** Called once each time the plan is drawn, and while the user sizes the element */
    size(element: TopologyElement, tools: TopologyTools): { width: number, height: number };
    /**
     * Paints the element into its box. x and y of the box are 0. Called again when the plan zooms. What it
     * paints is also in the picture of the plan, so it draws nothing that is not the element.
     */
    paint(
        ctx: CanvasRenderingContext2D,
        box: { x: number, y: number, w: number, h: number },
        element: TopologyElement,
        tools: TopologyTools
    ): void;
}

/** How a text is drawn. size: 11 by default. icon: it is a letter of Font Awesome, see TopologyTools.icon(). */
interface TopologyTextStyle {
    size?: number;
    bold?: boolean;
    icon?: boolean;
    /** A color of the theme or of a look, see TopologyTools.color(), or any color of CSS */
    color?: string;
    align?: CanvasTextAlign;
}

/** What a script draws with, so it looks like the rest of the plan in each theme and mode */
interface TopologyTools {
    /** Whether the plan is light on dark */
    dark: boolean;
    /**
     * A color of the theme by its name: "text", "text-light", "body", "element", "group", "line", "select", the
     * states "ok", "warning", "critical", "unknown", "pending", "up", "down", "unreachable", each also with
     * "-handled" at its end for the paler one, one of a look: "green", "yellow", "red", "purple", "blue", "gray",
     * or "track" for the empty part of a bar or a dial. Any other color of CSS is given back as it is.
     */
    color(name: string): string;
    /** The font for a canvas */
    font(style?: TopologyTextStyle): string;
    /** How wide a text is */
    width(text: string, style?: TopologyTextStyle): number;
    /** How high a line of text of a size is */
    lineHeight(size?: number): number;
    /** The lines of a text that is no wider than the width, a word that is too long is broken */
    wrap(text: string, width: number, style?: TopologyTextStyle): string[];
    /** The text itself if it is no wider than the width, else as much of it as fits, with "…" at its end */
    fit(text: string, width: number, style?: TopologyTextStyle): string;
    /** Draws one line of text. x: where it starts, or its middle or end by the align. y: the top of the line. */
    text(ctx: CanvasRenderingContext2D, text: string, x: number, y: number, style?: TopologyTextStyle): void;
    /** The letter of an icon of Font Awesome by its name, empty if there is none. Draw it as text with icon set. */
    icon(name: string): string;
    /** A rectangle with round corners */
    round(w: number, h: number, r: number): Path2D;
    /**
     * Draws a part of a circle as a line: of a dial or a ring. The angles are in radians, from 3 o'clock and
     * clockwise, so Math.PI to 2 * Math.PI is the upper half. width: 6 by default. cap: "round" by default.
     */
    arc(
        ctx: CanvasRenderingContext2D, x: number, y: number, radius: number, from: number, to: number,
        style?: { color?: string, width?: number, cap?: CanvasLineCap }
    ): void;
    /**
     * Draws a bar that is filled from the left by a part of 0 to 1. track: the color of the empty bar, "track"
     * by default. radius: of its corners, half its height by default.
     */
    bar(
        ctx: CanvasRenderingContext2D, x: number, y: number, w: number, h: number, part: number,
        style?: { color?: string, track?: string, radius?: number }
    ): void;
    /**
     * Draws a short text, like a number, in a box of the color of a state. x and y: its top left corner. It is 16
     * high, its width is given back. Without a canvas it only measures.
     */
    badge(ctx: CanvasRenderingContext2D | null, text: string, x: number, y: number, state: string): number;
}

/** A shape of an element, see ExtensionHook::shapes() */
interface TopologyShape {
    /** The shape of Cytoscape that lines end at, like "ellipse" or "hexagon", "round-rectangle" by default */
    lines?: string;
    /** The size of the element for a label of a width and height, and how far the label is off its middle */
    size?(width: number, height: number): { width: number, height: number, shift?: { x: number, y: number } };
    /** The outline for a size, as a path of SVG from 0 0 */
    outline(width: number, height: number): string;
    /**
     * Paints what the shape has inside its outline, like the arrows of a router, over the fill and below the
     * label. From 0 0 to the size. color: the color of the outline, that of the state.
     */
    paint?(ctx: CanvasRenderingContext2D, width: number, height: number, tools: TopologyTools, color: string): void;
}

/** An item of a plan as the server sends it, see the classes in library/Topology/Graph */
interface TopologyItem {
    data: { id: string, [name: string]: any };
    classes?: string;
}
