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

    /**
     * Folds a section of the tools, or unfolds it
     *
     * @param {HTMLElement} section
     * @param {boolean} folded
     */
    function fold(section, folded)
    {
        section.classList.toggle('folded', folded);
        section.querySelector('h3 button')?.setAttribute('aria-expanded', String(! folded));
    }

    /**
     * The heading of a section was clicked: the section folds or unfolds. The editor keeps that for the edit mode,
     * the tools are new after each change.
     *
     * @param {JQuery.TriggeredEvent} event
     */
    function toggle(event)
    {
        /** @type {HTMLElement} */
        const section = event.currentTarget.closest('.topology-section');
        const { folded, topology } = event.data.self;
        const now = ! section.classList.contains('folded');
        fold(section, now);
        /** @type {Set<string>|undefined} */
        const names = folded.get(topology.drawn(section)?.container()?.dataset.session);
        names?.[now ? 'add' : 'delete'](section.dataset.section ?? '');
    }

    /**
     * Folds the sections beside a plan as they were before it was drawn again. When the edit mode starts they are
     * as the server sent them, see Tools.php.
     *
     * @param {HTMLElement} container Of the plan
     * @param {Map<string|undefined, Set<string>>} folded The names of the folded sections, by edit session
     */
    function restore(container, folded)
    {
        /** @type {HTMLElement[]} */
        const sections = Array.from(container.parentElement?.querySelectorAll('.topology-section') ?? []);
        const { session } = container.dataset;
        const names = folded.get(session);
        if (names) {
            sections.forEach(section => fold(section, names.has(section.dataset.section ?? '')));
        } else {
            folded.set(session, new Set(
                sections.filter(section => section.classList.contains('folded'))
                    .map(section => section.dataset.section ?? '')
            ));
        }
    }

    return { widen, toggle, restore };
});
