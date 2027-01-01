<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin;

use Psalm\Plugin\InitConfig;

/**
 * What a Drupal project needs in the psalm.xml that `psalm --init` creates
 */
final class InitialConfig
{
    /**
     * What Psalm lists for Drupal in the project directory itself, when composer.json has no `autoload`
     *
     * @todo-by https://github.com/vimeo/psalm/issues/19055 replace only the guess about what the user gave to --init, once a Psalm release tells it
     * The paths of composer.json and the guesses of Psalm must still be told apart in configure().
     */
    private const GUESSED = [
        'core', 'modules', 'profiles', 'sites', 'themes', 'autoload.php', 'autoload_runtime.php', 'index.php', 'update.php',
    ];

    public static function configure(InitConfig $init): void
    {
        $dir = \strtr((string) \realpath($init->projectDir), '\\', '/');
        if (Project::glob("$dir/*.info.yml") !== []) {
            self::makeUnusedCodeOptIn($init);
            self::configureExtension($init, $dir);

            return;
        }

        $core = \strtr((string) Project::findCore($dir), '\\', '/');
        if (!\str_starts_with($core, "$dir/")) {
            return;
        }

        $root = \substr(\dirname($core) . '/', \strlen($dir) + 1); // `web/`, or empty
        if (!\is_file("$dir/{$root}index.php")) {
            return; // no scaffolded site: core is only a dependency in vendor/
        }
        self::makeUnusedCodeOptIn($init);

        $guessed = [];
        $named = [];
        foreach ($init->xml->projectFiles?->children() ?? [] as $path) {
            if ($path->getName() === 'ignoreFiles') {
                continue;
            }
            $name = self::getName($path);
            if ($name === '.') {
                return;
            }
            if ($root === '' ? \in_array($name, self::GUESSED, true) : "$name/" === $root) {
                $guessed[$name] = $path;
            } else {
                $named[] = "$name/";
            }
        }
        // Only a guess of Psalm lists index.php, as `--init` and composer.json name directories
        if ($root === '' && !isset($guessed['index.php'])) {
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

    /**
     * On an existing project, unused code would hide the type errors and security issues in the first report
     */
    private static function makeUnusedCodeOptIn(InitConfig $init): void
    {
        $init->set('findUnusedCode', false);
    }

    /**
     * The repository of one module, theme or profile, where Psalm lists `src` alone
     */
    private static function configureExtension(InitConfig $init, string $dir): void
    {
        $named = [];
        foreach ($init->xml->projectFiles->directory ?? [] as $path) {
            $named[] = self::getName($path) . '/';
        }
        if (\in_array('./', $named, true)) {
            return;
        }

        // Submodules are in modules/, or directly in the repository as in Metatag and Devel
        $submodules = [...Project::glob("$dir/modules"), ...\array_map(\dirname(...), Project::glob("$dir/*/*.info.yml"))];
        $submodules = \array_diff(\array_unique(\array_map(\basename(...), $submodules)), ['src', 'tests']);
        $files = [];
        foreach (Plugin::FILE_EXTENSIONS as $extension) {
            $files = [...$files, ...\array_map(\basename(...), Project::glob("$dir/*.$extension"))];
        }
        $init->addProjectFiles(['src', 'includes', ...\array_values($submodules), ...$files]);

        foreach ($submodules as $directory) {
            // A guess of Psalm is one segment, so a deeper path was named, and Psalm refuses to ignore a part of it
            // @todo-by https://github.com/vimeo/psalm/issues/19055 replace this guess only for the directory given to --init, once a Psalm release tells it
            // A deeper path of composer.json must still be found, as Psalm refuses to ignore a part of it too.
            $deeper = \array_filter($named, static fn(string $name): bool => $name !== "$directory/"
                && \str_starts_with($name, "$directory/"));
            if ($deeper === []) {
                $init->addIgnoreFiles(["$directory/**/tests"]);
                continue;
            }
            $literal = [...Project::glob("$dir/$directory/tests"), ...Project::glob("$dir/$directory/*/tests")];
            foreach (\str_replace("$dir/", '', $literal) as $tests) {
                if (\array_filter($deeper, static fn(string $name): bool => \str_starts_with($name, "$tests/")
                    || \str_starts_with("$tests/", $name)) === []) {
                    $init->addIgnoreFiles([$tests]);
                }
            }
        }
    }

    /**
     * A path of `<projectFiles>` relative to the project, however composer.json or the user wrote it
     */
    private static function getName(\SimpleXMLElement $path): string
    {
        $name = \rtrim(\strtr((string) $path['name'], '\\', '/'), '/');

        return \str_starts_with($name, './') ? \substr($name, 2) : $name;
    }
}
