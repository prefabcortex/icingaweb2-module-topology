/**
 * Measures text as the canvas draws it, see Text.ruler()
 *
 * @typedef {{size: number, bold?: boolean, icon?: boolean}} TextStyle
 * @typedef {{font: (style: TextStyle) => string, width: (text: string, style: TextStyle) => number,
 *     baseline: (size: number) => number}} Ruler
 */

define(function () {

    "use strict";

    // The height of a line of text, in its font size
    const LINE = 1.4;

    // Each letter is where the font says, at any zoom: text is as wide as measured
    /** @type {CanvasTextRendering} */
    const RENDERING = 'geometricPrecision';

    const context = /** @type {CanvasRenderingContext2D} */ (document.createElement('canvas').getContext('2d'));
    context.textRendering = RENDERING;

    /**
     * @param {Theme} theme
     * @return {Ruler}
     */
    function ruler(theme)
    {
        /** @param {TextStyle} style */
        const font = ({ size, bold, icon }) => (icon
            ? `${theme.icon.weight} ${size}px ${theme.icon.family}`
            : `${bold ? 700 : 400} ${size}px ${theme.text}`);

        return {
            font,
            width: (text, style) => {
                context.font = font(style);

                return context.measureText(text).width;
            },
            // Where text of the size stands, below the top of its line
            baseline: size => {
                context.font = font({ size });
                const { fontBoundingBoxAscent: ascent, fontBoundingBoxDescent: descent } = context.measureText('x');

                return (size * LINE - ascent - descent) / 2 + ascent;
            }
        };
    }

    return { LINE, RENDERING, ruler };
});
