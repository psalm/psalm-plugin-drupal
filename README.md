<p align="center">
  <a href="https://psalm.dev"><img src="https://raw.githubusercontent.com/psalm/psalm.dev/master/assets/images/logo.svg" alt="Psalm" height="64" align="middle"></a>
  &nbsp;&nbsp;&nbsp;
  <a href="https://www.drupal.org"><img src="https://upload.wikimedia.org/wikipedia/commons/7/75/Druplicon.vector.svg" alt="Drupal" height="64" align="middle"></a>
</p>

<h1 align="center">Drupal plugin for Psalm</h1>

<p align="center">
  <a href="https://shepherd.dev/github/psalm/psalm-plugin-drupal"><img src="https://shepherd.dev/github/psalm/psalm-plugin-drupal/coverage.svg" alt="Type coverage"></a>
</p>

This plugin teaches [Psalm](https://psalm.dev) how Drupal 11.3 or newer and Drupal 12 work, so that Psalm finds more real problems in your modules and themes and reports fewer false positives:

- **Type errors** in code that uses services, entities, fields and other Drupal APIs
- **Security vulnerabilities**, such as SQL injection and cross-site scripting, by following user input through the code (taint analysis)
- **Dead code**: classes and methods that neither your code nor Drupal uses

The plugin only reads the files of the project. It needs no installed site and no database.

## Installation

```shell
composer require --dev psalm/plugin-drupal
vendor/bin/psalm --init
```

Init lists the custom modules, themes and profiles that exist, without their tests. Where there is no `custom` directory, it lists all of that kind but `contrib`. In the repository of a module, init lists its code and its submodules, without tests.

A project that already has a `psalm.xml` runs `vendor/bin/psalm-plugin enable psalm/plugin-drupal` instead of `--init`. It names its code like this:

```xml
<projectFiles>
    <directory name="web/modules/custom"/>
    <ignoreFiles allowMissingFiles="true">
        <directory name="vendor"/>
        <directory name="web/modules/custom/**/tests"/>
    </ignoreFiles>
</projectFiles>
```

With existing errors, `vendor/bin/psalm --set-baseline` records them in a baseline. The baseline also hides security issues, so look at the `Tainted*` issues first.

The plugin adds the file extensions `.module`, `.inc`, `.install`, `.theme`, `.profile` and `.engine`. Remove them from `<fileExtensions>` if you have them there.

## Configuration

The plugin looks for Drupal in the directory of `psalm.xml`, in `web`, `docroot` and `html` below it, and then asks Composer. Name another directory like this:

```xml
<pluginClass class="Psalm\DrupalPlugin\Plugin">
    <drupalRoot>public</drupalRoot>
    <configDirectory>config/sync</configDirectory>
</pluginClass>
```

`configDirectory` is where the site exports its configuration. The plugin reads the fields of entities there. Without the option it looks in `config/sync` and `config/default`.

`vendor/bin/psalm --init` writes these options when Drupal or the exported configuration is at an unusual place.

## What it does

### Types

- Finds the classes of modules, profiles and themes, which Composer does not autoload.
- Knows the functions and constants of `core/includes` and of `.module`, `.install`, `.profile` and `.theme` files.
- Knows the functions of an installed Drush, such as `dt()`.
- Gives `\Drupal::service('renderer')` and `$container->get('renderer')` the class from `*.services.yml`, also through `alias` and `parent`.
- Reports [`DeprecatedService`](docs/issues/DeprecatedService.md) when these two calls ask for a service or an alias that `*.services.yml` marks as deprecated, or when a `*.services.yml` file of your code passes one to another service. See [all issues of the plugin](docs/issues/index.md).
- Knows that `Url::toString()`, `generateFromRoute()` of the URL generator and `assemble()` of the unrouted URL assembler return a `string`, and a `GeneratedUrl` only if you ask for the metadata.
- Knows that `extend()` of a query returns the extender, such as `PagerSelectExtender`, so that its methods and its SQL checks work. Psalm still reports `ArgumentTypeCoercion` if you give the class as a string.
- Allows translated text and other Drupal markup to be joined with strings using `.` and `.=`.
- Knows that `id()` of an entity is not null once `isNew()` was false, and that `getKey()` and `getLinkTemplate()` of an entity type return a string after `hasKey()` and `hasLinkTemplate()`.
- Reads the entity types and field types of core, contributed and custom modules:

```php
$storage = $entity_type_manager->getStorage('node'); // NodeStorage<Node>
$node = $storage->load(1);                           // Node|null

$node->title->value;         // string|null
$node->get('uid')->entity;   // User|null
$node->created->value;       // int|string|null
```

A number is `int|string` because Drupal lets the database return numbers as strings.

Psalm knows a field if the entity class defines it in `baseFieldDefinitions()`, or if a `field.storage.*.yml` file does.

- Gives the values of configuration the types that core and the extensions have in `config/schema/*.yml`:

```php
\Drupal::config('system.site')->get('name');                           // string|null
\Drupal::config('system.cron')->get('threshold.requirements_warning'); // int
```

Only a schema with the constraint `FullyValidatable`, such as `system.cron`, tells which values are always there. The others can be `null`.

### Taint analysis

| Input | Not input |
|---|---|
| query string, POST data, cookies, headers and body of the request | route attributes |
| parameters of a path, as arguments of controllers and forms | parameters converted to an object |
| values of forms | forms that configure the site |
| names and types of uploaded files | configuration and stored content |
| values of filters and arguments of Views, in SQL | operators and choices from a list, and handlers whose `$query` is declared as the query of another backend |

| Reported | Not reported |
|---|---|
| `Markup::create()`, `FormattableMarkup`, `Response` | `#markup`, `#prefix`, `#suffix`: the renderer filters them |
| the text of `t()` and `TranslatableMarkup`, and their `@`, `%` and `:` arguments in SQL | those arguments in HTML, unless `@` or `%` holds markup: core escapes them |
| `Connection::query()`, `prepareStatement()`, `queryTemporary()`, `where()`, `having()`, `addExpression()`, `expression()`, joins, `new UpsertUpdateExpression()`, `addWhereExpression()` and `addHavingExpression()` of Views | placeholders and `condition()` |
| `#template` of an `inline_template` | its `#context` |
| `Response` with another type or without one | `JsonResponse`, and a `Response` whose constructor gets an attachment or the type `text/plain`, `text/csv`, `text/css`, `application/json` or `application/pdf` |
| `#pre_render`, `#lazy_builder` and other callbacks in a render array | |
| `TrustedRedirectResponse`, also through `Url::fromUri()` and `assemble()` (not for `base:` URIs) | `RedirectResponse`: Drupal keeps it on the site |
| `FileSystemInterface::delete()`, `deleteRecursive()`, `unlink()` | |
| names, and URLs in `href`, `xlink:href`, `src`, `action` and `formaction`, set on an `Attribute` with `[]` or `setAttribute()` | its other values: core escapes them |

A form configures the site if it extends `ConfigFormBase`, belongs to a plugin or to a configuration entity, or if all of its routes ask for a permission with `restrict access: true`. The routes of the forms that extend it count too. The Drupal security team does not treat what such a permission allows as a vulnerability.

### Unused code

These count as used:

- classes and methods that a YAML file of a module names
- plugins, entities, render elements and Drush commands, by their namespace
- routes and console commands, by their attribute
- methods with a Drush command or hook, by attribute or annotation, in a class directly in `Drush`, or below `Commands`, `Drush\Commands` or `Drush\Hooks`
- hooks with `#[Hook]`, on a class or a method, and the public methods that an event subscriber declares itself
- callbacks such as `'::submitForm'` and `[static::class, 'process']`
- the properties of plugin attributes, plugin annotations and validation constraints, and those that `config_export` of a configuration entity names

## Limitations

- The release packages of Drupal 12 contain no tests, so Psalm does not know base classes such as `KernelTestBase`. It does if Composer installs core from source: run `composer config preferred-install.drupal/core source`, then `composer reinstall drupal/core`. See [the change record](https://www.drupal.org/node/3618953).
- Fields that a module adds in `hook_entity_base_field_info()` are `mixed`, and so is every other unknown property of an entity. A misspelled field is not reported.
- `hook_entity_type_alter()` and service providers can replace a class. The plugin gives the class of the definition.
- `getLinkTemplate('edit-form')` stays `string|false` after the check, because Psalm does not track a literal name with a separator such as `-`.
- A comparison of `id()` with `null` can be wrongly reported as impossible when the result of `isNew()` was saved in a variable before the entity changed, or when a configuration entity was made with `new` and not with `create()`.
- Most configuration values can be `null`, but a missing check is not reported, except after an array function or a closure, where Psalm forgets this. An item in a list that is read as a whole counts as not `null`, unless the schema says `nullable`.
- A check for `null`, a cast or a type check of a required key counts as redundant if the schema is `FullyValidatable`, even where the key can be missing: in an update hook that adds it, or if the module of the configuration is not installed.
- A configuration value is `mixed` if it has no schema, if its type depends on another value (`[%parent.plugin]`), or if two modules define the type differently.
- A configuration value can have another type than the plugin says, because Drupal does not cast the overrides in `settings.php` and of modules, and the plugin does not read `hook_config_schema_info_alter()`.
- The name of a configuration object is lost in a property or parameter declared as `ImmutableConfig`, and its values are `mixed`. `@var ImmutableConfig<'system.site'>` keeps it.
- Stored XSS is not found, because stored content is no input.
- The value of a filter that is not exposed counts as input too, because whether a filter is exposed is configuration of the view.
- An item of the value of a Views filter stays reported after `if (is_numeric($this->value['min']))` alone, because Psalm does not narrow an item of a mixed value there. `isset()` before it, in the same condition, helps.
- Keys that are assigned later, such as `$build['#pre_render'][] = $x`, are not checked.
- A form whose route only has `_entity_access` or `_custom_access` counts as a form for visitors.
- A header of a `Response` that is set after the constructor, as with `$response->headers->set()`, is not read.
- No report does not prove that the code is secure.

Report a vulnerability in a module to the [Drupal Security Team](https://www.drupal.org/drupal-security-team/general-information), not in a public issue.

## Development

```shell
composer install
composer cs      # fix the code style of the plugin
composer check   # composer.json, code style, dependencies, docs of the issues, types with Psalm, fixtures in tests/psalm, a run on one path
```

A nightly workflow also runs `composer check` against the development branches of Psalm and Drupal, and opens an issue when it fails, so that a break shows up before their release.

`bin/ci/install-smoke.sh 12` runs the installation steps above in a fresh Drupal 12 project, and it takes the major version of Drupal as its argument.

### Ecosystem diff

[psalm/ecosystem-diff](https://github.com/psalm/ecosystem-diff) runs Psalm on real Drupal projects with the plugin before and after a change. A pull request that changes `src/`, `stubs/` or `composer.json` gets a comment with the difference. The run takes the projects of the group `default`, and the groups that `paths` in `tests/ecosystem/apps.yml` adds for the changed files. A member or collaborator of the repository can ask for more projects with a comment like `/ecosystem-diff full`, and `/ecosystem-diff help` lists them.

Run it locally. It needs git, PHP, Composer and [yq](https://github.com/mikefarah/yq) 4, and it measures committed changes only:

```shell
tests/ecosystem/run my-branch                        # against the merge base with master
tests/ecosystem/run --apps "full" my-branch          # all projects
tests/ecosystem/run --self-check my-branch           # the same commit twice, exit code 0 without a difference
```

The report has a table with one row per project: issues added, removed and changed, taint, type coverage, time and memory. A difference never fails a pull request. Read samples of each type that grew, because a more precise type can turn a `Mixed*` issue into a real one. The projects and all issues are in `~/.cache/psalm-ecosystem-diff/`.

To add a project, edit `tests/ecosystem/apps.yml`:

1. Pin a full commit SHA in `ref`.
2. Write one line of facts in `why`.
3. Put it in groups. `default` runs on every pull request. The whole check, that is the preparation, the slowest project and the report, takes at most five minutes. A slow project goes to `full`.
4. Run `tests/ecosystem/run --apps my-project --self-check HEAD` before the pull request.
5. Check the report: more than zero issues, your files in it, no files of core or of `contrib`.

`dirs` picks what Psalm analyses, but an ignored directory of `tests/ecosystem/psalm.xml` wins over `dirs`. With `web` ignored there, a site would have no issues at all and the check would still pass.
