<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin;

use Psalm\Plugin\InitConfig;

/**
 * What a Drupal project needs in the psalm.xml that `psalm --init` creates
 */
final class InitialConfig
{
    /** What Psalm lists for Drupal in the project directory itself, when composer.json has no `autoload` */
    private const GUESSED = [
        'core', 'modules', 'profiles', 'sites', 'themes', 'autoload.php', 'autoload_runtime.php', 'index.php', 'update.php',
    ];

    public static function configure(InitConfig $init): void
    {
        $dir = \strtr((string) \realpath($init->projectDir), '\\', '/');
        if (Project::glob("$dir/*.info.yml") !== []) {
            return; // the repository of one extension
        }

        $core = \strtr((string) Project::findCore($dir), '\\', '/');
        if (!\str_starts_with($core, "$dir/")) {
            return;
        }

        $root = \substr(\dirname($core) . '/', \strlen($dir) + 1); // `web/`, or empty
        if (!\is_file("$dir/{$root}index.php")) {
            return; // no scaffolded site: core is only a dependency in vendor/
        }

        $guessed = [];
        $named = [];
        foreach ($init->xml->projectFiles?->children() ?? [] as $path) {
            if ($path->getName() === 'ignoreFiles') {
                continue;
            }
            $name = \rtrim(\strtr((string) $path['name'], '\\', '/'), '/');
            $name = \str_starts_with($name, './') ? \substr($name, 2) : $name;
            if ($name === '.') {
                return;
            }
            if ($root === '' ? \in_array($name, self::GUESSED, true) : "$name/" === $root) {
                $guessed[$name] = $path;
            } else {
                $named[] = "$name/";
            }
        }
        // Psalm's guess for Drupal in the project directory always has `core`: without it, the project names these
        if ($root === '' && !isset($guessed['core'])) {
            $named = [...$named, ...\array_map(static fn(string $name): string => "$name/", \array_keys($guessed))];
            $guessed = [];
        }
        foreach ($guessed as $path) {
            unset($path[0]); // removes the element itself
        }

        $has_own_code = false;
        foreach (['modules', 'themes', 'profiles'] as $type) {
            $directory = $root . $type;
            $path = "$directory/custom";
            $ignored = [];
            if (\is_dir("$dir/$path")) {
                $has_own_code = true;
            } else {
                $path = $directory;
                $ignored[] = "$directory/contrib";
            }
            $init->addProjectFiles([$path]);
            $named_here = \array_filter($named, static fn(string $name): bool => \str_starts_with($name, "$directory/"));
            $has_own_code = $has_own_code || $named_here !== [];
            // Psalm refuses to ignore a part of a directory that the user or composer.json names, and then drops all
            // changes of the plugin
            if ($named_here === []) {
                $ignored[] = "$path/**/tests";
                $init->addIgnoreFiles($ignored);
            }
        }
        if (!$has_own_code) {
            $init->printMessage(
                "No custom directory in {$root}modules, {$root}themes or {$root}profiles. Psalm analyzes these"
                . ' directories without contrib, so it finds the code that you add there. If your code is elsewhere,'
                . ' name its directory in <projectFiles> of psalm.xml.',
            );
        }

        $options = [];
        $drupal_root = \rtrim($root, '/');
        if (!\in_array($drupal_root, ['', 'web', 'docroot', 'html'], true)) {
            $options['drupalRoot'] = $drupal_root;
        }
        $exports = [];
        foreach (['*', '*/*', $root . 'config/*'] as $pattern) {
            foreach (Project::glob("$dir/$pattern/core.extension.yml") as $file) {
                $exports[] = \substr(\dirname($file), \strlen($dir) + 1);
            }
        }
        // With Drupal in the project directory, two of the patterns find the same file
        $exports = \array_values(\array_unique($exports));
        if (\count($exports) === 1 && !\in_array($exports[0], ['config/sync', 'config/default'], true)) {
            $options['configDirectory'] = $exports[0];
        }

        foreach ($init->xml->plugins->pluginClass ?? [] as $plugin) {
            if ((string) $plugin['class'] === Plugin::class) {
                foreach ($options as $name => $value) {
                    $plugin->addChild($name, \htmlspecialchars($value, \ENT_XML1));
                }
            }
        }
    }
}
