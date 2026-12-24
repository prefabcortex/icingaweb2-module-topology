# Icinga Web Topology Module

Draw how your hosts and services are connected, with their live state from Icinga DB. You make the plans in the
browser, everyone sees them as tabs.

![A plan of a company network with the state of each host. The dial and the shape of the firewalls come from extensions.](doc/img/plan.png)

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
* Other modules can extend the plans, see the [bundle](#bundle) with four extensions
* English and German

In the edit mode you drag hosts onto the plan and set what an element shows:

![The edit mode: the actions and what can be added on the left, the plan in the middle, the settings of the marked element on the right.](doc/img/editor.png)

A double click on an element opens its host or service next to the plan:

![A plan on the left and the host of the element that was clicked on the right.](doc/img/host.png)

## Bundle

The module and all its extensions in one download:
[topology-bundle.tar.gz](https://github.com/prefabcortex/icingaweb2-module-topology/releases/latest/download/topology-bundle.tar.gz)

Unpack it in the module directory of Icinga Web. Each module is already in the directory Icinga Web expects:

```
cd /usr/share/icingaweb2/modules
tar -xzf topology-bundle.tar.gz
for module in topology topologybackground topologyeffects topologygauges topologyshapes; do
    icingacli module enable $module
done
```

Then set up the database of the Topology module, see [Installation](doc/01-Installation.md). The extensions need
none. You can also install only some of them, each from its own repository:

| Extension | What it adds |
| --- | --- |
| [Background](https://github.com/prefabcortex/icingaweb2-module-topology-background) | A picture behind a plan, like the floor plan of a server room or a map |
| [Effects](https://github.com/prefabcortex/icingaweb2-module-topology-effects) | Rules that fade, color, dash or animate what is on a plan, by state or value |
| [Gauges](https://github.com/prefabcortex/icingaweb2-module-topology-gauges) | A value as a number, a bar or a dial |
| [Shapes](https://github.com/prefabcortex/icingaweb2-module-topology-shapes) | Shapes of network devices like router, switch and firewall |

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
