# Limitations

This page lists what Psalm with this plugin misses or gets wrong.

## Types

- The release packages of Drupal 12 contain no tests, so Psalm does not know base classes such as `KernelTestBase`. It does if Composer installs core from source: run `composer config preferred-install.drupal/core source`, then `composer reinstall drupal/core`. See [the change record](https://www.drupal.org/node/3618953).
- Fields that a module adds in `hook_entity_base_field_info()` are `mixed`, and so is every other unknown property of an entity. A misspelled field is not reported.
- `hook_entity_type_alter()` and service providers can replace a class. The plugin gives the class of the definition. If a hook adds a handler or form that the definition does not name, you get the default class of core, or the declared type if core has no default.
- `getLinkTemplate('edit-form')` stays `string|false` after the check, because Psalm does not track a literal name with a separator such as `-`.
- A comparison of `id()` with `null` can be wrongly reported as impossible when the result of `isNew()` was saved in a variable before the entity changed, or when a configuration entity was made with `new` and not with `create()`.
- A subclass of `Request`, `UploadedFile` or `Connection` without a constructor of its own gets no report for a property that is never set. See [the issue of Psalm](https://github.com/vimeo/psalm/issues/19091).

## Configuration values

- Most configuration values can be `null`, but a missing check is not reported, except after an array function or a closure, where Psalm forgets this. An item in a list that is read as a whole counts as not `null`, unless the schema says `nullable`.
- A check for `null`, a cast or a type check of a required key counts as redundant if the schema is `FullyValidatable`, even where the key can be missing: in an update hook that adds it, or if the module of the configuration is not installed.
- A configuration value is `mixed` if it has no schema, if its type depends on another value (`[%parent.plugin]`), or if two modules define the type differently.
- A configuration value can have another type than the plugin says, because Drupal does not cast the overrides in `settings.php` and of modules, and the plugin does not read `hook_config_schema_info_alter()`.
- The name of a configuration object is lost in a property or parameter declared as `ImmutableConfig`, and its values are `mixed`. `@var ImmutableConfig<'system.site'>` keeps it.

## Taint analysis

- Stored XSS is not found, because stored content is no input.
- The value of a filter that is not exposed counts as input too, because whether a filter is exposed is configuration of the view.
- An item of the value of a Views filter stays reported after `if (is_numeric($this->value['min']))` alone, because Psalm does not narrow an item of a mixed value there. `isset()` before it, in the same condition, helps.
- Psalm does not report a `RedirectResponse` that is sent with `send()`, or a `SecuredRedirectResponse` whose `isSafe()` allows every URL, also if it loads its Symfony plugin. See [issue #122](https://github.com/psalm/psalm-plugin-drupal/issues/122).
- Keys that are assigned later, such as `$build['#pre_render'][] = $x`, are not checked.
- A form whose route only has `_entity_access` or `_custom_access` counts as a form for visitors.
- A header of a `Response` that is set after the constructor, as with `$response->headers->set()`, is not read.
- No report does not prove that the code is secure.
