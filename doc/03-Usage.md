# Usage

Open Topology in the menu. Each plan is a tab, the `+` tab adds one. A tab has the number of the unhandled problems of
its plan, red for critical and down, yellow for warning, unknown and unreachable: its hosts, their services, and
once each other element with a problem, like a host group or a gauge. The numbers of every plan that is an element of
this one are added, also those of the plans below that, each plan once and without the plans you may not see and what
is only below them.

Click an element to zoom to it, double click it to open its host or service. A double click on an empty spot fits
the plan into the view. The button in the header of a group collapses it to a tile in the worst state of what is in
it, a click on the tile expands it again. The plan loads again every 10 seconds.

Rest the mouse on an element, a connection or a collapsed group for a tooltip: the state in words, since when, the
output of the check, and which services have a problem. Everyone sees only what they may see in Icinga DB Web.

The buttons on top change the view: worst state, focus on problems, highlight, line style, direction and collapsed
groups. Outside the edit mode they only change the URL.

The download button saves the whole plan as a PNG image, named like the plan. The image always has all of the plan
at its full size, however far you zoomed in or out. The right mouse button opens a menu with it too.

With `topology/edit`, the Edit button starts the edit mode, Done leaves it. Each change is saved at once.
If all of the plan was in the view, it still is then. Else the zoom and the middle of the view stay.
It shows a grid, tools on the left and properties on the right. Changes to the view are saved for everyone here.
Drag the inner edge of the tools or of the properties to make them up to 100 pixels wider. The tools have the
sections Marked, Plan, Add and Hosts. A click on a heading folds its section. Plan has Undo, Redo, Reset layout
and Snapshots, it is folded when the edit mode starts.
The plan does not load again by itself while you edit.

* Drag a host from the list onto the plan to add it. Use Add empty element for one without a host. The search
  finds a host by its name or by a host group it is in, the choice below it shows only the hosts of one host group.
* Choose a host group and drag "All hosts as a group" from the top of the list onto the plan: it adds a group
  named like the host group with an element for each of its hosts, up to 50. Hosts that are on the plan already
  are added as well.
* Drag Plan onto the plan to add another plan as an element, and choose which one in its properties. It shows the
  name of that plan and its problems as on its tab, and a click on it opens that plan. So one plan can be the
  overview of the others, like one per site. Who may not see that plan sees an empty box instead.
* Drag Host group onto the plan for one element that stands for many hosts, and choose the host group in its
  properties. It shows how many hosts are in which state, the service problems and up to 10 of the hosts that are
  down, the worst first. Its frame has the color of the worst state. The properties turn the service problems off,
  then they do not color the frame either. A click on it opens the hosts, the right mouse button has the services
  too. Drag its corner to make it wider. Everyone sees the counts of the hosts they may see.
* Drag Note onto the plan to add a sticky note, like who to call or what is planned. Its title, text, color and icon
  are in its properties. Drag its corner to size it, it never gets smaller than its text. Focus on problems does not
  fade it. Everyone who may see the plan sees its notes.
* Drag an element, or a group by its header, to move it. It snaps in line with the others, first with those it is
  connected to, so that the line gets straight. Drop it into another group to move it there. It stays in its own
  group when dropped outside of it, that grows instead.
* Hold Shift while dragging to move it freely: it does not snap, and it leaves its group when dropped outside of it.
* Drag the corner of a group to make it bigger. It gets no smaller than what is in it. Reset layout sizes all
  groups by what is in them again.
* Click to mark, Shift or Ctrl click to mark more, Shift and drag to mark with a box.
* Connect, Group, Ungroup and Delete are the four icons below Marked, they work on what is marked. Rest the mouse
  on one to see its name and key. The right mouse button opens them as a menu. Two things can only be connected
  once, for those Connect becomes Disconnect. A group cannot be connected to what is in it.
* The properties on the right are those of the one marked thing, or of the plan if nothing is marked. Each change is
  saved at once. The icon field suggests Font Awesome icons with a preview.
* The value fields take performance data: `host!service` for all of a service, `host!service!value` for one. Type
  any part of it, they suggest what there is, the services of the element's host first. Pick a suggestion to save it.
* Undo takes back the last change, Redo makes it again, up to 50 changes. Both only work for changes since you
  started the edit mode or loaded the page, and not if someone else changed the plan after you. Creating, copying,
  renaming and deleting a plan cannot be undone.
* Snapshots: before the first change in the edit mode, the plan is saved. The last 10 are kept. Restore saves the
  current state first, so you can go forward again.
* Reset layout drops all positions and lays the plan out again.
* Copy plan and Delete plan are in the properties of the plan. A copy has everything of the plan, except its
  snapshots.

| Key                      | Action                                     |
|--------------------------|--------------------------------------------|
| `C`                      | Connect or disconnect two marked things    |
| `G`                      | Group what is marked, if in the same group |
| `U`                      | Ungroup the marked groups                  |
| `Delete`, `Backspace`    | Delete what is marked                      |
| `Escape`                 | Unmark everything                          |
| `Ctrl+A`                 | Mark everything                            |
| `Ctrl+Z`                 | Undo the last change                       |
| `Ctrl+Shift+Z`, `Ctrl+Y` | Redo it                                    |

Keys work in the edit mode, but not while typing. In a text field `Ctrl+Z` is that of the browser, for the text.

## Limits

A plan is drawn on a canvas. It needs a mouse or a touchpad, a screen reader cannot read it, and the state of an
element is shown by its color. The tooltip names the state in words. For a list of the problems, use Icinga DB Web.
