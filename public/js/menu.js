define(function () {

    "use strict";

    /**
     * A menu with buttons of the page, as they are now: an entry of the menu clicks its button. It closes on any
     * click, key or scroll.
     *
     * @param {HTMLElement} container
     * @param {{x: number, y: number}} position In the plan, on the screen
     * @param {HTMLElement[]} buttons A button without text shows its data-label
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
