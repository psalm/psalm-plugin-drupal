<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin;

use Composer\InstalledVersions;
use Psalm\DrupalPlugin\Entity\Definition;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Tag\TaggedValue;
use Symfony\Component\Yaml\Yaml;

/**
 * What Drupal itself reads to know its code: the extensions (modules, profiles and themes) and their YAML files.
 * It is read from the files, so no installed site and no database is needed.
 */
final class Project
{
    /** Directories that never hold another extension, or only those of tests. Except `modules/config`, see below */
    private const SKIPPED = [
        '.', '..', '.git', 'vendor', 'node_modules', 'src', 'tests', 'config', 'css', 'js', 'images', 'templates',
        'assets', 'translations', 'files',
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

    /** @var array<string, string> service id or alias => why it is deprecated */
    private array $deprecations = [];

    /** @var array<string, list<string>> services file => `service:method` or `Class::method` */
    private array $service_methods = [];

    /** @var array<string, array<array-key, mixed>>|null routing file => its content */
    private ?array $routing = null;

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
    ) {}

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
                $directories[] = \dirname($core) . '/' . $name;
            }
            // The repository of a single module, which has core among its dependencies
            $directories[] = $base_dir;
        }

        $project = \rtrim(self::normalize($base_dir), \DIRECTORY_SEPARATOR) . \DIRECTORY_SEPARATOR;
        $visited = [];
        $extensions = [];
        $weights = [];
        foreach ($directories as $directory) {
            foreach (self::findInfoFiles($directory, $project, $visited) as $installed => $file) {
                $name = \basename($file, '.info.yml');
                $weight = self::getWeight($core, $installed);
                // As in Drupal's ExtensionDiscovery, a later copy replaces one that does not weigh more. It takes the
                // place of the first one in the array, as the order decides which definition of a service wins.
                if (!isset($extensions[$name]) || ($weight > 0 && $weight >= $weights[$name])) {
                    $extensions[$name] = \dirname($file);
                    $weights[$name] = $weight;
                }
            }
        }

        return new self(
            $core,
            $extensions,
            $config === null ? [$base_dir . '/config/sync', $base_dir . '/config/default'] : [$config, $base_dir . '/' . $config],
        );
    }

    /**
     * The files of the extensions, of core and of Drush with functions and constants, which Drupal and Drush load
     * without an autoloader
     *
     * @return list<string>
     */
    public function getProceduralFiles(): array
    {
        $files = $this->core === null ? [] : self::glob($this->core . '/includes/*.inc');
        // Drush 15 has no such files
        $drush = InstalledVersions::isInstalled('drush/drush')
            ? InstalledVersions::getInstallPath('drush/drush')
            : null;
        if ($drush !== null) {
            $files = [...$files, ...self::glob(self::normalize($drush) . '/includes/*.inc')];
        }

        foreach ($this->extensions as $name => $directory) {
            foreach (['module', 'install', 'profile', 'theme'] as $extension) {
                if (\is_file("$directory/$name.$extension")) {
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
        $parts = \explode('\\', \ltrim($class, '\\'), 4);
        if ($parts[0] !== 'Drupal' || !isset($parts[2])) {
            return null;
        }

        // The base classes of tests, which core only autoloads for development
        if ($this->core !== null && isset(self::TEST_NAMESPACES[$parts[1]]) && !isset($this->extensions[$parts[2]])) {
            return $this->core . '/tests/' . \strtr(\ltrim($class, '\\'), '\\', '/') . '.php';
        }

        if ($parts[1] === 'Tests' && isset($parts[3], $this->extensions[$parts[2]])) {
            return $this->extensions[$parts[2]] . '/tests/src/' . \strtr($parts[3], '\\', '/') . '.php';
        }

        if (!isset($this->extensions[$parts[1]])) {
            return null;
        }

        $path = $parts[2] . (isset($parts[3]) ? '\\' . $parts[3] : '');

        return $this->extensions[$parts[1]] . '/src/' . \strtr($path, '\\', '/') . '.php';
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

        $files = [];
        foreach ($this->getServiceFiles() as $file) {
            $files[$file] = self::getArray(self::readYaml($file), 'services') ?? [];
        }

        $definitions = \array_replace([], ...\array_values($files));
        $replaced = [];
        foreach (\array_reverse($files) as $file => $services) {
            // The definition of a later file replaces the whole one of this file
            $this->service_methods[$file] = self::findServiceMethods(\array_diff_key($services, $replaced), $definitions);
            unset($services['_defaults']);
            $replaced += $services;
        }

        $classes = [];
        foreach (\array_keys($definitions) as $id) {
            $id = (string) $id;
            $class = self::resolveClass($definitions, $id);
            if ($class !== null) {
                $classes[$id] = $class;
            }

            // The container knows an alias and the service at the end of its chain, not the aliases in between
            $target = self::resolveAlias($definitions, $id);
            $deprecation = $target === null
                ? null
                : self::getDeprecation($definitions, $id) ?? self::getDeprecation($definitions, $target);
            if ($deprecation !== null) {
                $this->deprecations[$id] = $deprecation;
            }
        }

        return $this->services = $classes;
    }

    /**
     * The methods that create or configure services, and those that the container or core calls on them
     *
     * @return array<string, list<string>> services file => `class::method` in lower case
     */
    public function getServiceMethods(): array
    {
        $this->getServices();

        return \array_map($this->resolveCallbacks(...), $this->service_methods);
    }

    /**
     * @param array<array-key, mixed> $services the definitions of one file
     * @param array<array-key, mixed> $definitions those of all files
     * @return list<string> `service:method` or `Class::method`
     */
    private static function findServiceMethods(array $services, array $definitions): array
    {
        $default_tags = self::getArray(self::getArray($services, '_defaults') ?? [], 'tags') ?? [];
        // A string is an alias, and null a definition without keys
        unset($services['_defaults']);
        $services = \array_map(self::arrayOrEmpty(...), \array_filter($services, static fn(mixed $item): bool => !\is_string($item)));
        $methods = [];
        foreach ($services as $id => $definition) {
            if (isset($definition['alias'])) {
                continue;
            }

            $methods[] = self::getCallback($definition, 'factory');
            $methods[] = self::getCallback($definition, 'configurator');
            foreach (self::getCalls($definitions, $definition) as $method) {
                $methods[] = $id . ':' . $method;
            }

            // Unlike the calls, the tags of a parent do not count. One tag can also be a plain string.
            $access = null;
            $tags = [...\array_values(self::getArray($definition, 'tags') ?? []), ...\array_values($default_tags)];
            foreach (\array_map(static fn(mixed $tag): array => \is_array($tag) ? $tag : ['name' => $tag], $tags) as $tag) {
                $name = self::getString($tag, 'name');
                if ($name === 'service_collector') {
                    $methods[] = $id . ':' . (self::getString($tag, 'call') ?? 'addHandler');
                } elseif ($name === 'access_check') {
                    $access = self::getString($tag, 'method') ?? $access ?? 'access';
                }
            }

            $methods[] = $access === null ? null : $id . ':' . $access;
        }

        return \array_values(\array_filter($methods, \is_string(...)));
    }

    /**
     * The method that `factory` or `configurator` names
     *
     * @param array<array-key, mixed> $definition
     */
    private static function getCallback(array $definition, string $key): ?string
    {
        $pair = self::getArray($definition, $key) ?? [];
        $name = self::getString($pair, '0');
        $method = self::getString($pair, '1');

        return match (true) {
            $name === null || $method === null => self::getString($definition, $key),
            // `@?` is an optional reference. Drupal drops a `=` at the end.
            \str_starts_with($name, '@') => \rtrim(\ltrim($name, '@?'), '=') . ':' . $method,
            // Without an `@` it is a class, also if a service has its name
            default => $name . '::' . $method,
        };
    }

    /**
     * The methods in `calls` of a definition and of its parents
     *
     * @param array<array-key, mixed> $definitions
     * @param array<array-key, mixed>|null $definition
     * @return list<string>
     */
    private static function getCalls(array $definitions, ?array $definition): array
    {
        $methods = [];
        $seen = [];
        while ($definition !== null) {
            foreach (\array_filter(self::getArray($definition, 'calls') ?? [], \is_array(...)) as $call) {
                $methods[] = self::getString($call, 'method') ?? self::getString($call, '0');
            }

            $parent = self::resolveAlias($definitions, self::getString($definition, 'parent') ?? '');
            $definition = $parent === null || isset($seen[$parent]) ? null : self::getArray($definitions, $parent);
            $seen[$parent ?? ''] = true;
        }

        return \array_values(\array_filter($methods, \is_string(...)));
    }

    /**
     * The message of the deprecation of a service or an alias, null if it is not deprecated
     */
    public function getServiceDeprecation(string $id): ?string
    {
        $this->getServices();

        return $this->deprecations[$id] ?? null;
    }

    /**
     * The services that a *.services.yml file passes to its own services, except optional references and those of a
     * deprecated service
     *
     * @return array<int, string> offset of the `@` in the text => service id
     */
    public static function getServiceReferences(string $text): array
    {
        // The parser gives no positions, so each reference carries its offset: `@foo` at offset 12 is parsed as
        // `@12~hash~foo`. `factory: foo:create` has no `@`. No string of the text can look marked, as it cannot hold
        // the hash of the text, not even with escapes.
        $mark = '~' . \hash('sha256', $text) . '~';

        // A value in double quotes with a `\` is not marked, also if the `\` ends the line before the `@`
        $marked = \preg_replace_callback(
            '/"(?:\\\\\R\s*+)++@(*SKIP)(*FAIL)|@(?!(?<="@)[^"\\\\]*+\\\\)|\bfactory[\'"]?\s*:\s*[\'"]?\K(?!(?<=")[^"\\\\]*+\\\\)(?=[\w.\\\\-]+:\w)/',
            static fn(array $match): string => $match[0][0] . $match[0][1] . $mark,
            $text,
            flags: \PREG_OFFSET_CAPTURE,
        );

        $references = [];
        $services = self::getArray(self::parseYaml((string) $marked), 'services') ?? [];
        foreach (\array_filter($services, \is_array(...)) as $definition) {
            // Drupal reads nothing else of an alias
            if (isset($definition['alias']) || isset($definition['deprecated'])) {
                continue;
            }

            // As YamlFileLoader of Drupal resolves them: not the names of methods
            $references += self::findReferences([
                $definition['arguments'] ?? null,
                $definition['properties'] ?? null,
                self::getArray($definition, 'factory')[0] ?? null,
                self::getArray($definition, 'configurator')[0] ?? null,
            ], $mark);
            foreach (\array_filter(self::getArray($definition, 'calls') ?? [], \is_array(...)) as $call) {
                $references += self::findReferences(
                    isset($call['method']) ? $call['arguments'] ?? null : $call[1] ?? null,
                    $mark,
                );
            }

            $factory = self::getString($definition, 'factory') ?? '';
            if (\preg_match('/^(\d+)' . $mark . '([^:]+):[^:]+$/D', $factory, $match) === 1) {
                $references[(int) $match[1]] = $match[2];
            }
        }

        return $references;
    }

    /**
     * @return array<int, string>
     */
    private static function findReferences(mixed $value, string $mark): array
    {
        if ($value instanceof TaggedValue) {
            return $value->getTag() === 'service_closure' ? self::findReferences($value->getValue(), $mark) : [];
        }

        if (\is_array($value)) {
            return \array_replace([], ...\array_map(
                static fn(mixed $item): array => self::findReferences($item, $mark),
                \array_values($value),
            ));
        }

        // `@@` starts a plain string, `@?` an optional reference and `@>` a closure. Drupal drops a `=` at the end.
        return \is_string($value) && \preg_match('/^@(\d+)' . $mark . '>?([^@?=>].*?)=?$/D', $value, $match) === 1
            ? [(int) $match[1] => $match[2]]
            : [];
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
            \preg_match_all('/\{(\w+)\}/', $path, $matches);
            foreach ($matches[1] as $parameter) {
                // A parameter with a type is converted to an object, an entity for example
                if (isset($converted[$parameter])) {
                    continue;
                }

                foreach ($this->getRouteCallbacks($route) as $callback) {
                    $parameters[$callback][$parameter] = true;
                }
            }
        }

        return $parameters;
    }

    /**
     * The methods that routes name, also those that get no parameter of the path
     *
     * @return array<string, list<string>> routing file => `class::method` in lower case
     */
    public function getRouteMethods(): array
    {
        $methods = [];
        foreach ($this->getRouting() as $file => $content) {
            // Core calls each of them, whatever its key, to get more routes
            $methods[$file] = $this->resolveCallbacks(self::getArray($content, 'route_callbacks') ?? []);
        }

        foreach ($this->getRoutes() as $file => $route) {
            $access = self::getString(self::getArray($route, 'requirements') ?? [], '_custom_access');
            \array_push($methods[$file], ...$this->getRouteCallbacks($route), ...$this->resolveCallbacks([$access]));
        }

        return $methods;
    }

    /**
     * The forms that routes name, by their class or as a service
     *
     * @return array<string, bool> class => whether only administrators can open it: each of its routes asks for a
     *     permission with `restrict access`
     */
    public function getForms(): array
    {
        $forms = [];
        foreach ($this->getRoutes() as $route) {
            $form = self::getString(self::getArray($route, 'defaults') ?? [], '_form');
            if ($form !== null) {
                $class = $this->getServiceClass($form) ?? \ltrim($form, '\\');
                $forms[$class] = ($forms[$class] ?? true) && $this->isRestricted($route);
            }
        }

        return $forms;
    }

    /**
     * @return iterable<string, array<array-key, mixed>> routing file => each of its routes
     */
    private function getRoutes(): iterable
    {
        foreach ($this->getRouting() as $file => $content) {
            unset($content['route_callbacks']);
            foreach (\array_filter($content, \is_array(...)) as $route) {
                yield $file => $route;
            }
        }
    }

    /**
     * @return array<string, array<array-key, mixed>> routing file => its content
     */
    private function getRouting(): array
    {
        if ($this->routing !== null) {
            return $this->routing;
        }

        $routing = [];
        foreach ($this->extensions as $name => $directory) {
            $file = "$directory/$name.routing.yml";
            $routing[$file] = self::readYaml($file);
        }

        return $this->routing = $routing;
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
        $all = \str_contains($permission, ',');
        $names = \array_map(\trim(...), \explode($all ? ',' : '+', $permission));
        $restricted = \array_intersect($names, $this->getRestrictedPermissions());

        return $all ? $restricted !== [] : \count($restricted) === \count($names);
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
            $definitions = \array_filter(self::readYaml("$directory/$name.permissions.yml"), \is_array(...));
            foreach ($definitions as $permission => $definition) {
                if (($definition['restrict access'] ?? false) === true) {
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
     * The types of configuration that core and the extensions define, as their files have them
     *
     * @return array<array-key, array<array-key, mixed>> type => definition
     */
    public function getConfigTypes(): array
    {
        $types = [];
        $conflicts = [];
        foreach ([...($this->core === null ? [] : [$this->core]), ...\array_values($this->extensions)] as $directory) {
            foreach (self::glob($directory . '/config/schema/*.yml') as $file) {
                foreach (\array_filter(self::readYaml($file), \is_array(...)) as $type => $definition) {
                    if (($types[$type] ?? $definition) !== $definition) {
                        $conflicts[$type] = [];
                    }

                    $types[$type] = $definition;
                }
            }
        }

        // In Drupal the last module wins, and which one is the last depends on the site
        return \array_replace($types, $conflicts);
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

        return \array_values(\array_filter($files, \is_file(...)));
    }

    /**
     * @return list<string>
     */
    public static function glob(string $pattern): array
    {
        $files = \glob($pattern);

        return $files === false ? [] : $files;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function getString(array $data, string $key): ?string
    {
        return \is_string($data[$key] ?? null) ? $data[$key] : null;
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>|null
     */
    public static function getArray(array $data, string $key): ?array
    {
        return \is_array($data[$key] ?? null) ? $data[$key] : null;
    }

    /**
     * @param array<array-key, mixed> $route
     * @return list<string>
     */
    private function getRouteCallbacks(array $route): array
    {
        $defaults = self::getArray($route, 'defaults') ?? [];
        $callbacks = $this->resolveCallbacks([$defaults['_controller'] ?? null, $defaults['_title_callback'] ?? null]);

        // FormBuilder passes them to the form after $form and $form_state
        $form = self::getString($defaults, '_form');
        if ($form !== null) {
            $callbacks[] = \strtolower(\ltrim($form, '\\')) . '::buildform';
        }

        return $callbacks;
    }

    /**
     * `Class::method` and `service:method` as `class::method` in lower case. Before `::` the name is taken for a class,
     * as core calls a static method without the container. Before one colon it is a service, or a class if there is no
     * such service.
     *
     * @param array<array-key, mixed> $callbacks
     * @return list<string>
     */
    private function resolveCallbacks(array $callbacks): array
    {
        $methods = [];
        foreach (\array_filter($callbacks, \is_string(...)) as $callback) {
            $parts = \explode(':', $callback);
            if (\str_contains($callback, '::')) {
                $methods[] = \strtolower(\ltrim($callback, '\\'));
            } elseif (\count($parts) === 2) {
                $methods[] = \strtolower(($this->getServiceClass($parts[0]) ?? \ltrim($parts[0], '\\')) . '::' . $parts[1]);
            }
        }

        return $methods;
    }

    /**
     * @param array<array-key, mixed> $definitions
     * @return string|null the service at the end of the chain of aliases, the id itself if it is no alias, null for a
     *     cycle, which the container does not build
     */
    private static function resolveAlias(array $definitions, string $id): ?string
    {
        $seen = [];
        while (!isset($seen[$id])) {
            $seen[$id] = true;
            $short = self::getString($definitions, $id) ?? '';
            $alias = \str_starts_with($short, '@')
                ? \substr($short, 1)
                : self::getString(self::getArray($definitions, $id) ?? [], 'alias');
            if ($alias === null) {
                return $id;
            }

            $id = $alias;
        }

        return null;
    }

    /**
     * Not inherited from `parent`: the container of Drupal reads the deprecations before it copies them to a child.
     *
     * @param array<array-key, mixed> $definitions
     */
    private static function getDeprecation(array $definitions, string $id): ?string
    {
        $definition = self::getArray($definitions, $id) ?? [];
        $message = self::getString($definition, 'deprecated')
            ?? self::getString(self::getArray($definition, 'deprecated') ?? [], 'message');

        return $message === null || $message === '' ? null : \str_replace(['%service_id%', '%alias_id%'], $id, $message);
    }

    /**
     * @param array<array-key, mixed> $definitions
     */
    private static function resolveClass(array $definitions, string $id): ?string
    {
        $seen = [];
        while (true) {
            $id = self::resolveAlias($definitions, $id);
            // An id seen before is a cycle of `parent`; a string left after the aliases is no definition
            if ($id === null || isset($seen[$id]) || !\array_key_exists($id, $definitions)
                || \is_string($definitions[$id])
            ) {
                return null;
            }

            $seen[$id] = true;
            $definition = self::getArray($definitions, $id) ?? [];
            $class = self::getString($definition, 'class');
            if ($class !== null) {
                return \str_contains($class, '%') ? null : \ltrim($class, '\\');
            }

            $parent = self::getString($definition, 'parent');
            if ($parent === null) {
                // `Drupal\foo\Bar: ~` and `Drupal\foo\Bar: { autowire: true }`
                return \str_contains($id, '\\') ? \ltrim($id, '\\') : null;
            }

            $id = $parent;
        }
    }

    /**
     * @return array<array-key, mixed> empty for a file that is missing or that Drupal could not read either
     */
    private static function readYaml(string $file): array
    {
        return \is_file($file) ? self::parseYaml((string) \file_get_contents($file)) : [];
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function parseYaml(string $text): array
    {
        try {
            return self::arrayOrEmpty(Yaml::parse($text, Yaml::PARSE_CUSTOM_TAGS));
        } catch (ParseException) {
            return [];
        }
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function arrayOrEmpty(mixed $value): array
    {
        return \is_array($value) ? $value : [];
    }

    public static function findCore(string $base_dir, ?string $root = null): ?string
    {
        $candidates = $root === null ? [] : [$root, $base_dir . '/' . $root];
        foreach (['', '/web', '/docroot', '/html'] as $directory) {
            $candidates[] = $base_dir . $directory;
        }

        foreach ($candidates as $candidate) {
            if (\is_file($candidate . '/core/lib/Drupal.php')) {
                return self::normalize($candidate . '/core');
            }
        }

        $installed = InstalledVersions::isInstalled('drupal/core')
            ? InstalledVersions::getInstallPath('drupal/core')
            : null;

        return $installed !== null && \is_file($installed . '/lib/Drupal.php') ? self::normalize($installed) : null;
    }

    private static function normalize(string $path): string
    {
        $real = \realpath($path);

        return $real === false ? $path : $real;
    }

    /**
     * The rule of Drupal's ExtensionDiscovery: core, then profiles, sites/all, the root and the directory of the site.
     *
     * @return int 0 for an info file that Drupal does not find, or only for one of several sites
     */
    private static function getWeight(?string $core, string $installed): int
    {
        $path = \strtr($installed, '\\', '/');
        $web = $core === null ? null : \strtr(\dirname($core), '\\', '/') . '/';
        if ($web === null || !\str_starts_with($path, $web)) {
            return 0;
        }

        $path = \substr($path, \strlen($web));
        // Drupal never enters these directories, which the walk does not skip
        if (\preg_match('#(^|/)(\.|(Drupal|fixtures|includes|lib|misc)/)#', $path) === 1
            || \preg_match('#^(core/|sites/all/|sites/default/|)(modules|themes|profiles)/#', $path, $matches) !== 1
        ) {
            return 0;
        }

        if ($matches[2] === 'profiles') {
            return 3;
        }

        // A theme weighs less than a module of the same origin, so that it does not replace it
        $themes = ['core/' => 1, 'sites/all/' => 4, '' => 6, 'sites/default/' => 8][$matches[1]];

        return $matches[2] === 'themes' ? $themes : $themes + 1;
    }

    /**
     * Follows links, as Composer links the packages of path repositories. An extension has its real directory, that
     * of the files that Psalm analyzes. The order is that of the installed paths, as it decides which of two
     * extensions of a name, or of two definitions of a service, wins.
     *
     * @param string $project the real directory of psalm.xml, with a trailing separator
     * @param array<string, true> $visited the directories walked by any call, so that a circle of links ends
     * @return array<string, string> installed path of an info file => its real path
     */
    private static function findInfoFiles(string $directory, string $project, array &$visited): array
    {
        $files = [];
        $packages = [];
        // Pairs of an installed path, with a trailing separator, and a real directory
        $stack = \is_dir($directory) ? [[$directory . \DIRECTORY_SEPARATOR, self::normalize($directory)]] : [];
        while ($stack !== []) {
            [$installed, $current] = \array_pop($stack);
            // A file system root is its own parent. Walking it would walk the whole disk.
            if (isset($visited[$current]) || \dirname($current) === $current) {
                continue;
            }

            $visited[$current] = true;
            $directories = [];
            foreach (self::readDirectory($current) as $name) {
                // As Drupal does: a `config` directly in `modules` is not one of configuration, but core's config module.
                // Behind a link, only one of the two paths may have the name `modules`.
                if (\in_array($name, self::SKIPPED, true)
                    && !($name === 'config' && (\basename($installed) === 'modules' || \basename($current) === 'modules'))
                ) {
                    continue;
                }

                $path = $current . \DIRECTORY_SEPARATOR . $name;
                if (!\is_dir($path)) {
                    // is_file() is false for a dead link
                    if (\str_ends_with($name, '.info.yml') && \is_file($path)) {
                        $files[$installed . $name] = $path;
                    }
                } elseif (!\is_link($path)) {
                    $directories[$installed . $name . \DIRECTORY_SEPARATOR] = $path;
                } else {
                    // Outside the project only a package is followed
                    $target = \realpath($path);
                    if ($target !== false && !isset($visited[$target])
                        && (\str_starts_with($target . \DIRECTORY_SEPARATOR, $project)
                            || ($packages[$target] ??= self::holdsInfoFile($target)))
                    ) {
                        $directories[$installed . $name . \DIRECTORY_SEPARATOR] = $target;
                    }
                }
            }

            // Last on the stack is walked first: the order of the files, so that a directory with two names gets the
            // one that comes first
            \krsort($directories, \SORT_STRING);
            foreach ($directories as $next => $real) {
                $stack[] = [$next, $real];
            }
        }

        \ksort($files, \SORT_STRING);

        return $files;
    }

    private static function holdsInfoFile(string $directory): bool
    {
        foreach (self::readDirectory($directory) as $name) {
            if (\str_ends_with($name, '.info.yml') && \is_file($directory . \DIRECTORY_SEPARATOR . $name)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string> the names in a directory, none if it cannot be read
     */
    private static function readDirectory(string $directory): array
    {
        // Asked first, as scandir() warns for such a directory
        return \is_readable($directory) ? (\scandir($directory, \SCANDIR_SORT_NONE) ?: []) : [];
    }
}
