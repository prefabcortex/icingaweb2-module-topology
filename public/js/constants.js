define(function () {

    "use strict";

    return {
        // How the ids of groups start, see GroupNode
        GROUP: 'group:',

        // Room inside a group around what is in it
        GROUP_PADDING: 30,

        // The id of a group with this is the corner it is sized to, see Drag.size()
        CORNER: ':corner',

        // What a dragged host of the list carries
        HOST: 'topology/host',

        // The states that are a problem, the worst first
        PROBLEMS: ['down', 'critical', 'unreachable', 'unknown', 'warning'],

        // What can be put into a group: elements and groups
        MOVABLE: /^(element|group):/
    };
});
