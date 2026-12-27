define([], function () {

    "use strict";

    // How much wider a sidebar can be dragged, in pixels
    const SIDEBAR_WIDER = 100;

    /**
     * Widens the sidebar beside a grip while the grip is dragged. The width is set on the container, which Icinga
     * keeps when the plan is drawn again after a change, so it stays until the page is loaded again.
     *
     * @param {JQuery.TriggeredEvent} event
     */
    function widen(event)
    {
        /** @type {HTMLElement} */
        const grip = event.currentTarget;
        /** @type {?HTMLElement} */
        const holder = grip.closest('.container');
        if (! holder) {
            return;
        }

        const { topology } = event.data.self;
        const down = /** @type {PointerEvent} */ (event.originalEvent);
        const name = `--topology-${grip.dataset.sidebar}-more`;
        // The properties grow to the left
        const sign = grip.dataset.sidebar === 'tools' ? 1 : -1;
        const start = down.clientX - sign * parseFloat(holder.style.getPropertyValue(name) || '0');
        /** @param {PointerEvent} moved */
        const move = moved => {
            const more = Math.max(0, Math.min(SIDEBAR_WIDER, sign * (moved.clientX - start)));
            holder.style.setProperty(name, `${more}px`);
            // The plan has less room now
            topology.drawn(grip)?.resize();
        };

        // The grip gets the moves, not the plan below the mouse
        grip.setPointerCapture(down.pointerId);
        grip.classList.add('active');
        grip.addEventListener('pointermove', move);
        // However the drag ends: the button is let go, or the browser takes the pointer away
        grip.addEventListener('lostpointercapture', () => {
            grip.removeEventListener('pointermove', move);
            grip.classList.remove('active');
        }, { once: true });
        event.preventDefault();
    }

    return { widen };
});
