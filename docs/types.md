# Types

This page lists what the plugin tells Psalm about the types of Drupal. For what stays unknown or can be wrong, see the limitations of [types](limitations.md#types) and of [configuration values](limitations.md#configuration-values).

## Classes and functions

The plugin:

- Finds the classes of modules, profiles and themes, which Composer does not autoload.
- Knows the functions and constants of `core/includes` and of `.module`, `.install`, `.profile` and `.theme` files.
- Knows the functions of an installed Drush, such as `dt()`.

## Services

The plugin:

- Gives `\Drupal::service('renderer')` and `$container->get('renderer')` the class from `*.services.yml`, also through `alias` and `parent`.
- Reports [`DeprecatedService`](issues/DeprecatedService.md) when these two calls ask for a service or an alias that `*.services.yml` marks as deprecated, or when a `*.services.yml` file of your code passes one to another service. See [all issues of the plugin](issues/index.md).

## Entities and fields

The plugin:

- Knows that `id()` of an entity is not null once `isNew()` was false, and that `getKey()` and `getLinkTemplate()` of an entity type return a string after `hasKey()` and `hasLinkTemplate()`.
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

The result of an entity query is an array of ids, or an `int` after `count()`:

```php
$query = \Drupal::entityQuery('node')->accessCheck(TRUE);
$ids = $query->execute();   // array<int|string, string>

$query->count();
$total = $query->execute(); // int
```

The same holds for `$storage->getQuery()`. The result of an aggregate query is a list of rows, or an `int` after `count()`.

## Configuration values

The plugin:

- Gives the values of configuration the types that core and the extensions have in `config/schema/*.yml`:

```php
\Drupal::config('system.site')->get('name');                           // string|null
\Drupal::config('system.cron')->get('threshold.requirements_warning'); // int
```

Only a schema with the constraint `FullyValidatable`, such as `system.cron`, tells which values are always there. The others can be `null`.

## Hooks

The plugin:

- Gives the implementation of a hook the types that core and the modules declare for it in `*.api.php` files:

```php
/**
 * Implements hook_entity_presave().
 */
function example_entity_presave($entity) { // EntityInterface, returns void
  $entity->id();
}

#[Hook('form_node_form_alter')]
public function alterNodeForm(&$form, $form_state) {} // array, FormStateInterface, returns void
```

- Gives a type only to a parameter or a result for which your code declares none. So Psalm does not report `MissingParamType` and `MissingReturnType` for it.
- Knows the placeholders in the names of hooks, such as `hook_form_FORM_ID_alter()`, `hook_ENTITY_TYPE_presave()` and `hook_preprocess_HOOK()`.
- Corrects some types that core documents wrongly, such as the fields that `hook_entity_base_field_info_alter()` gets.

## Other APIs

The plugin:

- Knows that `Element::children()` and `Element::getVisibleChildren()` return a list of keys, which can be integers, and that `Element::properties()` returns strings.
- Knows that `parent::form()` and `parent::actionsElement()` return an array in a class that extends `EntityForm` or `ContentEntityForm`.
- Knows that `Url::toString()`, `generateFromRoute()` of the URL generator and `assemble()` of the unrouted URL assembler return a `string`, and a `GeneratedUrl` only if you ask for the metadata.
- Knows that `extend()` of a query returns the extender, such as `PagerSelectExtender`, so that its methods and its SQL checks work. Psalm still reports `ArgumentTypeCoercion` if you give the class as a string.
- Allows translated text and other Drupal markup to be joined with strings using `.` and `.=`. In a file without strict types, they may also be an argument if the native type of the parameter is `string` or `?string`, as in `mb_strtolower($this->t('Name'))`. This works only where the plugin can tell which function or method is called: Psalm still reports the argument for closures, `static::` and some methods of PHP classes.
