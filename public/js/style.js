define(["./constants", "./shapes", "./art", "./looks"], function (constants, SHAPES, Art, Looks) {

    "use strict";

    const { GROUP_PADDING } = constants;

    /**
     * The style of what Cytoscape draws of the plan: the frames, the lines and the colors of the states. The labels
     * and all around the frames are drawn by Renderer.extend().
     *
     * @param {(name: string) => string} color
     * @param {string|undefined} lines
     * @param {string|undefined} direction
     */
    function stylesheet(color, lines, direction)
    {
        const states = ['up', 'ok', 'warning', 'down', 'critical', 'unknown', 'unreachable', 'pending'];
        const handled = ['warning', 'down', 'critical', 'unknown', 'unreachable'];
        /** @type {Object<string, Object<string, string|number>>} */
        const curves = {
            curved: { 'curve-style': 'round-taxi', 'taxi-radius': 30 },
            straight: { 'curve-style': 'straight' },
            angular: { 'curve-style': 'taxi', 'taxi-radius': 0 }
        };

        return [
            { selector: 'node', style: {
                'shape': 'round-rectangle',
                'background-color': color('element'),
                'border-width': 2,
                'border-color': color('line')
            } },
            { selector: 'node[width]', style: {
                'width': 'data(width)',
                'height': 'data(height)'
            } },
            { selector: '.group, .tile', style: {
                // The header has the round corners on top
                'shape': 'bottom-round-rectangle',
                'background-color': color('group'),
                'background-opacity': 0.3,
                'border-style': 'dashed',
                'border-width': 1,
                // The header is part of it
                'bounds-expansion': [Art.HEADER, 0, 0, 0]
            } },
            { selector: '.group', style: {
                'padding': GROUP_PADDING
            } },
            { selector: '.group[minWidth]', style: {
                'min-width': 'data(minWidth)'
            } },
            { selector: 'edge', style: {
                ...curves[lines ?? ''] ?? curves.curved,
                'taxi-direction': direction === 'down' ? 'vertical' : 'horizontal',
                'width': 3,
                'line-color': color('line')
            } },
            // No two look the same, see Renderer.unique()
            { selector: 'node[unique]', style: {
                'shape-polygon-points': 'data(unique)'
            } },
            // What is drawn around an element is part of it and of its group
            { selector: 'node[expand]', style: {
                'bounds-expansion': 'data(expand)'
            } },
            ...states.map(state => ({ selector: `[state = "${state}"]`, style: {
                'border-color': color(state),
                'line-color': color(state)
            } })),
            ...handled.map(state => ({ selector: `[state = "${state}"][?handled]`, style: {
                'border-color': color(state + '-handled'),
                'line-color': color(state + '-handled')
            } })),
            // Beside its ends, a connection goes across the direction of the plan
            { selector: 'edge.beside', style: {
                'taxi-direction': direction === 'down' ? 'horizontal' : 'vertical'
            } },
            { selector: '.virtual', style: {
                'border-style': 'dashed'
            } },
            // An element of a type of an extension that draws all of itself, see ElementType.php
            { selector: '.typed[?bare]', style: {
                'shape': 'rectangle',
                'background-opacity': 0,
                'border-opacity': 0
            } },
            ...Looks.styles(),
            { selector: 'edge.layout', style: {
                'display': 'none'
            } },
            // Not seen, but the group goes around it, see Elements.corner()
            { selector: '.corner', style: {
                'width': 1,
                'height': 1,
                'border-width': 0,
                'visibility': 'hidden',
                'events': 'no'
            } },
            ...Object.entries(SHAPES).map(([name, shape]) => ({ selector: '.' + name, style: {
                'shape': shape.lines
            } })),
            { selector: '.connection', style: {
                'shape': 'rectangle'
            } },
            // Marked. What has its own frame is marked by Paint.paint().
            { selector: 'node:selected', style: {
                'border-color': color('select'),
                'border-width': 3
            } },
            { selector: '.group:selected, .tile:selected', style: {
                'border-style': 'solid',
                'border-width': 2
            } },
            // These have their own frame, see Art.create(). Cytoscape keeps the room for it.
            { selector: ['connection', ...Object.keys(SHAPES).filter(name => SHAPES[name].outline)]
                .map(name => '.' + name).join(', '), style: {
                'background-opacity': 0,
                'border-opacity': 0
            } },
            // While dragging: what it snapped to, and the group it would go into, see drag.js
            { selector: '.snapped', style: {
                'overlay-color': color('select'),
                'overlay-opacity': 0.2,
                'overlay-padding': 6
            } },
            // A group is big, its frame is enough
            { selector: '.group.snapped', style: {
                'overlay-opacity': 0,
                'border-color': color('select'),
                'border-width': 2
            } },
            { selector: '.group.target', style: {
                'border-color': color('select'),
                'border-style': 'solid',
                'border-width': 2
            } },
            { selector: 'edge:selected', style: {
                'line-color': color('select'),
                'width': 5
            } },
            { selector: '.faded', style: {
                'opacity': 0.15
            } },
            ...Looks.faded(),
            // Clicked, until the plan loads again, see Act.run()
            { selector: '.acting', style: {
                'opacity': 0.5
            } },
            { selector: 'node, edge', style: {
                'transition-property': 'opacity',
                'transition-duration': 150
            } }
        ];
    }

    return { stylesheet };
});
