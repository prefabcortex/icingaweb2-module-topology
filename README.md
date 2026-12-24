# Icinga Web Topology Module

Draw how your hosts and services are connected, with their live state from Icinga DB. You make the plans in the
browser, everyone sees them as tabs.

## Features

* Any number of plans, each one a tab with the number of its unhandled problems, together with those
  of the plans it shows as elements
* Elements with the state of their host, optionally its address, and the performance data of any services, optionally
  as a trend
* Shapes: box, junction (a diamond where lines meet), ellipse, hexagon, diamond, cloud, database, queue, stack, shield,
  document or virtual (a box with a dashed border)
* Connections colored by a service, with performance data and optionally a trend
* A plan as an element of another plan, with its problems as on its tab: for an overview of all sites
* A host group as one element, with the number of its hosts by state and its problems
* Sticky notes on colored paper, for what a plan cannot show
* Groups, also in other groups. A collapsed group is a tile in the worst state of what is in it.
* View options: worst state, focus on problems, highlight, line style, direction
* A tooltip with the state in words, since when, the output of the check and the services with a problem
* Positions and the saved view are the same for everyone
* Undo and redo in the edit mode, and snapshots to go back to an earlier state of a plan
* Download a plan as an image, whole and sharp at any zoom
* An editor: drag hosts or whole host groups onto the plan, mark, connect, group, delete and edit properties
* Other modules can extend the plans, see [Extending](doc/04-Extending.md)
* English and German

## Documentation

* [Installation](doc/01-Installation.md): requirements, the module and its database
* [Permissions](doc/02-Permissions.md): who sees and edits which plans
* [Usage](doc/03-Usage.md): the view, the edit mode and its keys
* [Extending](doc/04-Extending.md): how another module adds looks, fields, menu entries, shapes, its own elements and more

## Development

See [README_DEVELOPMENT.md](README_DEVELOPMENT.md).

## About

Made by Dominic Blaß, https://www.prefabcortex.com. Not a part of Icinga.

## License

GPL-3.0-or-later, see [LICENSE](LICENSE).
