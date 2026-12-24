# Extending

Another Icinga Web module can add to the plans. What it adds comes from a class in PHP, the hook, and what it draws from
a script. Many extensions need only the first.

| In PHP | |
| --- | --- |
| [Looks, rows, badges and tooltips](#looks-rows-badges-and-tooltips) | For the items of a plan, for example by values from Icinga DB |
| [Fields and settings](#fields-and-settings) | Its own fields in the properties of elements, groups, connections and of the plan |
| [Menu entries](#menu-entries) | Links in the menu of the right mouse button |
| [Types of elements](#types-of-elements) | New things to put on a plan, like a dial |
| [Clicks that do something](#clicks-that-do-something) | Elements that do something on the server, like "Check now" |
| [Shapes](#shapes) | For the normal elements, like a router |
| [Buttons above the plan](#buttons-above-the-plan) | They switch something on and off, for its script |

| In its script | |
| --- | --- |
| [Drawing a type](#drawing-a-type) and [a shape](#drawing-a-shape) | On a canvas, with [tools](#tools) that know the theme |
| [Layers](#layers) | Something behind the whole plan, like a floor plan or colored zones |
| [Following the plan](#following-the-plan) | Moves the view, and hears when a button is switched or a state changes |
| [Other hooks](#other-hooks) | Before a plan is drawn, after it, and when an item is clicked |

At the end: [testing](#testing) and [what happens if something fails](#when-something-goes-wrong).

The extensions of this module are full examples:

| Extension | Shows how to use |
| --- | --- |
| Topology Effects (`icingaweb2-module-topology-effects`) | looks, and fields that depend on each other. It has no script. |
| Topology Gauges (`icingaweb2-module-topology-gauges`) | types of elements for a value: a number, a bar and a dial |
| Topology Shapes (`icingaweb2-module-topology-shapes`) | shapes |
| Topology Background (`icingaweb2-module-topology-background`) | a layer with a picture the user uploads |

## A first extension

A module `dimmer` that adds a checkbox to the properties, and fades what has it set. Besides its `module.info` it needs
two files. The first is `run.php`:

```php
<?php

use Icinga\Application\Modules\Module;
use Icinga\Module\Dimmer\ProvidedHook\Extension;

/** @var Module $this */
$this->provideHook('Topology/V1/Extension', Extension::class, true);
```

The `true` matters: without it Icinga runs the hook only for users with the permission `module/dimmer`, and a plan would
look different for each user.

The second is the class, `library/Dimmer/ProvidedHook/Extension.php`:

```php
<?php

namespace Icinga\Module\Dimmer\ProvidedHook;

use Icinga\Module\Topology\Hook\V1\ExtensionHook;
use Icinga\Module\Topology\Hook\V1\Item;
use Icinga\Module\Topology\Hook\V1\Kind;
use Icinga\Module\Topology\Hook\V1\Readings;
use Icinga\Module\Topology\Hook\V1\Section;

final class Extension extends ExtensionHook
{
    public function label(): string
    {
        return 'Dimmer';
    }

    public function fields(Section $section, Item $item): void
    {
        if ($item->kind !== Kind::Plan) {
            $section->add('checkbox', 'dim', ['label' => 'Dim', 'value' => $item->settings['dim'] ?? 'n']);
        }
    }

    public function decorate(array $items, Readings $readings): void
    {
        foreach ($items as $item) {
            if (($item->settings['dim'] ?? 'n') === 'y') {
                $item->look()->opacity(0.4);
                $item->badge('dimmed');
            }
        }
    }
}
```

Enable the module, and the properties of each item have the section "Dimmer". A module can provide several such classes.
They share the settings of an item, so their fields need different names.

## The hook

The class extends `Icinga\Module\Topology\Hook\V1\ExtensionHook`. All methods are optional:

| Method | What it does |
| --- | --- |
| `label(): string` | The heading of its fields in the properties |
| `decorate(array $items, Readings $readings): void` | Says what it adds to the [items](#items) of a plan before it is drawn |
| `fields(Section $section, Item $item): void` | Adds its [fields](#fields-and-settings) to the properties of an item or of the plan |
| `settings(array $values, Item $item): array` | Turns the values of its fields into what is stored |
| `copied(array $settings, array $ids): array` | Fixes the settings of an item of a plan that was copied |
| `types(): array` | Its [types of elements](#types-of-elements) |
| `act(Item $item, string $name): void` | Does what a [click](#clicks-that-do-something) on an element of its types does |
| `shapes(): array` | Its [shapes](#shapes) |
| `buttons(): array` | Its [buttons](#buttons-above-the-plan) above the plan |
| `scripts(): array` | Its [scripts](#scripts), files in `public/js` |

Classes in `Hook\V1` keep their methods. A change that would break an extension gets a new `Hook\V2`.

## Items

`decorate()` gets the plan itself and all its groups, elements and connections at once, as a list of `Item`. It is
called each time the plan is loaded, also every few seconds while it is shown. What an item is:

| Property | What it is |
| --- | --- |
| `kind` | `Kind::Plan`, `Kind::Group`, `Kind::Element` or `Kind::Connection` |
| `id` | Its id in the database |
| `label` | Its label, for the plan its name |
| `settings` | What this extension stored for it |
| `state` | As the plan colors it, like `up` or `critical`, null without one |
| `handled` | Whether the problem is handled |
| `host`, `service` | What it shows, if any |
| `type` | The type of an element, like `topologygauges-dial`, null for a normal one |

What the extension adds to it:

| Method | For | What it adds |
| --- | --- | --- |
| `look()` | all but the plan | [How it is drawn](#looks-rows-badges-and-tooltips) |
| `row($name, $value)` | elements, connections | A row below what it shows |
| `badge($text, $color)` | elements, groups | A short text in a colored box |
| `tip($name, $value)` | all but the plan | A row in its tooltip |
| `action($label, $url, $icon)` | all | [An entry in its menu](#menu-entries) |
| `content($array)` | elements of its types, the plan | [What its script gets](#types-of-elements) |
| `shows($state, $handled)` | elements of its types | [The state](#types-of-elements) of the element |
| `opens($url)` | elements of its types | [The page](#types-of-elements) a click opens |
| `acts($name, $question)` | elements of its types | [What a click does](#clicks-that-do-something) |

## Values from Icinga DB

`Readings` gives values and states, restricted to what the user may see. Ask for all of them at once:

```php
$readings->load('fw1!wan!down_mbit', 'fw2!carp');          // one query for all
$reading = $readings->get('fw1!wan!down_mbit');            // null if there is none or the user may not see it
$reading?->value;                                          // 890.0
$reading?->part();                                         // 0.89, its part from minimum to maximum, null without one
$reading?->text();                                         // "890 Mbit", as the plan writes values
$reading?->level();                                        // 'ok', 'warning' or 'critical', by its thresholds
$readings->state('fw2!carp');                              // the state of a service, like 'ok', null like above
```

Host groups and service groups come the same way, with the counts of their hosts and services by state:

```php
$readings->loadHostGroups('webservers', 'databases');      // one query for all
$group = $readings->hostGroup('webservers');               // null if there is none or the user may see nothing of it
$group?->hosts;                                            // ['up' => 11, 'down' => 1, 'down-handled' => 2]
$group?->services;                                         // ['ok' => 80, 'critical' => 1, 'warning-handled' => 3]
$group?->worst();                                          // 'down', a problem nobody handles first
$readings->hosts('webservers', problems: true, limit: 5);  // its hosts as HostReading, the worst first, one query
```

`loadServiceGroups()` and `serviceGroup()` do the same for service groups. A user with restrictions gets the
counts of what they may see.

## Looks, rows, badges and tooltips

`$item->look()` sets how an item is drawn:

| Method | Values | For |
| --- | --- | --- |
| `opacity(float)` | 0 to 1 | all |
| `background(Color)` | `Green`, `Yellow`, `Red`, `Purple`, `Blue`, `Gray` | elements, groups |
| `line(LineStyle)` | `Solid`, `Dashed`, `Dotted` | the line of a connection, the border of the others |
| `lineColor(Color)` | as above | the line of a connection, the border of the others |
| `lineWidth(int)` | 1 to 8 | the line of a connection, the border of the others |
| `pulse(float $speed = 0.5)` | 0 to 1 | all: it fades out and in |
| `flow(float $speed, bool $reverse = false)` | 0 to 1 | connections: dashes move along the line |

Numbers outside of their range become the nearest in it. The colors are those of the theme, so they fit light
and dark mode. A border color replaces the color of the state, so use it with care.

If an item is also faded by the plan itself (focus on problems, highlight), both opacities are multiplied.
A look that an item cannot have is ignored. If several extensions set the same look, the module loaded last
wins. The exported image has the looks too, with flow and pulse standing still.

Flow and pulse redraw the plan 20 times a second. They stop while the tab is hidden, and they do not move for
users whose system asks for reduced motion. Plans without them are not redrawn.

```php
$item->row('uptime', '12 d');             // one more row below what an element or the label of a connection shows
$item->badge('backup', Color::Blue);      // a short text in a colored box at the top right of an element
$item->tip('Uptime', '12 d');             // one more row in the tooltip, when the mouse rests on the item
```

An item takes up to 10 rows and 5 badges, a badge up to 20 characters. More are left out. A group has its
badges after its title, also when it is collapsed. It has no rows.

A tooltip takes up to 10 rows of each extension, a name or value up to 200 characters. They are below what the plan
says about the host or service. Elements of [types](#types-of-elements) have a tooltip with these rows and with the
state of `shows()`, without both they have none. A group has its tooltip only while it is collapsed, the plan itself
has none. The text is never read as HTML.

## Fields and settings

`fields()` adds fields to the properties of an item. `Section` has these:

| Method | The field |
| --- | --- |
| `add($type, $name, $options)` | Any type of [ipl-html](https://github.com/Icinga/ipl-html), like `text`, `textarea`, `number`, `select` or `checkbox` |
| `addValue($name, $options)` | Search for a value of a service, as `host!service!value` |
| `addHost($name, $options)` | Search for a host |
| `addService($name, $options)` | Search for a service, as `host!service` |
| `addHostGroup($name, $options)` | Search for a host group |
| `addServiceGroup($name, $options)` | Search for a service group |
| `addIcon($name, $options)` | Search for an icon, with a preview. It has a label already. |
| `addMeter($name, $options, $settings)` | A value on a [scale](#a-value-on-a-scale), five fields |
| `addPicture($name, $options, $settings)` | Upload of a [picture](#a-picture) |
| `addHint($text)` | No field, a line of text between them |
| `value($name)` | What a field holds now |
| `sent($name)` | What the form was just sent with, also before the field is added |

The searches suggest only what the user may see, and take nothing else. The options are those of ipl-html:

```php
public function fields(Section $section, Item $item): void
{
    $section->add('select', 'style', [
        'label'   => $this->translate('Style'),
        'options' => ['plain' => $this->translate('Plain'), 'loud' => $this->translate('Loud')],
        'value'   => $item->settings['style'] ?? 'plain'
    ]);
    if ($section->value('style') === 'loud') {
        $section->addHost('host', ['label' => $this->translate('Host'), 'value' => $item->settings['host'] ?? null]);
    }
}
```

`$this->translate()` is not part of the hook, it comes with `use ipl\I18n\Translation;` in the class.

The names only need to be unique within the extension. Each field saves the properties when it changes, errors of its
validators show below it. A search saves when a suggestion is picked.

For the plan itself, `$item->kind` is `Kind::Plan`. Its fields are in "Edit plan", below the name. An extension that has
no fields for a kind just returns.

What `settings()` returns is stored as JSON in the table `extension_setting` of the topology database, one row
per item and module. So it belongs to the plan: it is deleted with the item, copied with the plan and part of
its snapshots and of undo. `decorate()` and `fields()` get it back as `$item->settings`.

If the settings hold ids of other items of the plan, override `copied()`. A copy of a plan has new ids:

```php
public function copied(array $settings, array $ids): array
{
    // $ids: ['element' => [12 => 40, ...], 'group' => [...], 'connection' => [...]], old id => new id
    if (isset($settings['target'])) {
        $settings['target'] = $ids['element'][$settings['target']] ?? null;
    }

    return $settings;
}
```

### A value on a scale

`addMeter()` has the search for the value and four numbers for minimum, maximum and the two thresholds. With the name
`value` they are stored as `value`, `value_min`, `value_max`, `value_warning` and `value_critical`. Empty means "as the
check says". `Reading::tuned()` puts them over what the check reports:

```php
$section->addMeter('value', ['label' => $this->translate('Value')], $item->settings);   // in fields()

$reading = $readings->get($item->settings['value'] ?? '')?->tuned($item->settings, 'value');   // in decorate()
$reading?->part();     // on the scale the user set
$reading?->level();    // by the thresholds the user set
```

### A picture

`addPicture()` takes a PNG, JPEG, WebP or SVG of 2 MB at most, and adds a button to remove it once there is one, below
all the fields of the extension. It returns the picture as it will be saved, null without one: only then add the fields
that need one.

```php
$picture = $section->addPicture('photo', ['label' => $this->translate('Photo')], $item->settings);
```

The module stores the file with the plan, the settings have only `['id' => …, 'width' => …, 'height' => …]`, its size in
pixels. So it is copied and deleted with the plan, undo and the snapshots bring it back, and none of them gets big. The
script loads it from an address of the module, that sends it only to those who may see the plan:

```php
if (isset($item->settings['photo'])) {
    $url = Url::fromPath('topology/picture', ['id' => $item->settings['photo']['id']]);
    $item->content(['url' => $url->getAbsoluteUrl()]);
}
```

Only load it as an image, like with `new Image()`. An SVG can have scripts: an image never runs them, and opened itself
the file is a download.

## Menu entries

An entry in the menu of the right mouse button, in the view and in the edit mode:

```php
$item->action('Open in Grafana', 'https://grafana.example.com/d/abc', 'chart-line');
if ($item->host !== null) {
    $item->action('Host', Url::fromPath('icingadb/host', ['name' => $item->host]));
}
```

Those of an element, group or connection are in its menu. Those of the plan item are in the menu of the empty
room around the elements. An `ipl\Web\Url` opens in the column beside the plan, a text must be a full `http://`
or `https://` address and opens in a new tab. Anything else throws, so a `javascript:` address is not possible.

## Types of elements

A type is a new thing to put on a plan, like a dial. The user adds it with its tool in the edit mode or
with the right mouse button, moves it, puts it into groups, connects and deletes it like any element.

```php
public function types(): array
{
    return [new ElementType('dial', $this->translate('Dial'), 'gauge-high', resizable: true)];
}
```

| Argument | What it is |
| --- | --- |
| `name` | Lower case letters and digits. Stored as `<module>-<name>`, like `topologygauges-dial`. |
| `label` | The name of its tool below "Add", like "Dial" |
| `icon` | The icon of the tool, of Font Awesome |
| `fields` | Which fields of normal elements it has in the properties: `Field::Label`, `Icon`, `Shape`, `Host`, `Values`, `Trend`. Only the label by default. Add your own with `fields()`. |
| `resizable` | The user can size it by its corner. The script gets the size. |
| `framed` | The plan draws the box and the border in the color of the state. Without it the script draws all. |
| `fades` | "Focus on problems" fades it like the others. Set false for what is no problem and no object. |

What it shows comes from `decorate()`: the extension gives each of its elements `content`, and its script
[draws](#drawing-a-type) it. Only the module that owns the type can set the content.

```php
public function decorate(array $items, Readings $readings): void
{
    $dials = [];
    $values = [];
    foreach ($items as $item) {
        if ($item->type === 'topologygauges-dial' && isset($item->settings['value'])) {
            $dials[] = $item;
            $values[] = $item->settings['value'];
        }
    }

    $readings->load(...$values);   // one query for all dials
    foreach ($dials as $item) {
        $reading = $readings->get($item->settings['value']);
        $item->content(['text' => $reading?->text() ?? '–', 'part' => $reading?->part() ?? 0]);
    }
}
```

An element of a type has a state only if it has `Field::Host` and a host. Without one the extension can give it a state.
Then the plan colors its frame, counts it as a problem in its group and on the tab of the plan, and keeps it when it
shows only the problems:

```php
$item->shows('critical');               // or 'up', 'ok', 'pending', 'warning', 'unknown', 'unreachable', 'down'
$item->shows('down', handled: true);    // a problem somebody takes care of
```

On the tab each such element counts once, unless the problem is handled: `critical` and `down` in red, `warning`,
`unknown` and `unreachable` in yellow. For the tabs, `decorate()` is called once more with each load of a plan. It gets
only elements of types, those of all plans at once and without a state, and a plan item with the id 0. So take the
state from the settings and `$readings`, not from other items. The `$readings` are the same in both calls, no value or
group is asked for twice. An extension without elements of its types is not asked.

A click on a normal element opens its host beside the plan. An element of a type opens what its extension says:

```php
$item->opens(Url::fromPath('icingadb/hosts', ['hostgroup.name' => 'webservers']));
```

Or the click [does something](#clicks-that-do-something).

## Clicks that do something

A click on an element of a type can do something on the server. `decorate()` offers it, `act()` does it:

```php
public function decorate(array $items, Readings $readings): void
{
    foreach ($items as $item) {
        if ($item->type === 'coffee-machine' && Auth::getInstance()->hasPermission('coffee/brew')) {
            $item->acts('brew', $this->translate('Make coffee for everyone?'));
        }
    }
}

public function act(Item $item, string $name): void
{
    $this->machine($item->settings['machine'])->brew();
    Notification::success($this->translate('Coffee is on its way'));
}
```

The name is made of lower case letters and digits. The second argument is a question the user has to answer first,
leave it out for what does no harm. Say in it what really happens and to what: the label on the plan is only what
someone wrote there.

Whoever built the plan, `act()` runs as the user who clicked. **Offer an action only if this user may do it now**, that
is the check. The browser sends the id of the element and the name of the action, nothing else. The server then:

* takes only a POST with the CSRF protection of Icinga Web
* looks up the element and its plan, the user has to be allowed to see the plan. The right to edit it is not needed.
* reads the settings from the database and calls `decorate()` again as this user. An action that is not offered now is
  refused, also if the plan showed it when it was loaded, and also in a forged request.
* calls `act()` of the extension the type belongs to

If one element is about many objects, check each of them in `act()` again. Two users can click at the same time, so
`act()` should do no harm if it runs twice.

What `act()` tells with `Icinga\Web\Notification` is shown at once, and the plan loads again a second later,
in the same view. Until then more clicks on the element do nothing. If `act()` throws, the user is told that the
extension failed. In the edit mode a click marks the element.

All of the element is the button, a click on it does the first action that is offered. If only a part of it is, or it
has several, the script [says where they are](#drawing-a-type). It does not know what is offered. Give it that with
`content()`, to draw a button that does nothing paler.

## Shapes

A shape is one more choice in the field "Shape" of normal elements, like a router. The element keeps all it
has: label, values, trend, state.

```php
public function shapes(): array
{
    return ['router' => $this->translate('Router')];
}
```

The script [draws](#drawing-a-shape) it. The properties show the shapes as small pictures to choose from.

## Buttons above the plan

A button above the plan is on or off, like "Focus problems". It is after the buttons of the view:

```php
public function buttons(): array
{
    return [new Button('follow', $this->translate('Follow: go to what gets a problem'), 'location-crosshairs')];
}
```

The arguments are the name, of lower case letters and digits, the title that shows when the mouse is on it, and the
icon of Font Awesome. A click loads the plan with the button in the URL, as `<module>-<name>=1`. So a link or a
dashlet has it too. It is not saved with the plan, and the edit mode does not have it.

What it does is up to the script, see [below](#following-the-plan).

## Scripts

`scripts()` names the files in `public/js` of the extension:

```php
public function scripts(): array
{
    return ['dial.js'];
}
```

Each is a module of Icinga Web that returns a function, called once per page:

```js
define(function () {
    "use strict";

    return function (topology) {
        // topology.type(…), topology.on(…)
    };
});
```

They are sent with the scripts of the plan, minified by Icinga Web, only on pages that show a plan. The function gets:

| | |
| --- | --- |
| `version` | The version of the interface, now 1 |
| `type(name, type)` | Says how a [type](#drawing-a-type) is drawn |
| `shape(name, shape)` | Says how a [shape](#drawing-a-shape) is drawn |
| `layer(layer)` | Adds a [layer](#layers) behind the plan |
| `on('button', (name, on, plan) => …)` | A [button](#following-the-plan) of the extension was switched |
| `on('change', (changes, plan, added) => …)` | Items of the plan [changed or are new](#following-the-plan) |
| `on('data', (items, plan) => …)` | Before a plan is drawn, see [other hooks](#other-hooks) |
| `on('drawn', (cy, container) => …)` | After a plan was drawn |
| `on('click', clicked => …)` | An item was clicked |

A script is minified without being parsed. A regular expression right after `=>` or `!` breaks it: give it a name first.

`public/js/extension.d.ts` describes it all with types, in the order of this page. An extension that checks its scripts
with TypeScript includes this file, see `test/lint/tsconfig.json` of Topology Gauges.

### Drawing a type

```js
topology.type('dial', {
    size(element, tools) {
        return { width: element.width ?? 170, height: element.height ?? 124 };
    },
    paint(ctx, box, element, tools) {
        const { text = '–', part = 0 } = element.content;   // empty for a new dial
        const [x, y, radius] = [box.w / 2, box.h - 30, Math.min(box.w / 2, box.h - 30) - 15];
        tools.arc(ctx, x, y, radius, Math.PI, 2 * Math.PI, { color: 'track', width: 10 });
        tools.arc(ctx, x, y, radius, Math.PI, Math.PI * (1 + part), { color: 'ok', width: 10 });
        tools.text(ctx, String(text), x, y - 10, { color: 'text', align: 'center' });
    }
});
```

`paint()` paints on a canvas, into a box that starts at 0, 0. So it is part of the image to download, and text is never
HTML: what a user typed cannot run as a script. It is called again when the plan zooms. `size()` is called each time the
plan is drawn, and while the user sizes the element.

A type whose elements [do something](#clicks-that-do-something) can also say where, in the same box as `paint()`:

```js
buttons(element, box, tools) {
    return { brew: { x: 0, y: box.h - 30, w: box.w, h: 30 } };      // by the names of the actions
}
```

### Tools

`tools` draws like the rest of the plan, in each theme and in light and dark mode:

| | |
| --- | --- |
| `dark` | Whether the plan is light on dark |
| `color(name)` | A color of the theme (`text`, `text-light`, `element`, `line`, …), of a state (`ok`, `critical`, …), of a look (`green`, `red`, …) or `track`, the empty part of a bar |
| `text(ctx, text, x, y, style)` | Draws a line of text |
| `width(text, style)` | How wide it is |
| `lineHeight(size)` | How high it is |
| `wrap(text, width, style)` | The lines of a text that is no wider than the width |
| `fit(text, width, style)` | The text, cut with "…" if it is wider |
| `font(style)` | The font for a canvas |
| `icon(name)` | The letter of an icon of Font Awesome. Draw it with `text()` and `icon: true` in the style. |
| `round(w, h, r)` | The path of a box with round corners |
| `arc(ctx, x, y, radius, from, to, style)` | Draws a part of a ring, like of a dial |
| `bar(ctx, x, y, w, h, part, style)` | Draws a bar filled by a part of 0 to 1 |
| `badge(ctx, text, x, y, state)` | Draws a number in a box of the color of a state, returns how wide it is |

A style has `size`, `bold`, `color`, `align` and `icon`, all optional.

### Drawing a shape

```js
topology.shape('router', {
    lines: 'ellipse',                                      // where lines end, a shape of Cytoscape
    size: (width, height) => ({ width: width + 40, height: height + 20 }),   // for a label of this size
    outline: (width, height) => `M0 ${height / 2} L${width / 2} 0 L${width} ${height / 2} L${width / 2} ${height} Z`
});
```

The outline is a path of SVG. The plan fills it and draws its border in the color of the state. For more than
an outline, like the arrows on a router, add `paint`. It draws on top of the filled outline, before the label:

```js
paint(ctx, width, height, tools, color) {      // color: that of the border, so of the state
    tools.arc(ctx, width / 2, height / 2, 8, 0, Math.PI, { color, width: 2 });
}
```

### Layers

A layer is behind the whole plan, like a floor plan. It moves and zooms with the plan and the mouse goes through it. It
is there in the edit mode, in a dashlet and in the image to download too.

```js
topology.layer({
    area: ({ zone }) => zone,                              // { x, y, w, h }, shown with the whole plan
    paint(ctx, view, tools) {
        const { zone } = view.content;                     // empty for a plan without it
        if (zone) {
            ctx.fillStyle = tools.color('blue');
            ctx.fillRect(zone.x, zone.y, zone.w, zone.h);
        }
    }
});
```

It paints in the coordinates of the plan, where an element is about 170 wide. A script has no plan of its own: the
layer is painted for each plan that is shown. The view has what it needs to know of it:

| | |
| --- | --- |
| `content` | What this extension gave the plan on the server, see [below](#following-the-plan) |
| `items` | The box around all items as `{ x, y, w, h }`, null if the plan has none |
| `visible` | What can be seen now, for the image to download all of it |
| `redraw()` | Paints the plan again, for example when an image has loaded |

`paint()` is called each time the plan is drawn, also for each step while it is moved. So load an image once and keep
it. Until it has loaded, paint nothing:

```js
if (! image.complete) {
    image.addEventListener('load', view.redraw);           // the same function each time, so it is added once
}
```

`area()` is what has to be visible besides the items when the whole plan is shown, and what the image to download has.
Without it only the items count. It gets the content only and has to know the area at once, so let the server say how
big an image is.

The layout does not know the layers. Where the user puts the items is saved for each direction of the plan. In a
direction where nothing was moved yet, the plan is laid out by itself.

### Following the plan

This script goes to what has a problem, opens it beside the plan, and shows the whole plan again when nothing has a
problem anymore, while its [button](#buttons-above-the-plan) `follow` is on:

```js
const go = (plan, items) => {
    const problem = items.find(({ kind, problems }) => kind !== 'group' && problems > 0);
    if (problem) {
        plan.zoomTo(problem.id);
        plan.open(problem.id);
    } else if (plan.items.every(({ problems }) => problems === 0)) {
        plan.close();
        plan.fit();
    }
};

topology.on('button', (name, on, plan) => on && go(plan, plan.items));
topology.on('change', (changes, plan, added) => plan.isOn('follow')
    && go(plan, [...changes.filter(({ from, to }) => to.problems > from.problems).map(({ to }) => to), ...added]));
```

`button` is called when a button of this extension is switched, and when a plan is shown with it on. `change` is called
when the plan loaded again, every 10 seconds, and the state, `handled`, `problems` or `worst` of items differ. Each
change has the item as it was in `from` and as it is in `to`. It is also called when items are new on the plan: they are
in `added`, and `changes` is empty if nothing else changed. It is not called for items that are gone, and not when the
plan is shown first: look at `plan.items` for that.

Both get the plan:

| | |
| --- | --- |
| `id` | The id of the plan, as in the URL |
| `items` | Its groups, elements and connections, see below |
| `content` | What this extension gave the plan on the server, see below |
| `isOn(name)` | Whether a button of this extension is on |
| `zoomTo(id)` | Moves the view like a click on the item |
| `fit()` | Shows the whole plan, like a double click on an empty spot |
| `open(id)` | Zooms to the item and opens its page beside the plan, like a double click |
| `close()` | Closes what is open beside the plan |

`open()` does nothing if the item has no page to open, if that would take the place of the plan, like another plan or on
a small screen, and in the edit mode.

A script gets the [settings](#fields-and-settings) of the plan as its `content`, from the item of the plan in
`decorate()`:

```php
if ($item->kind === Kind::Plan) {
    $item->content(['seconds' => $item->settings['seconds'] ?? 60]);   // plan.content.seconds
}
```

The plan is the same object each time it loads again, so a script can keep it, also for a timer. Once the user left the
plan, it has no items and its methods do nothing.

An item has:

| | |
| --- | --- |
| `id`, `kind`, `label` | Like `element:12`, its kind is `group`, `element` or `connection` |
| `state`, `handled` | The state the plan colors it with, and whether that problem is handled. A group has none. |
| `problems` | How many problems it has that nobody handles |
| `worst` | The worst state of these problems, like `critical`, null without one |

* The problems of an element are its host if it is `down` or `unreachable`, and each service of the host that is
  critical, warning or unknown. A connection has that of its service, an element of a type that of `shows()`.
* "Worst state" changes the state of a host that is up, so switching it can be a change. It never changes `problems`
  and `worst`.
* A group has the problems of all elements in it. To count or to find a problem, leave out the groups as above, else it
  is there twice. A connection can show a service of a host that is on the plan as well.
* What is in a collapsed group is in `items` too. `zoomTo()` goes to the group then.

### Other hooks

* `on('data', (items, plan) => …)` is called before a plan is drawn, each time. The items are as the server sends them,
  see the classes in `library/Topology/Graph`, and can be changed. `plan` has only `id`, `name` and `edit`.
* `on('drawn', (cy, container) => …)` is called after a plan was drawn. `cy` is the drawing of Cytoscape. What it offers
  is the interface of Cytoscape and not ours: it can change with a new version of the module.
* `on('click', clicked => …)` is called when an item is clicked, with its `id`, its `data` and `edit`. Return true and
  the plan does nothing more with the click.

```js
topology.on('data', items => items.forEach(({ data }) => {
    if (data.label) {
        data.label.title = data.label.title.replace('.example.com', '');
    }
}));
```

## Testing

For PHPUnit there are two stand-ins, so an extension needs no fakes of its own:

```php
$readings = new FixedReadings(
    ['fw1!wan!down_mbit' => new Reading(890, 1000, unit: 'Mbit')],
    hostGroups: ['web' => new GroupReading('web', 'Web', ['up' => 3, 'down' => 1], [])]
);
$extension->decorate([$item], $readings);
self::assertSame(['fw1!wan!down_mbit'], $readings->loaded());

$section = new PlainSection(['text' => 'sent with the form']);
$extension->fields($section, $item);
$section->values();    // what settings() gets
$section->errors();    // the messages of the validators
```

The scripts are tested on the test page of this module, with Playwright in Docker. An extension puts its tests
in `test/js/*.spec.js` and runs them from its folder:

```
../icingaweb2-module-topology/frontend.sh --extension . [arguments of Playwright]
```

The page loads all scripts in `public/js` of the extension, as Icinga Web would. The tests use the helpers of
this module, `process.env.TOPOLOGY` is its `test/js`:

```js
const { test, expect } = require('@playwright/test');
const { draw, element } = require(process.env.TOPOLOGY + '/plan');

test('a dial is 170 wide', async ({ page }) => {
  await draw(page, [element(1, { type: 'topologygauges-dial', content: { text: '890', part: 0.89 }, sized: true })]);

  expect(await page.evaluate(() => cy.getElementById('element:1').width())).toBe(170);
});
```

## When something goes wrong

A plan is always shown, also if an extension fails:

| What | What happens |
| --- | --- |
| A method of the hook throws | The plan is shown without this extension. The error is in the log of Icinga Web, the edit mode shows a notice. The tabs do not count its elements. |
| The extension is disabled or removed | Its settings stay and are ignored. Its elements are plain boxes with the name of the type, its shapes are normal boxes. Enabled again, all is back. |
| A script fails to load or throws | The others still run. The error is in the console of the browser, once. |
| `size()` or `paint()` of a type throws | This element is a plain box with its label. |
| `area()` or `paint()` of a layer throws | The plan is drawn without it. The error is in the console of the browser, once. |
| A hook of a script throws | The plan and the other hooks go on. The error is in the console of the browser, once. |
| `outline()` of a shape throws | The element is a normal box. |
| `paint()` of a shape throws | The element has its outline only. |
| `act()` throws | The user gets an error message, the plan stays. The error is in the log of Icinga Web. |
| `buttons()` of a type throws | This element has no button. The error is in the console of the browser, once. |
| A script registers a type or shape of another module | Not possible, the names get the name of its own module in front. |
