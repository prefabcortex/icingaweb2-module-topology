/**
 * How a plan looks on this page: its colors, its fonts and the letters of the icon font
 *
 * @typedef {{color: (name: string) => string, text: string, icon: {family: string, weight: string},
 *     glyph: (name: string) => string}} Theme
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

        return {
            color: name => css.getPropertyValue('--topology-' + name).trim(),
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
