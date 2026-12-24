/**
 * A shape of an element, see shapes.js
 *
 * @typedef {{lines: string,
 *     size: (width: number, height: number) => {width: number, height: number, shift?: cytoscape.Position},
 *     outline?: (width: number, height: number) => string,
 *     paint?: (ctx: CanvasRenderingContext2D, width: number, height: number, tools: TopologyTools, color: string) => void
 * }} Shape
 */

define(function () {

    "use strict";

    // How deep the lid of a database or queue is, and how far the boxes of a stack are apart
    const LID = 10;
    const STACKED = 6;

    // How high the wave at the bottom of a document is
    const WAVE = 8;

    // The shapes of an element besides a box: the shape lines end at, and the size of the element for a label of the
    // width and height, and how far the label is off its middle. Those with an outline for that size get it
    // drawn behind the label, see Art.create().
    /** @type {Object<string, Shape>} */
    const SHAPES = {
        junction: {
            lines: 'round-diamond',
            size: (width, height) => ({
                width: 2 * width + 20,
                height: Math.max(2 * height + 10, (2 * width + 20) / 3)
            })
        },
        // Room for the corners of the label
        ellipse: {
            lines: 'ellipse',
            size: (width, height) => ({
                width: Math.max(170, 1.45 * (width + 10)),
                height: Math.max(60, 1.45 * (height + 10))
            })
        },
        hexagon: {
            lines: 'round-hexagon',
            size: (width, height) => ({
                width: Math.max(170, 1.5 * (width + 10)),
                height: Math.max(60, 1.5 * (height + 10))
            })
        },
        // Room for the corners of the label
        diamond: {
            lines: 'diamond',
            size: (width, height) => ({
                width: Math.max(150, 2 * (width + 10)),
                height: Math.max(100, 2 * (height + 10))
            })
        },
        // The label is in the lower middle
        cloud: {
            lines: 'ellipse',
            size: (width, height) => {
                const outer = Math.max(90, (height + 10) / 0.56);

                return { width: Math.max(170, (width + 10) / 0.64), height: outer, shift: { x: 0, y: 0.1 * outer } };
            },
            outline: (width, height) => {
                /** @type {(x: number, y: number) => string} */
                const at = (x, y) => `${x * width} ${y * height}`;
                /** @type {(rx: number, ry: number, x: number, y: number) => string} */
                const bump = (rx, ry, x, y) => `A${at(rx, ry)} 0 0 1 ${at(x, y)}`;

                return `M${at(0.22, 0.95)} ${bump(0.14, 0.25, 0.12, 0.45)} ${bump(0.15, 0.25, 0.38, 0.18)}`
                    + ` ${bump(0.17, 0.28, 0.7, 0.15)} ${bump(0.14, 0.25, 0.9, 0.48)}`
                    + ` ${bump(0.14, 0.25, 0.78, 0.95)} Z`;
            }
        },
        // A cylinder with the front of its lid on top, the label below it
        database: {
            lines: 'round-rectangle',
            size: (width, height) => ({
                width: Math.max(170, width + 20),
                height: Math.max(60, height + 3 * LID + 10),
                shift: { x: 0, y: LID / 2 }
            }),
            outline: (width, height) => {
                /** @type {(sweep: number, x: number, y: number) => string} */
                const arc = (sweep, x, y) => `A${width / 2} ${LID} 0 0 ${sweep} ${x} ${y}`;

                return `M0 ${LID} ${arc(1, width, LID)} V${height - LID} ${arc(1, 0, height - LID)} Z`
                    + ` M0 ${LID} ${arc(0, width, LID)}`;
            }
        },
        // A lying cylinder with the front of its lid on the right, the label left of it
        queue: {
            lines: 'round-rectangle',
            size: (width, height) => ({
                width: Math.max(170, width + 3 * LID + 20),
                height: Math.max(60, height + 20),
                shift: { x: -LID / 2, y: 0 }
            }),
            outline: (width, height) => {
                /** @type {(sweep: number, x: number, y: number) => string} */
                const arc = (sweep, x, y) => `A${LID} ${height / 2} 0 0 ${sweep} ${x} ${y}`;

                return `M${LID} 0 H${width - LID} ${arc(1, width - LID, height)} H${LID} ${arc(1, LID, 0)} Z`
                    + ` M${width - LID} 0 ${arc(0, width - LID, height)}`;
            }
        },
        // Three boxes, the front one bottom left with the label, of the others only what is seen
        stack: {
            lines: 'rectangle',
            size: (width, height) => ({
                width: Math.max(170, width + 20 + 2 * STACKED),
                height: Math.max(60, height + 20 + 2 * STACKED),
                shift: { x: -STACKED, y: STACKED }
            }),
            outline: (width, height) => [0, 1, 2].map(behind => {
                const left = behind * STACKED;
                const top = (2 - behind) * STACKED;
                const right = width - (2 - behind) * STACKED;
                const bottom = height - behind * STACKED;

                return behind === 0
                    ? `M0 ${top} H${right} V${bottom} H0 Z`
                    : `M${left} ${top + STACKED} V${top} H${right} V${bottom} H${right - STACKED}`;
            }).join(' ')
        },
        // Flat on top, straight sides, a point at the bottom, the label in the upper part
        shield: {
            lines: 'round-rectangle',
            size: (width, height) => {
                const outer = Math.max(100, (height + 10) / 0.6);

                return { width: Math.max(170, width + 30), height: outer, shift: { x: 0, y: -0.2 * outer } };
            },
            outline: (width, height) => `M0 0 H${width} V${0.55 * height} Q${width} ${0.85 * height}`
                + ` ${width / 2} ${height} Q0 ${0.85 * height} 0 ${0.55 * height} Z`
        },
        // A box with a wave as its bottom edge
        document: {
            lines: 'rectangle',
            size: (width, height) => ({
                width: Math.max(170, width + 20),
                height: Math.max(60, height + 20 + WAVE),
                shift: { x: 0, y: -WAVE / 2 }
            }),
            outline: (width, height) => `M0 0 H${width} V${height - WAVE}`
                + ` Q${0.75 * width} ${height - 2 * WAVE} ${width / 2} ${height - WAVE} T0 ${height - WAVE} Z`
        }
    };

    return SHAPES;
});
