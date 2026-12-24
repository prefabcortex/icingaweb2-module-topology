define(["./art"], function (Art) {

    "use strict";

    // The least size an element can be dragged to, its script may ask for more
    const LEAST = { w: 60, h: 40 };

    /**
     * Sizing an element of a type by dragging its corner, see ElementType.php. Its top left corner stays where it
     * is. The script of the type gets the size and may give another one, like a note that grows with its text.
     *
     * @param {cytoscape.Core} cy
     * @param {cytoscape.NodeSingular} node
     * @param {cytoscape.Position} mouse Where the mouse was pressed, in the units of the plan
     */
    function begin(cy, node, mouse)
    {
        /** @type {Drawing} */
        const drawing = cy.scratch('drawing');
        const start = { w: node.width(), h: node.height() };
        const corner = { x: node.position('x') - start.w / 2, y: node.position('y') - start.h / 2 };
        // Cytoscape would move it, and what is marked with it
        const held = cy.nodes(':selected').union(node).nodes(':grabbable').ungrabify();
        let moved = false;

        return {
            /**
             * @param {cytoscape.Position} to Where the mouse is now
             */
            move(to)
            {
                const size = {
                    w: Math.max(LEAST.w, Math.round(start.w + to.x - mouse.x)),
                    h: Math.max(LEAST.h, Math.round(start.h + to.y - mouse.y))
                };
                const data = { ...node.data(), size };
                drawing.arts.set(node.id(), Art.create(drawing, { data, classes: 'typed' }));
                node.data({ size, width: data.width, height: data.height });
                node.position({ x: corner.x + data.width / 2, y: corner.y + data.height / 2 });
                moved = true;
            },

            /**
             * @param {cytoscape.Position} to Where the mouse let go
             * @return {boolean} Whether the element was sized
             */
            end(to)
            {
                if (moved) {
                    this.move(to);
                }

                held.grabify();

                return moved;
            }
        };
    }

    return { begin };
});
