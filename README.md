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
composer require --dev psalm/plugin-drupal:dev-master
vendor/bin/psalm --init web/modules/custom
```

There is no release yet, so Composer needs `dev-master`. If the project already has a `psalm.xml`, run `vendor/bin/psalm-plugin enable psalm/plugin-drupal` instead of `--init`.

`psalm.xml` names your own code:

```xml
<projectFiles>
    <directory name="web/modules/custom"/>
</projectFiles>
```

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

## What it does

### Types

- Finds the classes of modules, profiles and themes, which Composer does not autoload.
- Knows the functions and constants of `core/includes` and of `.module`, `.install`, `.profile` and `.theme` files.
- Gives `\Drupal::service('renderer')` and `$container->get('renderer')` the class from `*.services.yml`, also through `alias` and `parent`.
- Reports [`DeprecatedService`](docs/issues/DeprecatedService.md) when these two calls ask for a service or an alias that `*.services.yml` marks as deprecated. See [all issues of the plugin](docs/issues/index.md).
- Knows that `Url::toString()`, `generateFromRoute()` of the URL generator and `assemble()` of the unrouted URL assembler return a `string`, and a `GeneratedUrl` only if you ask for the metadata.
- Allows translated text and other Drupal markup to be joined with strings using `.` and `.=`.
- Knows that `id()` of an entity is not null once `isNew()` was false, and with Psalm 7.59 or newer, that `getKey()` and `getLinkTemplate()` of an entity type return a string after `hasKey()` and `hasLinkTemplate()`.
- Reads the entity types and field types of core, contributed and custom modules:

```php
$storage = $entity_type_manager->getStorage('node'); // NodeStorage<Node>
$node = $storage->load(1);                           // Node|null
$entity_type_manager->getViewBuilder('node');        // NodeViewBuilder

$node->title->value;         // string|null
$node->get('uid')->entity;   // User|null
$node->created->value;       // int|string|null
```

A number is `int|string` because Drupal lets the database return numbers as strings.

Psalm knows a field if the entity class defines it in `baseFieldDefinitions()`, or if a `field.storage.*.yml` file does.

### Taint analysis

| Input | Not input |
|---|---|
| query string, POST data, cookies, headers and body of the request | route attributes |
| parameters of a path, as arguments of controllers and forms | parameters converted to an object |
| values of forms | forms that configure the site |
| names and types of uploaded files | configuration and stored content |

| Reported | Not reported |
|---|---|
| `Markup::create()`, `FormattableMarkup`, `Response` | `#markup`, `#prefix`, `#suffix`: the renderer filters them |
| `Connection::query()`, `where()`, `having()`, `addExpression()`, `expression()`, joins | placeholders and `condition()` |
| `#template` of an `inline_template` | its `#context` |
| `#pre_render`, `#lazy_builder` and other callbacks in a render array | |
| `TrustedRedirectResponse` | `RedirectResponse`: Drupal keeps it on the site |
| `FileSystemInterface::delete()`, `deleteRecursive()`, `unlink()` | |

A form configures the site if it extends `ConfigFormBase`, belongs to a plugin or to a configuration entity, or if all of its routes ask for a permission with `restrict access: true`. The Drupal security team does not treat what such a permission allows as a vulnerability.

### Unused code

These count as used:

- classes and methods that a YAML file of a module names
- plugins, entities, render elements and Drush commands, by their namespace
- routes and console commands, by their attribute
- hooks with `#[Hook]`, on a class or a method, and the methods of event subscribers
- callbacks such as `'::submitForm'` and `[static::class, 'process']`
- the properties of plugin attributes, plugin annotations and validation constraints, and those that `config_export` of a configuration entity names

## Limitations

- The release packages of Drupal 12 contain no tests, so Psalm does not know base classes such as `KernelTestBase`. It does if Composer installs core from source: run `composer config preferred-install.drupal/core source`, then `composer reinstall drupal/core`. See [the change record](https://www.drupal.org/node/3618953).
- Fields that a module adds in `hook_entity_base_field_info()` are `mixed`, and so is every other unknown property of an entity. A misspelled field is not reported.
- `hook_entity_type_alter()` and service providers can replace a class. The plugin gives the class of the definition. If a hook adds a handler or form that the definition does not name, you get the default class of core, or the declared type if core has no default.
- `getLinkTemplate('edit-form')` stays `string|false` after the check, because Psalm does not track a literal name with a separator such as `-`.
- A comparison of `id()` with `null` can be wrongly reported as impossible when the result of `isNew()` was saved in a variable before the entity changed, or when a configuration entity was made with `new` and not with `create()`.
- Stored XSS is not found, because stored content is no input.
- Keys that are assigned later, such as `$build['#pre_render'][] = $x`, are not checked.
- A form whose route only has `_entity_access` or `_custom_access` counts as a form for visitors.
- `Response` is reported for every content type, `text/plain` included.
- No report does not prove that the code is secure.

Report a vulnerability in a module to the [Drupal Security Team](https://www.drupal.org/drupal-security-team/general-information), not in a public issue.

## Development

```shell
composer install
composer cs      # fix the code style of the plugin
composer check   # composer.json, code style, dependencies, docs of the issues, types with Psalm, fixtures in tests/psalm
```

A nightly workflow also runs `composer check` against the development branches of Psalm and Drupal, and opens an issue when it fails, so that a break shows up before their release.

`bin/ci/install-smoke.sh 12` runs the installation steps above in a fresh Drupal 12 project, and it takes the major version of Drupal as its argument.
