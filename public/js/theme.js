/**
 * How a plan looks on this page: its colors, its fonts and the letters of the icon font
 *
 * @typedef {{color: (name: string) => string, mix: (base: string, other: string, part: number) => string,
 *     rgb: (name: string) => number[],
 *     text: string, icon: {family: string, weight: string}, glyph: (name: string) => string}} Theme
 */

define(function () {

    "use strict";

    const SPACES = /\s/g;
    const QUOTED = /^(["']).+\1$/;

    /**
     * Reads the look from the CSS of the page, so each theme and mode of Icinga Web has its own. module.less sets
     * the colors as --topology-<name>.
     *
     * @param {HTMLElement} container
     * @return {Theme}
     */
    function read(container)
    {
        const css = getComputedStyle(container);
        // The icon font knows the letter of an icon by its class, this element is only asked and never shown
        const probe = document.createElement('i');
        probe.style.display = 'none';
        container.append(probe);
        /** @type {Map<string, string>} */
        const glyphs = new Map();
        /** @param {string} name */
        const styled = name => {
            probe.className = 'icon fa';
            probe.classList.add('fa-' + name.replace(SPACES, ''));

            return getComputedStyle(probe, '::before');
        };
        const { fontFamily: family, fontWeight: weight } = styled('server');
        // A color that is given as a value is itself, see mix() below
        /** @param {string} name */
        const color = name => (name.startsWith('#') ? name : css.getPropertyValue('--topology-' + name).trim());

        return {
            color,
            mix: (base, other, part) => mix(color(base), color(other), part),
            rgb: name => rgb(color(name)),
            text: css.fontFamily,
            icon: { family, weight },
            // Empty if the font has no such icon
            glyph: name => {
                let glyph = glyphs.get(name);
                if (glyph === undefined) {
                    const { content } = styled(name);
                    glyph = QUOTED.test(content) ? content.slice(1, -1) : '';
                    glyphs.set(name, glyph);
                }

                return glyph;
            }
        };
    }

    /**
     * Red, green and blue of a color of CSS. A canvas reads every way to write one.
     *
     * @param {string} color
     * @return {number[]}
     */
    function rgb(color)
    {
        const ctx = /** @type {CanvasRenderingContext2D} */ (document.createElement('canvas').getContext('2d'));
        ctx.fillStyle = color;
        ctx.fillRect(0, 0, 1, 1);

        return [...ctx.getImageData(0, 0, 1, 1).data.slice(0, 3)];
    }

    /**
     * A color between two others, as #rrggbb
     *
     * @param {string} base
     * @param {string} other
     * @param {number} part How much of the other one, from 0 to 1
     */
    function mix(base, other, part)
    {
        const to = rgb(other);

        return '#' + rgb(base).map((value, i) => Math.round(value + (to[i] - value) * part)
            .toString(16).padStart(2, '0')).join('');
    }

    /**
     * The fonts a plan is drawn with. A canvas draws with another font while one of them is not loaded yet.
     *
     * @param {Theme} theme
     * @return {string[]}
     */
    function fonts(theme)
    {
        return [`400 11px ${theme.text}`, `700 13px ${theme.text}`, `${theme.icon.weight} 13px ${theme.icon.family}`];
    }

    return { read, fonts };
});
