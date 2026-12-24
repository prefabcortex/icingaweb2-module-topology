// An extension as another module would ship it, see doc/04-Extending.md. The tests draw with it.
define(function () {

    "use strict";

    return function (topology) {
        window.sample = { version: topology.version, painted: [], data: [], drawn: 0, clicks: [], buttons: [], changes: [],
            added: [] };

        // A card that shows its text, as big as the user made it or as its text needs
        topology.type('card', {
            size(element, tools) {
                const width = element.width ?? 120;
                const lines = tools.wrap(String(element.content.text ?? ''), width - 10);

                return { width, height: Math.max(element.height ?? 0, lines.length * tools.lineHeight() + 10) };
            },
            paint(ctx, box, element, tools) {
                window.sample.painted.push({ id: element.id, w: box.w, h: box.h });
                ctx.fillStyle = '#ffee88';
                ctx.fillRect(box.x, box.y, box.w, box.h);
                tools.wrap(String(element.content.text ?? ''), box.w - 10).forEach((line, index) => {
                    tools.text(ctx, line, 5, 5 + index * tools.lineHeight(), { color: '#000000' });
                });
            }
        });

        // Fails where its content says
        topology.type('broken', {
            size(element) {
                if (element.content.fail === 'size') {
                    throw new Error('size fails');
                }

                return element.content.fail === 'garbage' ? { width: 'wide', height: -Infinity } : { width: 100, height: 50 };
            },
            paint(ctx, box, element) {
                if (element.content.fail === 'paint') {
                    throw new Error('paint fails');
                }

                ctx.fillStyle = '#00ff00';
                ctx.fillRect(box.x, box.y, box.w, box.h);
            }
        });

        // A box with its corners cut
        topology.shape('ticket', {
            lines: 'rectangle',
            size: (width, height) => ({ width: Math.max(140, width + 40), height: Math.max(50, height + 20) }),
            outline: (width, height) => `M10 0H${width - 10}L${width} 10V${height - 10}L${width - 10} ${height}H10`
                + `L0 ${height - 10}V10Z`
        });
        topology.shape('bad', { outline: () => { throw new Error('outline fails'); } });

        // A box with a green bar inside along its top, and one whose inside fails
        topology.shape('striped', {
            outline: (width, height) => `M0 0H${width}V${height}H0Z`,
            paint(ctx, width, height, tools, color) {
                window.sample.inside = { width, height, color };
                ctx.fillStyle = '#00ff00';
                ctx.fillRect(4, 4, width - 8, 6);
            }
        });
        topology.shape('stained', {
            outline: (width, height) => `M0 0H${width}V${height}H0Z`,
            paint() {
                throw new Error('inside fails');
            }
        });

        // Draws with the tools for meters: a bar that is half full, half a ring and a badge
        topology.type('meter', {
            size: () => ({ width: 120, height: 80 }),
            paint(ctx, box, element, tools) {
                tools.bar(ctx, 10, 10, 100, 10, Number(element.content.part), { color: '#ff0000', track: '#0000ff' });
                tools.arc(ctx, 60, 70, 30, Math.PI, 2 * Math.PI, { color: '#00ff00', width: 8, cap: 'butt' });
                window.sample.fits = [tools.fit('web01', 60), tools.fit('A name that is too long', 60)]
                    .map(text => [text, tools.width(text) <= 60]);
                window.sample.badge = [tools.badge(null, '7', 95, 60, 'critical'), tools.badge(ctx, '7', 95, 60, 'critical')];
            }
        });

        // Two buttons beside each other, the left half goes, the right half stops
        topology.type('switch', {
            size: () => ({ width: 100, height: 40 }),
            paint(ctx, box, element, tools) {
                ctx.fillStyle = tools.color('blue');
                ctx.fillRect(0, 0, box.w, box.h);
            },
            buttons(element, box) {
                if (element.content.fail) {
                    throw new Error('buttons fails');
                }

                return { go: { ...box, w: 40 }, stop: { ...box, x: 60, w: 40 } };
            }
        });

        // A red box behind the plan where the content says, it fails without a color
        topology.layer({
            area: ({ box }) => box,
            paint(ctx, view, tools) {
                const { box, color } = view.content;
                window.sample.view = view;
                if (box) {
                    ctx.fillStyle = tools.color(color.trim());
                    ctx.fillRect(box.x, box.y, box.w, box.h);
                }
            }
        });

        topology.on('data', (items, plan) => {
            window.sample.data.push({ plan, ids: items.map(item => item.data.id) });
            for (const item of items.filter(({ data }) => data.label?.title === 'renamed by the hook')) {
                item.data.label.title = 'hooked';
            }

            if (items.some(({ data }) => data.label?.title === 'hook throws')) {
                throw new Error('hook fails');
            }
        });
        topology.on('drawn', () => {
            window.sample.drawn++;
        });
        topology.on('click', clicked => {
            window.sample.clicks.push(clicked.id);

            return clicked.data.label?.title === 'mine';
        });

        // While its button is on, the view goes to what gets a problem and back when that is gone
        topology.on('button', (name, on, plan) => {
            window.sample.buttons.push([name, on]);
            window.sample.plan = plan;
        });
        topology.on('change', (changes, plan, added) => {
            window.sample.changes.push(changes);
            window.sample.added.push(added);
            if (changes.some(({ to }) => to.label === 'change throws')) {
                throw new Error('change fails');
            }

            if (plan.isOn('watch')) {
                const problem = plan.items.find(({ problems }) => problems > 0);
                if (problem) {
                    plan.open(problem.id);
                } else {
                    plan.close();
                    plan.fit();
                }
            }
        });
    };
});
