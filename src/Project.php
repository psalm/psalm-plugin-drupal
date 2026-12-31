<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin;

use Composer\InstalledVersions;
use FilesystemIterator;
use Psalm\DrupalPlugin\Entity\Definition;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

use function array_diff_key;
use function array_filter;
use function array_intersect;
use function array_key_exists;
use function array_keys;
use function array_map;
use function array_replace;
use function array_values;
use function basename;
use function count;
use function dirname;
use function explode;
use function file_get_contents;
use function glob;
use function in_array;
use function is_array;
use function is_dir;
use function is_file;
use function is_string;
use function ltrim;
use function preg_match_all;
use function realpath;
use function sort;
use function str_contains;
use function str_ends_with;
use function str_starts_with;
use function strtolower;
use function strtr;
use function substr;
use function trim;

/**
 * What Drupal itself reads to know its code: the extensions (modules, profiles and themes) and their YAML files.
 * It is read from the files, so no installed site and no database is needed.
 */
final class Project
{
    /** Directories that never hold another extension, or only those of tests */
    private const SKIPPED = [
        '.git', 'vendor', 'node_modules', 'src', 'tests', 'config', 'css', 'js', 'images', 'templates', 'assets',
        'translations', 'files',
    ];

    /** Below `Drupal\`: the namespaces in core/tests */
    private const TEST_NAMESPACES = [
        'BuildTests' => true,
        'FunctionalJavascriptTests' => true,
        'FunctionalTests' => true,
        'KernelTests' => true,
        'TestTools' => true,
        'Tests' => true,
    ];

    /** @var array<string, string>|null service id => class */
    private ?array $services = null;

    /** @var list<array<array-key, mixed>>|null */
    private ?array $routes = null;

    /** @var list<string>|null */
    private ?array $restricted_permissions = null;

    /**
     * @param string|null $core the directory of drupal/core
     * @param array<string, string> $extensions machine name => directory
     * @param list<string> $config_directories where the site exports its configuration
     */
    private function __construct(
        public readonly ?string $core,
        public readonly array $extensions,
        private readonly array $config_directories,
    ) {
    }

    /**
     * @param string $base_dir the directory of psalm.xml
     * @param string|null $root the directory with Drupal's index.php, if psalm.xml names it
     * @param string|null $config the directory with the exported configuration, if psalm.xml names it
     */
    public static function find(string $base_dir, ?string $root = null, ?string $config = null): self
    {
        $core = self::findCore($base_dir, $root);
        $directories = [$base_dir];
        if ($core !== null) {
            $directories = [$core . '/modules', $core . '/profiles', $core . '/themes'];
            foreach (['modules', 'profiles', 'themes', 'sites'] as $name) {
                $directories[] = dirname($core) . '/' . $name;
            }
            // The repository of a single module, which has core among its dependencies
            $directories[] = $base_dir;
        }

        $extensions = [];
        foreach ($directories as $directory) {
            foreach (self::findInfoFiles($directory) as $file) {
                $extensions[basename($file, '.info.yml')] ??= dirname($file);
            }
        }

        return new self(
            $core,
            $extensions,
            $config === null ? [$base_dir . '/config/sync', $base_dir . '/config/default'] : [$config, $base_dir . '/' . $config],
        );
    }

    /**
     * The files of the extensions and of core with functions and constants, which Drupal loads without an autoloader
     *
     * @return list<string>
     */
    public function getProceduralFiles(): array
    {
        $files = $this->core === null ? [] : self::glob($this->core . '/includes/*.inc');
        foreach ($this->extensions as $name => $directory) {
            foreach (['module', 'install', 'profile', 'theme'] as $extension) {
                if (is_file("$directory/$name.$extension")) {
                    $files[] = "$directory/$name.$extension";
                }
            }
        }

        return $files;
    }

    /**
     * The file that Drupal's autoloader loads for a class, whether or not the file exists
     */
    public function getClassFile(string $class): ?string
    {
        $parts = explode('\\', ltrim($class, '\\'), 4);
        if ($parts[0] !== 'Drupal' || !isset($parts[2])) {
            return null;
        }

        // The base classes of tests, which core only autoloads for development
        if ($this->core !== null && isset(self::TEST_NAMESPACES[$parts[1]]) && !isset($this->extensions[$parts[2]])) {
            return $this->core . '/tests/' . strtr(ltrim($class, '\\'), '\\', '/') . '.php';
        }

        if ($parts[1] === 'Tests' && isset($parts[3], $this->extensions[$parts[2]])) {
            return $this->extensions[$parts[2]] . '/tests/src/' . strtr($parts[3], '\\', '/') . '.php';
        }

        if (!isset($this->extensions[$parts[1]])) {
            return null;
        }

        $path = $parts[2] . (isset($parts[3]) ? '\\' . $parts[3] : '');

        return $this->extensions[$parts[1]] . '/src/' . strtr($path, '\\', '/') . '.php';
    }

    /**
     * The class or interface of a service, null for an unknown service and for one whose class the YAML does not tell
     */
    public function getServiceClass(string $id): ?string
    {
        return $this->getServices()[$id] ?? null;
    }

    /**
     * @return array<string, string> service id => class
     */
    public function getServices(): array
    {
        if ($this->services !== null) {
            return $this->services;
        }

        $definitions = [];
        foreach ($this->getServiceFiles() as $file) {
            $services = self::getArray(self::readYaml($file), 'services');
            if ($services !== null) {
                $definitions = array_replace($definitions, $services);
            }
        }

        $classes = [];
        foreach (array_keys($definitions) as $id) {
            $id = (string) $id;
            $class = self::resolveClass($definitions, $id);
            if ($class !== null) {
                $classes[$id] = $class;
            }
        }

        return $this->services = $classes;
    }

    /**
     * The parameters of controllers and forms that hold raw text of the URL
     *
     * @return array<string, array<string, true>> `class::method` in lower case => names of parameters
     */
    public function getRouteParameters(): array
    {
        $parameters = [];
        foreach ($this->getRoutes() as $route) {
            $path = self::getString($route, 'path');
            if ($path === null || $this->isRestricted($route)) {
                continue;
            }

            $converted = self::getArray(self::getArray($route, 'options') ?? [], 'parameters') ?? [];
            preg_match_all('/\{(\w+)\}/', $path, $matches);
            foreach ($matches[1] as $parameter) {
                // A parameter with a type is converted to an object, an entity for example
                if (isset($converted[$parameter])) {
                    continue;
                }

                foreach (self::getRouteCallbacks($route) as $callback) {
                    $parameters[$callback][$parameter] = true;
                }
            }
        }

        return $parameters;
    }

    /**
     * The forms that only administrators can open: each of their routes asks for a permission with `restrict access`
     *
     * @return array<string, true> class in lower case => true
     */
    public function getRestrictedForms(): array
    {
        $restricted = [];
        $open = [];
        foreach ($this->getRoutes() as $route) {
            $form = self::getString(self::getArray($route, 'defaults') ?? [], '_form');
            if ($form === null) {
                continue;
            }

            $class = strtolower(ltrim($form, '\\'));
            if ($this->isRestricted($route)) {
                $restricted[$class] = true;
            } else {
                $open[$class] = true;
            }
        }

        return array_diff_key($restricted, $open);
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    private function getRoutes(): array
    {
        if ($this->routes !== null) {
            return $this->routes;
        }

        $routes = [];
        foreach ($this->extensions as $name => $directory) {
            /** @var mixed $route */
            foreach (self::readYaml("$directory/$name.routing.yml") as $route) {
                if (is_array($route)) {
                    $routes[] = $route;
                }
            }
        }

        return $this->routes = $routes;
    }

    /**
     * @param array<array-key, mixed> $route
     */
    private function isRestricted(array $route): bool
    {
        $permission = self::getString(self::getArray($route, 'requirements') ?? [], '_permission');
        if ($permission === null) {
            return false;
        }

        // `a,b` asks for both permissions, `a+b` for one of them
        $all = str_contains($permission, ',');
        $names = array_map(trim(...), explode($all ? ',' : '+', $permission));
        $restricted = array_intersect($names, $this->getRestrictedPermissions());

        return $all ? $restricted !== [] : count($restricted) === count($names);
    }

    /**
     * @return list<string>
     */
    private function getRestrictedPermissions(): array
    {
        if ($this->restricted_permissions !== null) {
            return $this->restricted_permissions;
        }

        $restricted = [];
        foreach ($this->extensions as $name => $directory) {
            /** @var mixed $definition */
            foreach (self::readYaml("$directory/$name.permissions.yml") as $permission => $definition) {
                if (is_array($definition) && ($definition['restrict access'] ?? false) === true) {
                    $restricted[] = (string) $permission;
                }
            }
        }

        return $this->restricted_permissions = $restricted;
    }

    /**
     * The PHP files in a directory below the namespace of core and of each extension, such as `Entity`
     *
     * @return list<string>
     */
    public function getClassFiles(string $directory): array
    {
        $files = [];
        if ($this->core !== null) {
            $files = [
                // Core has them below its components: Drupal\Core\Field\Entity
                ...self::glob($this->core . '/lib/Drupal/Core/*/' . $directory . '/*.php'),
                ...self::glob($this->core . '/lib/Drupal/Core/' . $directory . '/*.php'),
            ];
        }

        foreach ($this->extensions as $extension) {
            $files = [...$files, ...self::glob($extension . '/src/' . $directory . '/*.php')];
        }

        return $files;
    }

    /**
     * The fields in configuration files, which site builders and modules add to entity types
     *
     * @return array<string, array<string, Definition>> entity type => field => definition
     */
    public function getConfiguredFields(): array
    {
        $directories = $this->config_directories;
        foreach ($this->extensions as $extension) {
            $directories[] = $extension . '/config/install';
            $directories[] = $extension . '/config/optional';
        }

        $fields = [];
        $conflicts = [];
        foreach ($directories as $directory) {
            foreach (self::glob($directory . '/field.storage.*.yml') as $file) {
                $data = self::readYaml($file);
                $entity_type = self::getString($data, 'entity_type');
                $name = self::getString($data, 'field_name');
                $type = self::getString($data, 'type');
                if ($entity_type === null || $name === null || $type === null) {
                    continue;
                }

                $target = self::getString(self::getArray($data, 'settings') ?? [], 'target_type');
                $known = $fields[$entity_type][$name] ?? null;
                if ($known !== null && ($known->type !== $type || $known->target !== $target)) {
                    $conflicts[] = [$entity_type, $name];
                }

                $fields[$entity_type][$name] = new Definition($type, $target);
            }
        }

        // Two modules can define a field differently, and a site only has one of them
        foreach ($conflicts as [$entity_type, $name]) {
            unset($fields[$entity_type][$name]);
        }

        return $fields;
    }

    /**
     * @return list<string>
     */
    public function getServiceFiles(): array
    {
        $files = $this->core === null ? [] : [$this->core . '/core.services.yml'];
        foreach ($this->extensions as $name => $directory) {
            $files[] = "$directory/$name.services.yml";
        }

        return array_values(array_filter($files, is_file(...)));
    }

    /**
     * @return list<string>
     */
    public static function glob(string $pattern): array
    {
        $files = glob($pattern);

        return $files === false ? [] : $files;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function getString(array $data, string $key): ?string
    {
        return is_string($data[$key] ?? null) ? $data[$key] : null;
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>|null
     */
    private static function getArray(array $data, string $key): ?array
    {
        return is_array($data[$key] ?? null) ? $data[$key] : null;
    }

    /**
     * @param array<array-key, mixed> $route
     * @return list<string>
     */
    private static function getRouteCallbacks(array $route): array
    {
        $defaults = self::getArray($route, 'defaults') ?? [];
        $callbacks = [];
        foreach (['_controller', '_title_callback'] as $key) {
            $callback = self::getString($defaults, $key);
            if ($callback !== null && str_contains($callback, '::')) {
                $callbacks[] = strtolower(ltrim($callback, '\\'));
            }
        }

        // FormBuilder passes them to the form after $form and $form_state
        $form = self::getString($defaults, '_form');
        if ($form !== null) {
            $callbacks[] = strtolower(ltrim($form, '\\')) . '::buildform';
        }

        return $callbacks;
    }

    /**
     * @param array<array-key, mixed> $definitions
     */
    private static function resolveClass(array $definitions, string $id, int $depth = 0): ?string
    {
        if ($depth > 10 || !array_key_exists($id, $definitions)) {
            return null;
        }

        /** @var mixed $definition */
        $definition = $definitions[$id];
        if (is_string($definition)) {
            return str_starts_with($definition, '@')
                ? self::resolveClass($definitions, substr($definition, 1), $depth + 1)
                : null;
        }

        if (is_array($definition)) {
            $alias = self::getString($definition, 'alias');
            if ($alias !== null) {
                return self::resolveClass($definitions, ltrim($alias, '@'), $depth + 1);
            }

            $class = self::getString($definition, 'class');
            if ($class !== null) {
                return str_contains($class, '%') ? null : ltrim($class, '\\');
            }

            $parent = self::getString($definition, 'parent');
            if ($parent !== null) {
                return self::resolveClass($definitions, $parent, $depth + 1);
            }
        }

        // `Drupal\foo\Bar: ~` and `Drupal\foo\Bar: { autowire: true }`
        return str_contains($id, '\\') ? ltrim($id, '\\') : null;
    }

    /**
     * @return array<array-key, mixed> empty for a file that is missing or that Drupal could not read either
     */
    private static function readYaml(string $file): array
    {
        if (!is_file($file)) {
            return [];
        }

        try {
            /** @var mixed $data */
            $data = Yaml::parse((string) file_get_contents($file), Yaml::PARSE_CUSTOM_TAGS);
        } catch (ParseException) {
            return [];
        }

        return is_array($data) ? $data : [];
    }

    private static function findCore(string $base_dir, ?string $root): ?string
    {
        $candidates = $root === null ? [] : [$root, $base_dir . '/' . $root];
        foreach (['', '/web', '/docroot', '/html'] as $directory) {
            $candidates[] = $base_dir . $directory;
        }

        foreach ($candidates as $candidate) {
            if (is_file($candidate . '/core/lib/Drupal.php')) {
                return self::normalize($candidate . '/core');
            }
        }

        $installed = InstalledVersions::isInstalled('drupal/core')
            ? InstalledVersions::getInstallPath('drupal/core')
            : null;

        return $installed !== null && is_file($installed . '/lib/Drupal.php') ? self::normalize($installed) : null;
    }

    private static function normalize(string $path): string
    {
        $real = realpath($path);

        return $real === false ? $path : $real;
    }

    /**
     * @return list<string>
     */
    private static function findInfoFiles(string $directory): array
    {
        if (!is_dir($directory)) {
            return [];
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator(self::normalize($directory), FilesystemIterator::SKIP_DOTS),
            static fn(mixed $file): bool => $file instanceof SplFileInfo && ($file->isDir()
                ? !in_array($file->getFilename(), self::SKIPPED, true)
                : str_ends_with($file->getFilename(), '.info.yml')),
        ));

        $files = [];
        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            $files[] = $file->getPathname();
        }

        sort($files);

        return $files;
    }
}
