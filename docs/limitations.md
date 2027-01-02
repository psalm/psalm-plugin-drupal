# Limitations

This page lists what Psalm with this plugin misses or gets wrong.

## Types

- The release packages of Drupal 12 contain no tests, so Psalm does not know base classes such as `KernelTestBase`. It does if Composer installs core from source: run `composer config preferred-install.drupal/core source`, then `composer reinstall drupal/core`. See [the change record](https://www.drupal.org/node/3618953).
- Fields that a module adds in `hook_entity_base_field_info()` are `mixed`, and so is every other unknown property of an entity. A misspelled field is not reported.
- `hook_entity_type_alter()` and service providers can replace a class. The plugin gives the class of the definition. If a hook adds a handler or form that the definition does not name, you get the default class of core, or the declared type if core has no default.
- `getLinkTemplate('edit-form')` stays `string|false` after the check, because Psalm does not track a literal name with a separator such as `-`.
- A comparison of `id()` with `null` can be wrongly reported as impossible when the result of `isNew()` was saved in a variable before the entity changed, or when a configuration entity was made with `new` and not with `create()`.
- The result of an entity query stays `array<int|string, string>|int` if other code may call `count()` on the query, for example after you pass it to a function or keep it in a property. For a parameter with the type `QueryInterface` it stays `array|int`, as Drupal declares it. A call of `count()` in the same function makes it an `int`.
- A subclass of `Request`, `UploadedFile` or `Connection` without a constructor of its own gets no report for a property that is never set. See [the issue of Psalm](https://github.com/vimeo/psalm/issues/19091).
- `parent::form()` and `parent::actionsElement()` of an entity form are `mixed` if the parent is another class that overrides the method without a return type.

## Hooks

- A function counts as a hook only if its docblock says `Implements hook_...()` and the function has the name of that hook. A method needs the attribute `#[Hook]`.
- A hook gets no types if no `*.api.php` file declares it, or if several declarations fit its name and have different types.
- A hook for one entity type gets `EntityInterface`, as the declaration has it: `hook_node_presave()` does not get `NodeInterface`.
- `$form` and `$variables` are an `array`, so the values in them are `mixed`.
- Psalm still asks for a return type if the hook returns a value and its declaration has `void`, or if the declaration has no return type and its example returns a value. The result of `hook_schema()` gets no type either.
- A method gets types only in the class that declares it and has its `#[Hook]`. A method of a trait, a method that the class inherits, a method that overrides one of a parent or an interface, and a method that a subclass overrides get none. A hook that a subclass adds for a method of its parent does not count.
- Psalm knows the functions in `*.api.php` files, although Drupal does not load them. A call of `hook_cron()` is not reported, and a function that a loaded file declares under the same name has the types of the `*.api.php` file.

## Configuration values

- Most configuration values can be `null`, but a missing check is not reported, except after an array function or a closure, where Psalm forgets this. An item in a list that is read as a whole counts as not `null`, unless the schema says `nullable`.
- A check for `null`, a cast or a type check of a required key counts as redundant if the schema is `FullyValidatable`, even where the key can be missing: in an update hook that adds it, or if the module of the configuration is not installed.
- A configuration value is `mixed` if it has no schema, if its type depends on another value (`[%parent.plugin]`), or if two modules define the type differently.
- A configuration value can have another type than the plugin says, because Drupal does not cast the overrides in `settings.php` and of modules, and the plugin does not read `hook_config_schema_info_alter()`.
- The name of a configuration object is lost in a property or parameter declared as `ImmutableConfig`, and its values are `mixed`. `@var ImmutableConfig<'system.site'>` keeps it.

## Taint analysis

- Stored XSS is not found, because stored content is no input.
- Psalm does not report a `RedirectResponse` that is sent with `send()`, or a `SecuredRedirectResponse` whose `isSafe()` allows every URL, also if it loads its Symfony plugin. See [issue #122](https://github.com/psalm/psalm-plugin-drupal/issues/122).
- Keys that are assigned later, such as `$build['#pre_render'][] = $x`, are not checked.
- Input in the keys of a render array is not followed through `Element::children()`, `getVisibleChildren()` and `properties()`, and input in `$form` is not followed through `parent::form()` and `parent::actionsElement()` of an entity form.
- A form whose route only has `_entity_access` or `_custom_access` counts as a form for visitors.
- A parameter with a type in `options.parameters` is not input in an access callback. Drupal still passes the raw text to an argument that has no class as its type.
- A header of a `Response` that is set after the constructor, as with `$response->headers->set()`, is not read.
- No report does not prove that the code is secure.
