# Configuration

This page is about `psalm.xml`: what `vendor/bin/psalm --init` writes into it, and how to change it.

## What init lists

Init lists the custom modules, themes and profiles that exist, without their tests. Where there is no `custom` directory, it lists all of that kind but `contrib`. In the repository of a module, init lists its code and its submodules, without tests.

Init also turns off the detection of unused code, see [how to turn it on](unused-code.md).

Drupal does not use `#[\Override]`, so init also tells Psalm not to ask for it. If your project uses the attribute, change [`ensureOverrideAttribute`](https://psalm.dev/docs/running_psalm/configuration/#ensureoverrideattribute) in `psalm.xml`, and keep the other attributes of `<psalm>`:

```xml
<psalm ensureOverrideAttribute="true">
```

## Existing `psalm.xml`

A project that already has a `psalm.xml` runs `vendor/bin/psalm-plugin enable psalm/plugin-drupal` instead of `--init`, see [using plugins](https://psalm.dev/docs/running_psalm/plugins/using_plugins/). It names its code in [`<projectFiles>`](https://psalm.dev/docs/running_psalm/configuration/#projectfiles) like this:

```xml
<projectFiles>
    <directory name="web/modules/custom"/>
    <ignoreFiles allowMissingFiles="true">
        <directory name="vendor"/>
        <directory name="web/modules/custom/**/tests"/>
    </ignoreFiles>
</projectFiles>
```

## File extensions

The plugin adds the file extensions `.module`, `.inc`, `.install`, `.theme`, `.profile` and `.engine`. Remove them from [`<fileExtensions>`](https://psalm.dev/docs/running_psalm/configuration/#fileextensions) if you have them there.

## Drupal and configuration directories

The plugin looks for Drupal in the directory of `psalm.xml`, in `web`, `docroot` and `html` below it, and then asks Composer. Name another directory like this:

```xml
<pluginClass class="Psalm\DrupalPlugin\Plugin">
    <drupalRoot>public</drupalRoot>
    <configDirectory>config/sync</configDirectory>
</pluginClass>
```

`configDirectory` is where the site exports its configuration. The plugin reads the fields of entities there. Without the option it looks in `config/sync` and `config/default`.

`vendor/bin/psalm --init` writes these options when Drupal or the exported configuration is at an unusual place.

## Stored text

By default, Psalm does not report text that Drupal has stored, such as the title of a node, when it reaches HTML without an escape. Turn these reports on like this:

```xml
<pluginClass class="Psalm\DrupalPlugin\Plugin">
    <storedContentIsInput>true</storedContentIsInput>
</pluginClass>
```

The value is `true` or `false`. Psalm stops with an error if it is anything else. `vendor/bin/psalm --init` does not write this option.

The reports have a type of their own, [`TaintedStoredHtml`](issues/TaintedStoredHtml.md), so you can give them another severity than the reports about the input of a request. [Taint analysis](taint-analysis.md#stored-text) lists what counts as stored text.
