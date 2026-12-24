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
./translation.sh            # update the translations, see below
./translation.sh --check    # fail if a translation is missing or outdated
./composer.sh audit --locked                 # known vulnerabilities in composer.lock
./vendor.sh --audit                          # known vulnerabilities in package-lock.json
./vendor.sh --check                          # fail if a library in public/js/vendor differs from its package
./composer.sh dump-autoload --optimize --strict-psr --strict-ambiguous --dry-run   # classes where PSR-4 says
```

## PHP

* `application/controllers`: one method per URL. It reads the parameters, checks the permission and puts the rest together.
* `application/forms`: the fields of a form and how it is saved.
* `library/Topology/Common`: what controllers and forms share: the database, the access of the user, Icinga's objects
* `library/Topology/Model`: the tables, for Icinga's ORM
* `library/Topology/Plan`: loads and computes, without HTML
* `library/Topology/Graph`: a plan as the elements Cytoscape draws
* `library/Topology/Label`: what an element, connection or group shows, as data for the JavaScript that draws it
* `library/Topology/Widget`: turns what was loaded into the HTML of the page around the plan
* `library/Topology/ProvidedHook`: what the module gives Icinga Web, the database migrations

## JavaScript libraries

Cytoscape, ELK and cytoscape-elk are unchanged copies of npm packages in `public/js/vendor`, Icinga Web loads them
from there. `package.json` names their versions, only to audit and update them. Dependabot proposes new versions
there, then the check `vendor` fails until the copies follow. To update, change the version in `package.json`, run
`./vendor.sh` and commit `package.json`, `package-lock.json` and the copies.

## Database schema

A new database gets its tables from `schema/mysql.schema.sql` or `schema/pgsql.schema.sql`, these always have the
whole schema. An existing one is updated by the files in `schema/mysql-upgrades` and `schema/pgsql-upgrades`, Icinga Web
runs them under Configuration > Migrations. After a release, a change to the schema goes into the whole schema, with its
version there, and into a new file for both databases, named after the next version of the module, e.g. `1.1.0.sql`:

* A released one never changes.
* It ends with its version: delete the row of it from `topology_schema`, then insert it with `success = 'y'`.
* It must work when run again, as MySQL can't roll back a failed one. Use `IF NOT EXISTS` where possible.
* Describe it in `providedDescriptions()` of `ProvidedHook/DbMigration.php`.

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
