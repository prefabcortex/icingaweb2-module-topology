define(function () {

    "use strict";

    return {
        // How the ids of groups start, see GroupNode
        GROUP: 'group:',

        // Room inside a group around what is in it
        GROUP_PADDING: 30,

        // The states that are a problem, the worst first
        PROBLEMS: ['down', 'critical', 'unreachable', 'unknown', 'warning']
    };
});
