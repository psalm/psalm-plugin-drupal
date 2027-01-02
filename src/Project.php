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

    /** With one of these keys, the types of a service's constructor do not tell what the container passes to it */
    private const NOT_BY_TYPE = [
        'abstract' => true,
        'alias' => true,
        'decorates' => true,
        'deprecated' => true,
        'factory' => true,
        'factory_class' => true,
        'factory_method' => true,
        'factory_service' => true,
        'parent' => true,
        'synthetic' => true,
    ];

    /** With one of these tags, a compiler pass can remove or replace the service, or put an argument first */
    private const TAGS_THAT_CHANGE_SERVICES = [
        'auto_alias' => true,
        'backend_overridable' => true,
        'container.excluded' => true,
        'container.remove_if_missing' => true,
        'http_middleware' => true,
        'session_handler_proxy' => true,
    ];

    /** @var array<string, string>|null service id => class */
    private ?array $services = null;

    /** @var array<string, true> declared services whose class the YAML does not tell */
    private array $classless_services = [];

    /** @var array<string, string> service id or alias => why it is deprecated */
    private array $deprecations = [];

    /** @var array<string, string> the same, for those whose service autowiring can pass */
    private array $autowiring_deprecations = [];

    /** @var array<string, true> the types with an id `Foo\Bar $name`, which is for the parameters of that name */
    private array $named_types = [];

    /** @var array<string, array<string, true>> id => the ids of its chain of aliases, as keys */
    private array $alias_chains = [];

    /** @var array<array-key, array<string, true>> id => the names of its tags, as keys */
    private array $tags = [];

    /** @var list<array{string, array<array-key, mixed>}> class and arguments of each autowired service */
    private array $autowired = [];

    /** @var list<string> see getClassesWithUncertainArguments() */
    private array $uncertain_classes = [];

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
     * The files in which core and the extensions declare their hooks
     *
     * @return list<string>
     */
    public function getApiFiles(): array
    {
        $files = [];
        $core = $this->core === null ? [] : [$this->core, $this->core . '/lib/Drupal/Core/*'];
        foreach ([...$core, ...\array_values($this->extensions)] as $directory) {
            $files = [...$files, ...self::glob($directory . '/*.api.php')];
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

        $definitions = [];
        $autowire = [];
        foreach ($this->getServiceFiles() as $file) {
            $services = self::getArray(self::readYaml($file), 'services') ?? [];
            $definitions = \array_replace($definitions, $services);
            // `_defaults` is about the services of its file only
            $defaults = self::getArray($services, '_defaults') ?? [];
            foreach (\array_keys($services) as $id) {
                $definition = self::getArray($services, (string) $id) ?? [];
                $autowire[$id] = ($definition['autowire'] ?? $defaults['autowire'] ?? false) === true;
                $this->tags[$id] = self::getTagNames($definition) + self::getTagNames($defaults);
            }
        }

        // A decorated id becomes an alias of its decorator, so that no chain of aliases reaches what is behind it
        $decorated = \array_flip(\array_filter(\array_column($definitions, 'decorates'), \is_string(...)));
        $undecorated = \array_diff_key($definitions, $decorated);
        $classes = [];
        foreach (\array_keys($definitions) as $id) {
            $id = (string) $id;
            $class = self::resolveClass($definitions, $id);
            if ($class !== null) {
                $classes[$id] = $class;
            } else {
                $this->classless_services[$id] = true;
            }

            // The container knows an alias and the service at the end of its chain, not the aliases in between
            $target = self::resolveAlias($definitions, $id, $chain);
            $deprecation = $target === null
                ? null
                : self::getDeprecation($definitions, $id) ?? self::getDeprecation($definitions, $target);
            if ($deprecation !== null) {
                $this->deprecations[$id] = $deprecation;
                $end = self::resolveAlias($undecorated, $id);
                // AutowirePass does not pass a service that is missing or abstract. Behind a decorated id it passes
                // the decorator, and only the deprecation of the alias itself is left.
                $passed = match (true) {
                    $end === null || !\array_key_exists($end, $definitions),
                    \array_intersect_key($this->tags[$end] ?? [], self::TAGS_THAT_CHANGE_SERVICES) !== [] => null,
                    isset($decorated[$end]) => $end === $id ? null : self::getDeprecation($definitions, $id),
                    (self::getArray($definitions, $end)['abstract'] ?? false) === true => null,
                    default => $deprecation,
                };
                if ($passed !== null) {
                    $this->autowiring_deprecations[$id] = $passed;
                    $this->alias_chains[$id] = $chain;
                }
            }

            $named = \strstr($id, ' $', true);
            if ($named !== false) {
                $this->named_types[$named] = true;
            }

            $definition = self::getArray($definitions, $id) ?? [];
            // An alias, also in the short form `@id`, is no service of the class
            if ($class === null || \is_string($definitions[$id]) || isset($definition['alias'])) {
                continue;
            }

            $arguments = self::getArray($definition, 'arguments') ?? [];
            $changed = \array_intersect_key($this->tags[$id] ?? [], self::TAGS_THAT_CHANGE_SERVICES) !== [];
            if ($changed || $arguments !== [] || isset($definition['parent']) || isset($definition['deprecated'])) {
                $this->uncertain_classes[] = $class;
            }

            if ($autowire[$id] && !$changed
                && \array_intersect_key($definition, self::NOT_BY_TYPE) === []
                // A placeholder in a key can stand for the position or the name of any parameter
                && !\str_contains(\implode(\array_keys($arguments)), '%')
            ) {
                $this->autowired[] = [$class, $arguments];
            }
        }

        return $this->services = $classes;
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
     * Why the service that autowiring passes for a type is deprecated, null if it is not or if that is not certain
     *
     * @param array<array-key, mixed> $decorated the ids that attributes decorate, as keys
     */
    public function getAutowiringDeprecation(string $type, array $decorated): ?string
    {
        $this->getServices();

        return isset($this->named_types[$type])
            || \array_intersect_key($this->alias_chains[$type] ?? [], $decorated) !== []
                ? null
                : $this->autowiring_deprecations[$type] ?? null;
    }

    /**
     * @return array<array-key, array<string, true>> the services with a tag, ids as keys
     */
    public function getTaggedServices(string $tag): array
    {
        $this->getServices();

        return \array_filter($this->tags, static fn(array $tags): bool => isset($tags[$tag]));
    }

    /**
     * The services whose constructor gets what the types of its parameters name, except for their `arguments`
     *
     * @return list<array{string, array<array-key, mixed>}> class and arguments
     */
    public function getAutowiredServices(): array
    {
        $this->getServices();

        return $this->autowired;
    }

    /**
     * The classes of the services for which the YAML does not tell what their constructor gets, as it has `arguments`
     * or `parent`, or a tag with which a compiler pass changes them. A deprecated service can use deprecated ones.
     *
     * @return list<string>
     */
    public function getClassesWithUncertainArguments(): array
    {
        $this->getServices();

        return $this->uncertain_classes;
    }

    /**
     * @param array<array-key, mixed> $definition a service or `_defaults`
     * @return array<string, true> the names of its tags, as keys
     */
    private static function getTagNames(array $definition): array
    {
        $names = \array_map(
            static fn(mixed $tag): mixed => \is_array($tag) ? $tag['name'] ?? null : $tag,
            self::getArray($definition, 'tags') ?? [],
        );

        return \array_fill_keys(\array_filter($names, \is_string(...)), true);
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
     * The parameters of controllers, forms and access callbacks that hold raw text of the URL
     *
     * @return array<string, array<string, true>> `class::method` in lower case => names of parameters
     */
    public function getRouteParameters(): array
    {
        $parameters = [];
        foreach ($this->getRoutes() as $route) {
            $path = self::getString($route, 'path');
            if ($path === null) {
                continue;
            }

            $restricted = $this->isRestricted($route);
            $callbacks = $restricted ? [] : $this->getRouteCallbacks($route);
            \array_push($callbacks, ...$this->getAccessSources($route, $restricted));

            $converted = self::getArray(self::getArray($route, 'options') ?? [], 'parameters') ?? [];
            \preg_match_all('/\{(\w+)\}/', $path, $matches);
            foreach ($matches[1] as $parameter) {
                // A parameter with a type is converted to an object, an entity for example
                if (isset($converted[$parameter])) {
                    continue;
                }

                foreach ($callbacks as $callback) {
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
            \array_push($methods[$file], ...$this->getRouteCallbacks($route), ...$this->getAccessCallbacks($route));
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
     * @param array<array-key, mixed> $route
     * @return list<string>
     */
    private function getAccessCallbacks(array $route): array
    {
        return $this->resolveCallbacks([self::getString(self::getArray($route, 'requirements') ?? [], '_custom_access')]);
    }

    /**
     * The access callback of a route whose parameters are input: visitors reach it and its class is clear
     *
     * @param array<array-key, mixed> $route
     * @param bool $restricted the result of isRestricted() for the route
     * @return list<string>
     */
    private function getAccessSources(array $route, bool $restricted): array
    {
        $requirements = self::getArray($route, 'requirements') ?? [];
        // Drupal checks the `requirements` in their order and stops at the first that denies, so only a permission
        // above `_custom_access` keeps visitors from the access callback
        if ($restricted) {
            $order = \array_keys($requirements);
            if (\array_search('_permission', $order, true) < \array_search('_custom_access', $order, true)) {
                return [];
            }
        }

        // Drupal asks the container for the name first, so a declared service can stand for another class
        $access = self::getString($requirements, '_custom_access') ?? '';
        $id = \explode(':', $access, 2)[0];
        $class = $this->getServiceClass($id);
        // For `id::method`, core calls a static method on the class `id` but an instance method on the service, and
        // the YAML does not say which the method is
        $unclear = $class === null
            ? isset($this->classless_services[$id])
            : \str_contains($access, '::') && \strcasecmp($class, \ltrim($id, '\\')) !== 0;

        return $unclear ? [] : $this->getAccessCallbacks($route);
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
     * @param array<string, true>|null $seen
     * @param-out array<string, true> $seen the ids of the chain, as keys
     * @return string|null the service at the end of the chain of aliases, the id itself if it is no alias, null for a
     *     cycle, which the container does not build
     */
    private static function resolveAlias(array $definitions, string $id, ?array &$seen = null): ?string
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
