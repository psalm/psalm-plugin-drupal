# Unused code

`vendor/bin/psalm --init` turns this detection off for a Drupal site, module, theme or profile. Turn it on in `psalm.xml`:

```xml
<psalm findUnusedCode="true">
```

Keep the other attributes of `<psalm>`. This also reports unused variables and parameters.

## What counts as used

The plugin counts these as used when Psalm looks for unused code, see [`findUnusedCode`](https://psalm.dev/docs/running_psalm/configuration/#findunusedcode):

- classes and methods that a YAML file of a module names
- plugins, entities, render elements and Drush commands, by their namespace
- routes and console commands, by their attribute. The parameters of a controller are still reported.
- methods with a Drush command or hook, by attribute or annotation, in a class directly in `Drush`, or below `Commands`, `Drush\Commands` or `Drush\Hooks`
- hooks with `#[Hook]`, on a class or a method, with their parameters, and the public methods that an event subscriber declares itself
- callbacks such as `'::submitForm'`, `[static::class, 'process']`, `'my.service:build'` and `static::class . ':build'`, with their parameters
- the parameters of a function whose docblock starts with `Implements hook_...()`
- the properties of plugin attributes, plugin annotations and validation constraints, and those that `config_export` of a configuration entity names
