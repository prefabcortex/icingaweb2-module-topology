define(["./art"], function (Art) {

    "use strict";

    // What counts as its element for the mouse. The frame of an element is found by Cytoscape itself.
    const LABELS = ['label', 'above', 'header'];

    /**
     * The element or group that has one of the parts at a point, see Art for their names. If several have, the one
     * drawn last.
     *
     * @param {cytoscape.Core} cy
     * @param {cytoscape.Position} point In the plan, as the position of an event
     * @param {string[]} parts
     * @return {?cytoscape.NodeSingular}
     */
    function at(cy, point, parts = LABELS)
    {
        let found = null;
        cy.nodes().forEach(node => {
            const { x, y } = node.position();
            for (const { boxes } of Art.of(node)) {
                for (const part of parts.map(name => boxes[name])) {
                    if (part && point.x >= x + part.x && point.x <= x + part.x + part.w
                        && point.y >= y + part.y && point.y <= y + part.y + part.h) {
                        found = node;
                    }
                }
            }
        });

        return found;
    }

    /**
     * Where a part of an element or group is in the plan
     *
     * @param {cytoscape.NodeSingular} node
     * @param {string} part
     * @return {?Place}
     */
    function box(node, part)
    {
        const { x, y } = node.position();
        /** @type {Art[]} */
        const arts = Art.of(node);
        const found = arts.map(({ boxes }) => boxes[part]).find(Boolean);

        return found ? { ...found, x: x + found.x, y: y + found.y } : null;
    }

    return { at, box };
});
