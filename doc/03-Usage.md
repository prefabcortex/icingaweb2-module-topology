# Usage

Open Topology in the menu. Each plan is a tab, the `+` tab adds one. A tab has the number of the unhandled problems of
its plan, red for critical and down, yellow for warning, unknown and unreachable: its hosts and their services.

Click an element to zoom to it, double click it to open its host or service. A double click on an empty spot fits
the plan into the view. The button in the header of a group collapses it to a tile in the worst state of what is in
it, a click on the tile expands it again. The plan loads again every 10 seconds.

Rest the mouse on an element, a connection or a collapsed group for a tooltip: the state in words, since when, the
output of the check, and which services have a problem. Everyone sees only what they may see in Icinga DB Web.

The buttons on top change the view: worst state, focus on problems, highlight, line style, direction and collapsed
groups. They only change the URL.

The download button saves the whole plan as a PNG image, named like the plan. The image always has all of the plan
at its full size, however far you zoomed in or out. The right mouse button opens a menu with it too.
