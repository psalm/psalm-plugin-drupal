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
            self::setDefaults($init);
            self::configureExtension($init, $dir);

            return;
        }

        $core = \strtr((string) Project::findCore($dir), '\\', '/');
        if (!\str_starts_with($core, "$dir/")) {
            return;
        }

        $root = \substr(\dirname($core) . '/', \strlen($dir) + 1); // `web/`, or empty
        // Composer's scaffold writes index.php, which a site may not have run yet
        if (!\is_dir("$dir/{$root}modules") && !\is_file("$dir/{$root}index.php")) {
            return; // no site: core is only a dependency in vendor/
        }
        self::setDefaults($init);

        $guessed = [];
        $named = [];
        foreach ($init->xml->projectFiles?->children() ?? [] as $path) {
            if ($path->getName() === 'ignoreFiles') {
                continue;
            }
            $name = self::getName((string) $path['name']);
            // Leave the list if it names all code: the project, or a web/ that composer.json names, which a guess repeats
            if ($name === '.' || ("$name/" === $root && \in_array($name, self::getAutoloaded($dir), true))) {
                return;
            }
            if ($root === '' ? \in_array($name, self::GUESSED, true) : "$name/" === $root) {
                $guessed[$name] = $path;
            } else {
                $named[] = "$name/";
            }
        }
        if ($root === '') {
            // Only a guess of Psalm lists index.php, as `--init` and composer.json name directories. Without an
            // index.php, a list with core is a guess too. The "" path of composer.json adds a guess to its other paths.
            $is_guess = isset($guessed['index.php']) || (isset($guessed['core']) && !\is_file("$dir/index.php"));
            $kept = $is_guess ? \array_intersect_key($guessed, \array_flip(self::getAutoloaded($dir))) : $guessed;
            $guessed = \array_diff_key($guessed, $kept);
            foreach (\array_keys($kept) as $name) {
                $named[] = "$name/";
            }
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
     * Unused code and the missing #[\Override], which Drupal does not use, would hide type errors and security issues in
     * the first report
     */
    private static function setDefaults(InitConfig $init): void
    {
        $init->set('findUnusedCode', false);
        $init->set('ensureOverrideAttribute', false);
    }

    /**
     * The repository of one module, theme or profile, where Psalm lists `src` alone
     */
    private static function configureExtension(InitConfig $init, string $dir): void
    {
        $named = [];
        foreach ($init->xml->projectFiles->directory ?? [] as $path) {
            $named[] = self::getName((string) $path['name']) . '/';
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
     * The psr-4 and psr-0 paths in the composer.json that Psalm reads
     *
     * @return list<string>
     */
    private static function getAutoloaded(string $dir): array
    {
        // The name as Composer and Psalm take it, whose method for this is internal. It only picks one of the files of
        // the project, as a path built from the environment is tainted.
        $manifest = \basename(\trim((string) \getenv('COMPOSER')));
        $manifest = $manifest === '' ? 'composer.json' : $manifest;
        $composer = [];
        foreach (\array_intersect((array) \scandir($dir), [$manifest]) as $file) {
            $composer = (array) \json_decode((string) \file_get_contents("$dir/$file"), true);
        }
        $autoload = (array) ($composer['autoload'] ?? []);
        $paths = [$autoload['psr-4'] ?? [], $autoload['psr-0'] ?? []];
        $names = [];
        \array_walk_recursive($paths, static function (mixed $path) use (&$names): void {
            if (\is_string($path)) {
                $names[] = self::getName($path);
            }
        });

        return $names;
    }

    /**
     * A path relative to the project, however composer.json or the user wrote it
     */
    private static function getName(string $path): string
    {
        $name = \rtrim(\strtr($path, '\\', '/'), '/');

        return \str_starts_with($name, './') ? \substr($name, 2) : $name;
    }
}
