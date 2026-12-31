# psalm/plugin-drupal

A [Psalm](https://psalm.dev) plugin for Drupal 11. Psalm learns where modules are, which class a service has, what input of a visitor is, and which code Drupal calls.

It reads the files of the project. It needs no installed site and no database.

## Installation

```shell
composer require --dev psalm/plugin-drupal
vendor/bin/psalm-plugin enable psalm/plugin-drupal
```

Name your own code in `psalm.xml`:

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
</pluginClass>
```

## What it does

### Types

- Finds the classes of modules, profiles and themes, which Composer does not autoload.
- Knows the functions and constants of `core/includes` and of `.module`, `.install`, `.profile` and `.theme` files.
- Gives `\Drupal::service('renderer')` and `$container->get('renderer')` the class from `*.services.yml`, also through `alias` and `parent`.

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
| `Connection::query()`, `where()`, `having()`, `addExpression()`, joins | placeholders and `condition()` |
| `#template` of an `inline_template` | its `#context` |
| `#pre_render`, `#lazy_builder` and other callbacks in a render array | |
| `TrustedRedirectResponse` | `RedirectResponse`: Drupal keeps it on the site |
| `FileSystemInterface::delete()`, `deleteRecursive()`, `unlink()` | |

A form configures the site if it extends `ConfigFormBase`, belongs to a plugin or to a configuration entity, or if all of its routes ask for a permission with `restrict access: true`. The Drupal security team does not treat what such a permission allows as a vulnerability.

### Unused code

These count as used:

- classes and methods that a YAML file of a module names
- plugins, entities, render elements and Drush commands, by their namespace
- methods with `#[Hook]`, and those of event subscribers
- callbacks such as `'::submitForm'` and `[static::class, 'process']`

## Limitations

- Fields of entities have no types yet: `$node->field_tags` is unknown.
- `getStorage('node')` returns `EntityStorageInterface`, not the storage of nodes.
- Stored XSS is not found, because stored content is no input.
- Keys that are assigned later, such as `$build['#pre_render'][] = $x`, are not checked.
- A form whose route only has `_entity_access` or `_custom_access` counts as a form for visitors.
- `Response` is reported for every content type, `text/plain` included.
- No report does not prove that the code is secure.

Report a vulnerability in a module to the [Drupal Security Team](https://www.drupal.org/drupal-security-team/general-information), not in a public issue.

## Development

```shell
composer install
composer check   # Psalm on the plugin itself, then the fixtures in tests/psalm
```
