define(["./properties"], function (Properties) {

    "use strict";

    /**
     * Marking is selecting. The buttons are enabled by what is marked, the server checks it again, see EditForm.
     * The properties show what is marked.
     *
     * @param {EditMode} editor
     * @param {Plan} plan
     */
    function marking(editor, plan)
    {
        const { container, cy, view, placed, save } = plan;
        const topology = editor.topology;
        const form = /** @type {HTMLFormElement} */ (
            container.parentElement?.querySelector('.topology-edit')
        );
        /** @type {HTMLButtonElement[]} */
        const buttons = Array.from(
            /** @type {HTMLElement} */ (container.closest('.container')).querySelectorAll('.topology-action')
        );
        // In the order of marking, as "element:3"
        /** @type {string[]} */
        const marked = [];
        // A connection with a label is several parts, their ids start with that of the connection
        /** @param {cytoscape.SingularElementArgument} ele */
        const keyOf = ele => ele.id().replace(/:(from|to)$/, '');
        /** @param {string} key */
        const parts = key => ['', ':from', ':to']
            .map(suffix => cy.getElementById(key + suffix))
            .reduce((all, part) => all.union(part));
        /** @param {string} key */
        const parent = key => cy.getElementById(key).data('parent') ?? null;
        /** @param {string} key */
        const ends = key => {
            const edge = cy.getElementById(key);
            return edge.isEdge()
                ? [edge.data('source'), edge.data('target')]
                : [cy.getElementById(key + ':from').data('source'), cy.getElementById(key + ':to').data('target')];
        };
        // Connect is Disconnect for two that are connected already
        const connect = /** @type {HTMLButtonElement} */ (buttons.find(button => button.dataset.action === 'connect'));
        const label = /** @type {ChildNode} */ (
            [...connect.childNodes].find(node => node.nodeType === Node.TEXT_NODE)
        );
        const texts = { connect: label.textContent, disconnect: connect.dataset.disconnect ?? null };
        /** @type {string[]} */
        let between = [];

        const properties = Properties.sidebar(editor, container);
        /** @type {number|undefined} */
        let showing;
        // A box marks several at once, show them as one change
        const show = () => {
            clearTimeout(showing);
            showing = setTimeout(() => {
                editor.remark = [...marked];
                properties(marked);
            });
        };

        // A group is marked by its header, not by the empty room in it. The line that only places a label is not there.
        cy.on('tapselect', '.group, .tile', event => event.target.unselect());
        cy.edges('.layout').unselectify();

        cy.on('select unselect', event => {
            const selected = event.type === 'select';
            const key = keyOf(event.target);
            const index = marked.indexOf(key);
            if (selected && index < 0) {
                marked.push(key);
            } else if (! selected && index >= 0) {
                marked.splice(index, 1);
            }

            parts(key).filter(part => part.selected() !== selected)[selected ? 'select' : 'unselect']();
            const nodes = marked.every(mark => ! mark.startsWith('connection:'));
            between = nodes && marked.length === 2
                ? [...new Set(cy.edges().not('.layout').map(keyOf))]
                    .filter(edge => ends(edge).every(end => marked.includes(end)))
                : [];
            label.textContent = texts[between.length ? 'disconnect' : 'connect'];
            /** @type {Object<string, boolean>} */
            const enabled = {
                connect: marked.length === 2 && nodes,
                group: marked.length > 0 && nodes && new Set(marked.map(parent)).size === 1,
                ungroup: marked.some(mark => mark.startsWith('group:')),
                delete: marked.length > 0
            };
            for (const button of buttons) {
                button.disabled = ! enabled[button.dataset.action ?? ''];
            }

            show();
        });

        for (const button of buttons) {
            button.addEventListener('click', () => {
                // Disconnecting is deleting the connection between the two
                const disconnect = button === connect && between.length > 0;
                topology.submit(container, form, {
                    change: disconnect ? 'delete' : button.dataset.action,
                    ids: JSON.stringify(disconnect ? between : marked),
                    view,
                    session: container.dataset.session,
                    positions: JSON.stringify(placed())
                }, save);
            });
        }

        // What was marked before the change stays marked, e.g. two just connected to group them next
        for (const key of editor.remark) {
            cy.getElementById(key).select();
        }

        show();
    }

    return { marking };
});
