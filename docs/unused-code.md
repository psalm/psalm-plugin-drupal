# Unused code

The plugin counts these as used when Psalm looks for unused code, see [`findUnusedCode`](https://psalm.dev/docs/running_psalm/configuration/#findunusedcode):

- classes and methods that a YAML file of a module names, or one of core if you analyze code of core
- methods of services that `factory`, `configurator` or `calls` names, and those that the tags `access_check` and `service_collector` name
- methods that a service provider names in `addMethodCall()`, if the ID of the service is a literal string
- methods that `callback` names in a file of `config/schema`
- plugins, entities, render elements and Drush commands, by their namespace
- routes and console commands, by their attribute. The parameters of a controller are still reported.
- methods with a Drush command or hook, by attribute or annotation, in a class directly in `Drush`, or below `Commands`, `Drush\Commands` or `Drush\Hooks`
- hooks with `#[Hook]`, on a class or a method, with their parameters, and the public methods that an event subscriber declares itself. Those of its traits count if the class or the trait has the name as a string.
- callbacks such as `'::submitForm'`, `[static::class, 'process']`, `'my.service:build'`, `static::class . ':build'` and `static::SERVICE . ':build'`, with their parameters
- the parameters of a function whose docblock starts with `Implements hook_...()`
- the properties of plugin attributes, plugin annotations and validation constraints, and those that `config_export` of a configuration entity names
