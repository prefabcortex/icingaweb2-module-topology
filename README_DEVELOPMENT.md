# Development

All tools run in Docker, no PHP is needed on the host. Run them before each commit. GitHub runs the same scripts
on each push (`.github/workflows/ci.yml`), against the Icinga releases in `.github/icinga.sh`.

```
./phpstan.sh                # static analysis
./phpcs.sh                  # code style (PSR-12 as in Icinga's CI)
./phpcs.sh -s               # same, with the rule name for each finding
./phpcs.sh --fix            # fix what can be fixed, then check again
./csfixer.sh                # what phpcs does not check, like class names that are not imported
./csfixer.sh --fix          # fix it, then run ./phpcs.sh --fix to sort new imports
./rector.sh                 # show what Rector would change
./rector.sh --fix           # apply it, then run phpstan and phpcs
./phpunit.sh                # unit tests, they never need a database
./lint.sh                   # JavaScript: ESLint, then TypeScript checks the types in the comments
./lint.sh --fix             # let ESLint fix what it can, then check again
./translation.sh            # update the translations, see below
./translation.sh --check    # fail if a translation is missing or outdated
./composer.sh audit --locked                 # known vulnerabilities in composer.lock
./frontend.sh                                # frontend tests of the plan, see below
./vendor.sh --audit                          # known vulnerabilities in package-lock.json
./vendor.sh --check                          # fail if a library in public/js/vendor differs from its package
./composer.sh dump-autoload --optimize --strict-psr --strict-ambiguous --dry-run   # classes where PSR-4 says
./bundle.sh                                  # topology-bundle.tar.gz with the extensions, see below
```

Icinga Web minifies the JavaScript with JShrink. It fails on some regex literals, for example right after `=>` or `!`.
Put such a regex in a constant. An error breaks all JavaScript of Icinga Web, so check after each JS change:

```
curl -s http://127.0.0.1:47380/js/icinga.min.js | head -c 1   # must be ";", not "<" (PHP error page)
```

## PHP

* `application/controllers`: one method per URL. It reads the parameters, checks the permission and puts the rest together.
* `application/forms`: the fields of a form and how it is saved. What changes a plan calls `Snapshot::before()` once
  before, for undo and the snapshots.
* `library/Topology/Common`: what controllers and forms share: the database, the access of the user, Icinga's objects
* `library/Topology/Model`: the tables, for Icinga's ORM
* `library/Topology/Plan`: loads and computes, without HTML
* `library/Topology/Graph`: a plan as the elements Cytoscape draws
* `library/Topology/Label`: what an element, connection or group shows, as data for the JavaScript that draws it
* `library/Topology/Suggestion`: what the fields suggest while typing
* `library/Topology/Widget`: turns what was loaded into the HTML of the page around the plan
* `library/Topology/ProvidedHook`: what the module gives Icinga Web, the database migrations, and what it adds to
  its own plans the way an extension does: a plan as an element (`PlanElement.php`, drawn by `plantile.js`),
  sticky notes (`NoteElement.php`, drawn by `note.js`) and a host group as an element (`HostGroupElement.php`, drawn
  by `hostgroup.js`)

## JavaScript

Each file in `public/js` is a module for Icinga's `define()`, like those of the Icinga PHP Library. Icinga Web names
them when it serves them, e.g. `label.js` becomes `topology/label`, see `JavaScript::optimizeDefine()`. Write the
paths of what a file needs in double quotes, Icinga reads them as JSON.

Icinga Web sends only `module.js` with its own scripts to every page. It loads the others when a plan is shown, and
those of the edit mode when it starts: `ScriptController` serves them as `topology/script/plan` and
`topology/script/edit`. A new file has to be listed there and in `test/js/plan.html`. What the edit mode brings is
not passed in by `define()`: `module.js` creates the editor and gives it to the plan as `topology.editor`.

`./lint.sh` checks them, its rules and packages are in `test/lint`. TypeScript only reads the types in the comments
(JSDoc), nothing is built, and it is strict: every parameter needs a type, and what may be null has to be checked.
It checks each file on its own, it does not follow `define()` from one file to another: there the tests in `test/js`
catch the mistakes. Types used in several files, like `Prim` in `rows.js`, are declared above `define()`.
`TopologyApp` and `EditMode` describe what other files use of `Topology` and `Editor`, keep them in line.

All of a plan is drawn into the canvas of Cytoscape: the server sends only data (`TopologyPlan.php`), and every text
of it is drawn as text with `fillText()`. So a picture of the plan has all of it, and no name of a host can be read
as HTML. What is not part of the plan, like the menu and the tooltip, is built with `createElement`. No JavaScript
builds HTML from a string: ESLint forbids `innerHTML`, `insertAdjacentHTML` and the like.

Cytoscape draws the frames and lines, the module the labels and all around the frames. Cytoscape has no documented
way to add that, so `renderer.js` wraps `drawNode()` of its canvas renderer. That is the only place that uses
something internal of Cytoscape. If an update removes the method, the plan says so in a notice, and the test
"Cytoscape still draws nodes the way the module extends" in `test/js/draw.spec.js` fails. From data to the canvas:

1. `theme.js` reads colors and fonts from the CSS of the page, so each theme of Icinga Web works
2. `label.js` with `rows.js` and `text.js` lays out a label: pure functions from data to a list of texts and paths
3. `art.js` puts the lists of one element together, sizes its frame and knows where its parts are
4. `paint.js` draws a list, `renderer.js` calls it for each node Cytoscape draws
5. `layers.js` draws what extensions have behind the plan into a canvas of its own below those of Cytoscape, each time
   Cytoscape says that it has drawn (its event `render`)

Sent to every page:

* `module.js`: Icinga's behavior, it only loads the other scripts

For a plan:

* `topology.js`: draws a plan, `draw()` puts the parts together, and sends the hidden forms of the edit mode
* `constants.js`: what several files share
* `shapes.js`: the shapes of an element besides a box, like cloud or database
* `elements.js`: the elements from the server prepared for Cytoscape: labels of connections, collapsed groups
* `extension.js`: the interface for the scripts of extensions, and what they registered
* `tools.js`: what they draw with
* `typed.js`: the elements of their types
* `looks.js`: the looks they set
* `layers.js`: what they draw behind the plan, and the area the plan covers with it
* `layout.js`: ELK, the places of new nodes, fitting the plan into the view
* `theme.js`: the colors, fonts and icons of the page
* `text.js`: measures text
* `rows.js`: the parts of a label: a line of text, a table of values, the curves of a trend
* `label.js`: the layout of a label, of what is above an element and of the badges
* `art.js`: all that is drawn for one element, connection or group, and where its parts are
* `paint.js`: draws texts and paths into a canvas
* `renderer.js`: makes Cytoscape draw them with each node
* `style.js`: the style of what Cytoscape draws itself
* `image.js`: the picture of the whole plan to download, with the layers behind it
* `parts.js`: which part of an element is at a point, like the button of a header
* `menu.js`: the menu of the right mouse button
* `tip.js`: the tooltip of what the mouse rests on
* `collapse.js`: collapsing and expanding a group
* `act.js`: a click on a button of an extension, sent to the server
* `pointer.js`: the mouse: clicks, double clicks, highlight
* `shown.js`: the plan as the scripts of extensions see it, and what they are told after each load: switched buttons and
  changed items
* `plantile.js`: draws a plan that is an element of another plan, loaded like the script of an extension
* `note.js`: draws a sticky note, loaded the same way
* `hostgroup.js`: draws a host group as one element, loaded the same way

For the edit mode:

* `editor.js`: the events of the edit mode, the keys, undo and redo
* `moving.js`: what the mouse moves on a plan: elements, groups, and what is sized by its corner
* `drag.js`: dragging an element or group: snapping, the group it goes into, and sizing a group by its corner
* `resize.js`: sizing an element of a type by its corner
* `marking.js`: marking and the buttons for what is marked
* `properties.js`: the properties beside the plan
* `picker.js`: the field that chooses the shape, with a picture of each
* `hosts.js`: the list of hosts, its search and host groups, and dropping one onto the plan
* `sidebar.js`: widening the sidebars, folding the sections of the tools

## CSS

`public/css/module.less` has the page, the menu, the tooltip and the colors of the plan, `editor.less` the edit mode.
`configuration.php` names the second, Icinga Web puts both under the selector of the module. A new file has to be
named there and in `test/js/plan.less`. The plan itself has no CSS, it is drawn. Its colors are the variables
`--topology-...` in `module.less`.

## JavaScript libraries

Cytoscape, ELK and cytoscape-elk are unchanged copies of npm packages in `public/js/vendor`, Icinga Web loads them
from there. `package.json` names their versions, only to audit and update them. Dependabot proposes new versions
there, then the check `vendor` fails until the copies follow. To update, change the version in `package.json`, run
`./vendor.sh` and commit `package.json`, `package-lock.json` and the copies.

## Frontend tests

`test/js` has Playwright tests (Chromium) that draw a plan with the module's JavaScript, Cytoscape and ELK and check where things
are. They need no Icinga Web, PHP or database: `plan.html` stands in for Icinga, `icinga.less` has the Less variables
of Icinga's dark theme. `./frontend.sh` runs them in Docker, extra arguments go to Playwright. They run in CI as well.

```
./frontend.sh                     # all tests
./frontend.sh drag.spec.js        # one file
./frontend.sh -g "group"          # the tests with "group" in their name
./frontend.sh --extension ../icingaweb2-module-topology-gauges   # the tests of an extension, see doc/04-Extending.md
```

* `smoke.spec.js`: the first checks, a label in its box and a group around its element
* `layout.spec.js`: sizes and places of labels, groups and shapes
* `state.spec.js`: collapsed groups, the state colors and the focus on problems
* `places.spec.js`: saved places, labels following the view, fitting the plan
* `size.spec.js`: sizing a group by its corner
* `draw.spec.js`: what is drawn into the canvas: each shape, hostile text, the method of Cytoscape it needs
* `image.spec.js`: the picture of a plan and its download
* `view.spec.js`: the mouse in the view mode, clicks and hover
* `edit.spec.js`: marking, the buttons, the keys, undo and the properties in the edit mode
* `drag.spec.js`: dragging and dropping in the edit mode
* `menu.spec.js`: the menu of the right mouse button
* `tip.spec.js`: the tooltip, when it shows and goes, and its place
* `hosts.spec.js`: the list of hosts, its search and its host groups
* `lines.spec.js`: the lines, also those beside elements
* `looks.spec.js`: the looks an extension sets
* `extension.spec.js`: what the script of an extension can do, with `extension/sample.js` as the extension
* `plantile.spec.js`: a plan as an element of another plan
* `note.spec.js`: sticky notes
* `hostgroup.spec.js`: a host group as one element

A test builds one to three elements or groups with the helpers of `plan.js`, draws them and compares boxes:

```js
test('an element shows its label inside its box', async ({ page }) => {
  await draw(page, [element(1, { label: 'Webserver web01' })]);

  expectInside(await labelBox(page, 'element:1'), await frame(page, 'element:1'));
});
```

Keep each test this small: few items, one thing checked. A new kind of item needs a builder in `plan.js` that makes
the same JSON as the PHP side (`library/Topology/Graph`).

`--headed` does not work, the Docker image has no screen. If a library update breaks a test, run it with
`./frontend.sh --trace on <file>`: `test/js/test-results/<test>/trace.zip` has a step by step recording with
screenshots, that Playwright's trace viewer shows (`npx playwright show-trace`, or drop the file on
https://trace.playwright.dev).

When Playwright is updated, change both the image tag in `frontend.sh` and `@playwright/test` in
`test/js/package.json`, then `npm install --package-lock-only` there.

## Database schema

A new database gets its tables from `schema/mysql.schema.sql` or `schema/pgsql.schema.sql`, these always have the
whole schema. An existing one is updated by the files in `schema/mysql-upgrades` and `schema/pgsql-upgrades`, Icinga Web
runs them under Configuration > Migrations. After a release, a change to the schema goes into the whole schema, with its
version there, and into a new file for both databases, named after the next version of the module, e.g. `1.1.0.sql`:

* A released one never changes.
* It ends with its version: delete the row of it from `topology_schema`, then insert it with `success = 'y'`.
* It must work when run again, as MySQL can't roll back a failed one. Use `IF NOT EXISTS` where possible.
* Describe it in `providedDescriptions()` of `ProvidedHook/DbMigration.php`.

## Extensions

Other modules extend the plans through `library/Topology/Hook/V1`, see [Extending](doc/04-Extending.md). What
they may rely on is only in that folder: keep its classes compatible, a breaking change is a new `Hook/V2` next
to it. `library/Topology/Extension` is our side of it: it calls the hooks, catches what they throw and stores
their settings. `Picture.php` there stores what users upload, once for each plan by the hash of its content: the
settings, snapshots and steps of undo have only the hash. When a picture is uploaded, those of the plan that none of
them has anymore are deleted. The looks are drawn in `public/js/looks.js`, a new look needs a method in
`Hook/V1/Look.php`, its drawing there and a test in `test/js/looks.spec.js`.

The scripts of extensions get the interface of `public/js/extension.js`. It is described for them in
`public/js/extension.d.ts`: keep both the same, and raise `VERSION` when something they use changes or goes.
The test page loads `test/js/extension/sample.js` as an extension, `test/js/extension.spec.js` tests against it. An
extension must never be able to break a plan: each call into one goes through `Extension.attempt()` in the browser and
`Extensions::ask()` on the server.

What a click on an element does on the server goes from `act.js` to `ElementController::actAction()`. It is the only
action that changes something for users without `topology/edit`. So it takes only an id and a name, and
`Extensions::act()` asks `decorate()` again before it calls `act()`: never trust more of the browser, and never skip
that.

## Bundle

`./bundle.sh` packs this module as committed and the newest version tag of each extension into
`topology-bundle.tar.gz`, each in the directory Icinga Web expects. When a version tag is pushed, GitHub runs it
and puts the file on the release (`.github/workflows/release.yml`). So tag the extensions first. A new extension
has to be named in `bundle.sh` and in the table of `README.md`.

## Translations

Write texts in English inside `$this->translate()`, or `$this->translatePlural()` for a number. The English text is
the key, there are no ids. Put numbers and names in with `sprintf()`, not into the text.

`./translation.sh` finds all texts in the code, adds new ones to the `.po` file of each language, e.g.
`application/locale/de_DE/LC_MESSAGES/topology.po`, and compiles it to `topology.mo`. Translate the new entries
(empty `msgstr`), for example with Poedit or any text editor, then run it again. Commit both files. A new language
starts with `./translation.sh fr_FR`.

Icinga sets the translation domain of a module only in controllers and `configuration.php`. Forms extend
`Common\Form`, which sets it to `topology`. Any other class with the `Translation` trait has to set
`$this->translationDomain = 'topology'` in its constructor, else its texts stay English.
