<p align="center">
  <a href="https://psalm.dev"><img src="https://raw.githubusercontent.com/psalm/psalm.dev/master/assets/images/logo.svg" alt="Psalm" height="64" align="middle"></a>
  &nbsp;&nbsp;&nbsp;
  <a href="https://www.drupal.org"><img src="https://upload.wikimedia.org/wikipedia/commons/7/75/Druplicon.vector.svg" alt="Drupal" height="64" align="middle"></a>
</p>

<h1 align="center">Drupal plugin for Psalm</h1>

<p align="center">
  <a href="https://shepherd.dev/github/psalm/psalm-plugin-drupal"><img src="https://shepherd.dev/github/psalm/psalm-plugin-drupal/coverage.svg" alt="Type coverage"></a>
</p>

This plugin teaches [Psalm](https://psalm.dev) how Drupal works, so that Psalm finds more real problems in your modules and themes and reports fewer false positives. It covers types, taint analysis and dead code. The plugin only reads the files of the project: it needs no installed site and no database.

## Requirements

- PHP 8.3 or newer
- Drupal 11.3 or newer, or Drupal 12
- Psalm 7.61 or newer

## Installation

```shell
composer require --dev psalm/plugin-drupal
vendor/bin/psalm --init
```

If you already have a `psalm.xml`, see [Configuration](docs/configuration.md#existing-psalmxml). With existing errors, `vendor/bin/psalm --set-baseline` records them in a [baseline](https://psalm.dev/docs/running_psalm/dealing_with_code_issues/#using-a-baseline-file). The baseline also hides security issues, so look at the `Tainted*` issues first.

## What it does

- [Types](docs/types.md): Psalm finds type errors in code that uses services, entities, fields, configuration values, hooks and other Drupal APIs.
- [Taint analysis](docs/taint-analysis.md): Psalm follows user input through the code and finds security vulnerabilities, such as SQL injection and cross-site scripting.
- [Unused code](docs/unused-code.md): Psalm finds classes and methods that neither your code nor Drupal uses. Init leaves this off, so you turn it on in `psalm.xml`.
- [Issues of the plugin](docs/issues/index.md): what they mean and how to silence them.

## Documentation

- [Configuration](docs/configuration.md): an existing `psalm.xml`, the options of the plugin and what init writes.
- [Limitations](docs/limitations.md): what Psalm misses or gets wrong.

## Contributing

See [how to work on the plugin](docs/contributing/README.md).
