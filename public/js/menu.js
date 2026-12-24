/**
 * An entry of the menu that runs something
 *
 * @typedef {{label: string, icon?: string, run: () => void}} MenuEntry
 */

define(function () {

    "use strict";

    const ICON = /^[a-z0-9-]+$/;

    /**
     * An entry of the menu that is no button of the page
     *
     * @param {MenuEntry} entry
     */
    function item({ label, icon, run })
    {
        const button = document.createElement('button');
        const drawn = document.createElement('i');
        drawn.className = 'icon fa';
        if (icon && ICON.test(icon)) {
            drawn.classList.add('fa-' + icon);
        }

        button.type = 'button';
        button.className = 'topology-menu-item';
        button.append(drawn, label);
        button.addEventListener('click', run);

        return button;
    }

    /**
     * A menu with buttons of the page, as they are now: an entry of the menu clicks its button. Other entries run
     * what they say. It closes on any click, key or scroll.
     *
     * @param {HTMLElement} container
     * @param {{x: number, y: number}} position In the plan, on the screen
     * @param {(HTMLElement|MenuEntry)[]} buttons A button without text shows its data-label
     */
    function open(container, position, buttons)
    {
        const { x, y } = position;
        container.querySelector('.topology-menu')?.remove();
        if (buttons.length === 0) {
            return;
        }

        const menu = document.createElement('div');
        menu.className = 'topology-menu';
        for (const button of buttons) {
            if (! (button instanceof HTMLElement)) {
                menu.append(item(button));
                continue;
            }

            const copy = /** @type {HTMLElement} */ (button.cloneNode(true));
            copy.className = 'topology-menu-item';
            copy.removeAttribute('title');
            copy.append(button.dataset.label ?? '');
            copy.addEventListener('click', () => button.click());
            menu.append(copy);
        }

        const close = new AbortController();
        /** @param {Event} event */
        const end = event => {
            if (event.type !== 'pointerdown' || ! menu.contains(/** @type {Node} */ (event.target))) {
                close.abort();
                menu.remove();
            }
        };
        for (const type of ['pointerdown', 'keydown', 'wheel']) {
            document.addEventListener(type, end, { capture: true, signal: close.signal });
        }

        menu.addEventListener('click', end);
        // Else Cytoscape takes a click on the menu for one on the plan below
        for (const type of ['mousedown', 'touchstart']) {
            menu.addEventListener(type, event => event.stopPropagation());
        }

        container.append(menu);
        menu.style.left = `${Math.max(0, Math.min(x, container.clientWidth - menu.offsetWidth))}px`;
        menu.style.top = `${Math.max(0, Math.min(y, container.clientHeight - menu.offsetHeight))}px`;
    }

    return { open };
});
