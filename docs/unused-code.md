# Unused code

The plugin counts these as used when Psalm looks for unused code, see [`findUnusedCode`](https://psalm.dev/docs/running_psalm/configuration/#findunusedcode):

- classes and methods that a YAML file of a module names
- plugins, entities, render elements and Drush commands, by their namespace
- routes and console commands, by their attribute
- methods with a Drush command or hook, by attribute or annotation, in a class directly in `Drush`, or below `Commands`, `Drush\Commands` or `Drush\Hooks`
- hooks with `#[Hook]`, on a class or a method, and the public methods that an event subscriber declares itself
- callbacks such as `'::submitForm'` and `[static::class, 'process']`
- the properties of plugin attributes, plugin annotations and validation constraints, and those that `config_export` of a configuration entity names
