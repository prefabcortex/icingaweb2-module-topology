define(function () {

    "use strict";

    const $ = jQuery;

    // The icon fields of the properties, see Form::iconOptions()
    const ICON = '.topology-properties .suggestion-element[data-topology-icon]';

    /**
     * Shows the icon typed or chosen instead of the magnifier
     *
     * @param {HTMLInputElement} input
     */
    function preview(input)
    {
        const icon = input.closest('.suggestion-element-group')?.querySelector('.suggestion-element-icon > i');
        if (icon) {
            icon.className = 'icon fa';
            icon.classList.add('fa-' + (input.value.replace(/\s/g, '') || 'search'));
        }
    }

    /**
     * Saves the properties when a longer text was changed, like Icinga Web does for the other fields with the class
     * "autosubmit": it does not for a textarea
     *
     * @param {HTMLTextAreaElement} textarea
     */
    function submit(textarea)
    {
        textarea.form?.dispatchEvent(new CustomEvent('submit', {
            cancelable: true,
            bubbles: true,
            detail: { submittedBy: textarea }
        }));
    }

    /**
     * Focuses the field a click asked for, like "info" after a click above an element
     *
     * @param {EditMode} editor
     * @param {HTMLElement} properties
     */
    function focus(editor, properties)
    {
        if (editor.focus) {
            /** @type {?HTMLElement} */
            const field = properties.querySelector(`.term-input[name="${editor.focus}[value]"]`);
            field?.focus();
            editor.focus = null;
        }
    }

    /**
     * The sidebar with the properties beside a plan: of what is marked alone, of the plan if nothing is
     *
     * @param {EditMode} editor
     * @param {HTMLElement} container
     * @return {(marked: string[]) => void} Shows the properties of what is marked, given as "element:3"
     */
    function sidebar(editor, container)
    {
        const urls = JSON.parse(/** @type {string} */ (container.dataset.properties));
        let shown = /** @type {HTMLElement} */ (container.parentElement?.querySelector('.topology-properties'));
        const several = [...shown.childNodes];
        // The properties that saved a change stay as they are while the plan is drawn again
        if (editor.kept && ! editor.kept.isConnected) {
            shown.replaceWith(editor.kept);
            shown = editor.kept;
            shown.scrollTop = editor.scroll;
        } else {
            editor.shown = null;
        }

        editor.kept = null;

        return marked => {
            // A change being saved draws the plan again, then the properties follow the marking. Icinga has no
            // loader anymore while the page is left.
            const saving = editor.icinga.loader?.requests[shown.id];
            if (! editor.icinga.loader || (saving?.autosubmit && saving.state() === 'pending')) {
                return;
            }

            if (marked.length > 1) {
                editor.shown = null;
                editor.focus = null;
                shown.replaceChildren(...several.map(node => node.cloneNode(true)));
                return;
            }

            const [type, id] = marked.length ? marked[0].split(':') : ['plan'];
            const url = new URL(urls[type], location.origin);
            if (id) {
                url.searchParams.set('id', id);
            }

            url.searchParams.set('session', container.dataset.session ?? '');
            if (url.href !== editor.shown) {
                editor.shown = url.href;
                editor.icinga.loader.loadUrl(url.pathname + url.search, $(shown));
            } else {
                focus(editor, shown);
            }
        };
    }

    return { ICON, preview, focus, sidebar, submit };
});
