<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use Psalm\Codebase;
use Psalm\DrupalPlugin\Project;
use Psalm\Internal\Analyzer\ClassLikeAnalyzer;
use Psalm\Plugin\EventHandler\AfterCodebasePopulatedInterface;
use Psalm\Plugin\EventHandler\Event\AfterCodebasePopulatedEvent;
use Psalm\Storage\AttributeStorage;
use Psalm\Storage\ClassLikeStorage;
use Psalm\Storage\MethodStorage;
use Psalm\Type\Atomic\TKeyedArray;

/**
 * Tells the detection of unused code what Drupal calls: what the YAML files of a module name, the plugins that Drupal
 * discovers by their namespace, the methods of a #[Hook], the commands and hooks of Drush, and the routes and console
 * commands that it finds by their attribute.
 */
final class UsedByDrupal implements AfterCodebasePopulatedInterface
{
    /** Below `Drupal\<module>\`: where Drupal and Drush look for classes */
    private const DISCOVERED = [
        'Commands' => true,
        'Drush' => true,
        'Element' => true,
        'Entity' => true,
        'Hook' => true,
        'Install' => true,
        'Plugin' => true,
        'ProxyClass' => true,
    ];

    private const IN_YAML = '/["\'\s@\\\\](Drupal\\\\\w+\\\\[\w\\\\]+)(?:::(\w+))?(?=["\'\s:]|$)/';
    /** Only in quotes: a comment that mentions a class does not use it */
    private const IN_ANNOTATION = '/"\\\\?(Drupal\\\\\w+\\\\[\w\\\\]+)(?:::(\w+))?"/';

    /** `callback: Class::method` or `callback: [Class, method]` of a constraint */
    private const IN_SCHEMA = '/^[^#\n]*\bcallback:[\s["\'-]*\\\\?(Drupal\\\\\w+\\\\[\w\\\\]+)(?:::|["\']?\s*(?:,|\n\s*-)\s*["\']?)(\w+)/m';

    /**
     * Classes of core => the methods that they call on a value whose type Psalm cannot know. Without the class in the
     * project, nothing there calls them.
     */
    private const CALLS = [
        // On services that they get from the container by an ID
        'Drupal\Core\Cache\Context\CacheContextsManager' => [
            'Drupal\Core\Cache\Context\CalculatedCacheContextInterface::getLabel',
            'Drupal\Core\Cache\Context\CalculatedCacheContextInterface::getContext',
            'Drupal\Core\Cache\Context\CalculatedCacheContextInterface::getCacheableMetadata',
        ],
        'Drupal\Core\Plugin\Context\LazyContextRepository' => [
            'Drupal\Core\Plugin\Context\ContextProviderInterface::getRuntimeContexts',
            'Drupal\Core\Plugin\Context\ContextProviderInterface::getAvailableContexts',
        ],
        // @todo-by 2027-06-01 remove these if core is fixed: https://github.com/psalm/psalm-plugin-drupal/issues/147
        'Drupal\system\Controller\AssetControllerBase' => [
            'Drupal\Core\Asset\AssetCollectionGroupOptimizerInterface::optimizeGroup',
        ],
        'Drupal\jsonapi\Controller\EntityResource' => ['Drupal\jsonapi\Query\Sort::fields'],
    ];

    private const HOOK = 'drupal\core\hook\attribute\hook';
    private const COMMAND = 'symfony\component\console\attribute\ascommand';
    private const ROUTE = 'symfony\component\routing\attribute\route';
    /** Drush calls the static handle() of an attribute class, which a subclass inherits, so a subclass counts too */
    private const DRUSH = [
        'consolidation\annotatedcommand\attributes\command',
        'consolidation\annotatedcommand\attributes\hook',
        'drush\attributes\command',
        'drush\attributes\hook',
    ];
    /** At the start of a line of a docblock */
    private const IN_DRUSH_ANNOTATION = '~^(?:/\*)?[*\s]*@(?:command|hook)(?!\S)~m';
    private const SUBSCRIBER = 'symfony\component\eventdispatcher\eventsubscriberinterface';
    private const SERVICE_MODIFIER = 'drupal\core\dependencyinjection\servicemodifierinterface';
    private const SERVICE_PROVIDER = 'drupal\core\dependencyinjection\serviceproviderinterface';

    /**
     * The base classes whose properties Drupal reads by name, with the widest visibility that counts: 1 public,
     * 2 protected. Only get() of an attribute reads the protected properties of an object.
     */
    private const READ_BY_NAME = [
        'drupal\component\annotation\plugin' => 1,
        'drupal\component\plugin\attribute\plugin' => 2,
        'symfony\component\validator\constraint' => 1,
    ];
    private const CONFIG_ENTITY = 'drupal\core\config\entity\configentitybase';
    private const CONFIG_EXPORT = '/\bconfig_export\s*=\s*\{([^}]*)/';
    /** `"property"` or `"property" = "name in the configuration"` */
    private const EXPORTED = '/"(\w+)"(?:\s*[=:]\s*"\w*")?/';

    private static ?Project $project = null;

    public static function configure(Project $project): void
    {
        self::$project = $project;
    }

    #[\Override]
    public static function afterCodebasePopulated(AfterCodebasePopulatedEvent $event): void
    {
        $codebase = $event->getCodebase();
        // Not found in the text below: the class of `service:method` is in another file
        $named = [...self::$project?->getRouteMethods() ?? [], ...self::$project?->getServiceMethods() ?? []];
        foreach ($named as $file => $methods) {
            foreach ($methods as $method) {
                $codebase->methodExists($method, source_file_path: $file);
            }
        }

        $core = self::$project->core ?? null;
        // Real paths, with the separator of the system
        $is_in_core = static fn(string $path): bool => $core !== null
            && \str_starts_with($path . \DIRECTORY_SEPARATOR, $core . \DIRECTORY_SEPARATOR);
        $is_core_analyzed = false;
        foreach ($codebase->classlike_storage_provider->getAll() as $storage) {
            $file = $storage->location?->file_path;
            if ($file !== null && $codebase->config->isInProjectDirs($file)) {
                self::referenceClass($codebase, $storage, $file);
                $is_core_analyzed = $is_core_analyzed || $is_in_core($file);
                if ($core !== null) {
                    foreach (self::CALLS[$storage->name] ?? [] as $method) {
                        $codebase->methodExists($method, source_file_path: $core . '/core.services.yml');
                    }
                }
            }
        }

        foreach ([...($core === null ? [] : [$core]), ...\array_values(self::$project->extensions ?? [])] as $directory) {
            // Core names no class of another project, but its modules name classes of each other. The project may only
            // be the src directory of a module, without its YAML files.
            if (!$is_core_analyzed && $is_in_core($directory)) {
                continue;
            }

            foreach (Project::glob($directory . '/*.yml') as $file) {
                self::referenceNamedClasses($codebase, self::IN_YAML, $file, $file);
            }

            foreach (Project::glob($directory . '/config/schema/*.yml') as $file) {
                $text = \str_replace('\\\\', '\\', (string) \file_get_contents($file));
                \preg_match_all(self::IN_SCHEMA, $text, $matches, \PREG_SET_ORDER);
                foreach ($matches as $match) {
                    $codebase->methodExists($match[1] . '::' . $match[2], source_file_path: $file);
                }
            }
        }
    }

    /**
     * The methods of a class that are hooks, by a #[Hook] on the class or on the method
     *
     * @return list<string> an empty string for the __invoke() of a #[Hook] on a class that names no method
     */
    public static function getHookMethods(Codebase $codebase, ClassLikeStorage $storage): array
    {
        $methods = [];
        foreach ($storage->attributes as $attribute) {
            if (self::isInstanceOf($codebase, \strtolower($attribute->fq_class_name), self::HOOK)) {
                $method = self::getHookMethod($codebase, $attribute, '');
                if ($method !== null) {
                    $methods[] = $method;
                }
            }
        }

        // With the methods of traits and parents, which core also finds on the class
        foreach ($storage->declaring_method_ids as $name => $method_id) {
            $declaring_storage = $codebase->classlike_storage_provider->get($method_id->fq_class_name);
            foreach ($declaring_storage->methods[$method_id->method_name]->attributes ?? [] as $attribute) {
                if (self::isInstanceOf($codebase, \strtolower($attribute->fq_class_name), self::HOOK)) {
                    $method = self::getHookMethod($codebase, $attribute, $name);
                    // Core reads the attributes of public methods only, so another method cannot come from the rest
                    if ($method !== null
                        && (\strtolower($method) === $name || self::isPublic($codebase, $storage, $name))
                    ) {
                        $methods[] = $method;
                    }
                }
            }
        }

        return $methods;
    }

    /**
     * Whether the method that a class has under a name is public in that class
     *
     * @param string $name lowercase
     */
    public static function isPublic(Codebase $codebase, ClassLikeStorage $storage, string $name): bool
    {
        $method_id = $storage->declaring_method_ids[$name] ?? null;
        $appearing_id = $storage->appearing_method_ids[$name] ?? null;
        if ($method_id === null || $appearing_id === null) {
            return false;
        }

        $method = $codebase->classlike_storage_provider->get($method_id->fq_class_name)
            ->methods[$method_id->method_name] ?? null;
        if ($method === null) {
            return false;
        }

        // A trait adaptation changes the visibility in the class that uses the trait, which can be a parent
        $appearing_storage = $codebase->classlike_storage_provider->get($appearing_id->fq_class_name);
        $visibility = $appearing_storage->trait_visibility_map[$appearing_id->method_name] ?? $method->visibility;

        return $visibility === ClassLikeAnalyzer::VISIBILITY_PUBLIC;
    }

    private static function referenceClass(Codebase $codebase, ClassLikeStorage $storage, string $file): void
    {
        $namespace = \explode('\\', $storage->name);
        $extension = $namespace[1] ?? '';
        $info = self::$project->extensions[$extension] ?? null;
        $core = self::$project->core ?? null;
        // Drupal discovers nothing by its place in this namespace
        if ($namespace[0] === 'Drupal' && $extension === 'Core' && $core !== null) {
            self::referenceProperties($codebase, $storage, $file, $core . '/core.services.yml');
            self::referenceSubscriber($codebase, $storage, $core . '/core.services.yml');
        }

        if ($namespace[0] !== 'Drupal' || $info === null) {
            return;
        }

        $info .= "/$extension.info.yml";
        $is_provider = isset($storage->class_implements[self::SERVICE_MODIFIER])
            || isset($storage->class_implements[self::SERVICE_PROVIDER]);
        // The directory below src. Drupal and Drush look for each kind of class in its own.
        $kind = isset($namespace[3]) ? $namespace[2] : '';
        if ($is_provider || isset(self::DISCOVERED[$kind])) {
            self::referenceCreation($codebase, $storage->name, $info);
            // The handlers of an entity type are strings in its annotation
            self::referenceNamedClasses($codebase, self::IN_ANNOTATION, $file, $info);
        }

        foreach ($storage->attributes as $attribute) {
            $attribute_name = \strtolower($attribute->fq_class_name);
            if (
                ($kind === 'Command' && $attribute_name === self::COMMAND)
                || (($kind === 'Controller' || $kind === 'Form')
                    && self::isRoute($codebase, $attribute))
            ) {
                self::referenceCreation($codebase, $storage->name, $info);
            }
        }

        foreach (self::getHookMethods($codebase, $storage) as $method) {
            // Not the implicit __invoke(): core discovers such a class only in the Hook namespace, see DISCOVERED
            if ($method !== '') {
                $codebase->methodExists($storage->name . '::' . $method, source_file_path: $info);
            }
        }

        // In `Drush` itself Drush searches no directory but these two
        $has_commands = $kind === 'Commands'
            || ($kind === 'Drush' && (!isset($namespace[4]) || \in_array($namespace[3], ['Commands', 'Hooks'], true)));

        // With the methods of traits and parents, which core also finds on the class
        foreach ($storage->declaring_method_ids as $name => $method_id) {
            $declaring_storage = $codebase->classlike_storage_provider->get($method_id->fq_class_name);
            $method = $declaring_storage->methods[$method_id->method_name] ?? null;
            if ($method === null) {
                continue;
            }

            // Not addReferenceToFunctionLike(): Drush also reads what a command returns
            if ($has_commands && self::isPublic($codebase, $storage, $name) && self::isDrushMethod($codebase, $method)) {
                $codebase->methodExists($storage->name . '::' . $name, source_file_path: $info);
            }

            // Core does not read the methods of a form
            foreach ($kind === 'Controller' ? $method->attributes : [] as $attribute) {
                if (self::isRoute($codebase, $attribute)) {
                    self::referenceCreation($codebase, $storage->name, $info);
                    $codebase->methodExists($storage->name . '::' . $name, source_file_path: $info);
                }
            }
        }

        self::referenceProperties($codebase, $storage, $file, $info);
        self::referenceSubscriber($codebase, $storage, $info);
    }

    private static function referenceSubscriber(Codebase $codebase, ClassLikeStorage $storage, string $info): void
    {
        if (!isset($storage->class_implements[self::SUBSCRIBER])) {
            return;
        }

        // Not from getSubscribedEvents(): Psalm drops the references of a method when it analyzes its file
        foreach ($storage->methods as $name => $method) {
            if ($method->visibility === 1) {
                $codebase->addReferenceToFunctionLike(\strtolower($storage->name) . '::' . $name, file_path: $info);
            }
        }

        // A trait has other public methods than listeners, so the class or the trait must name the method
        foreach ($storage->declaring_method_ids as $name => $method_id) {
            $trait = $codebase->classlike_storage_provider->get($method_id->fq_class_name);
            if (!$trait->is_trait || $storage->location === null || $trait->location === null) {
                continue;
            }

            $text = $codebase->getFileContents($storage->location->file_path)
                . $codebase->getFileContents($trait->location->file_path);
            if (self::isPublic($codebase, $storage, $name) && \preg_match('/[\'"]' . $name . '[\'"]/i', $text) === 1) {
                $codebase->methodExists($storage->name . '::' . $name, source_file_path: $info);
            }
        }
    }

    private static function referenceProperties(
        Codebase $codebase,
        ClassLikeStorage $storage,
        string $file,
        string $info,
    ): void {
        $read = \max([0, ...\array_values(\array_intersect_key(self::READ_BY_NAME, $storage->parent_classes))]);
        $exported = isset($storage->parent_classes[self::CONFIG_ENTITY])
            ? self::getExportedProperties($codebase, $storage, $file)
            : [];

        // With the properties of parents: a base class of the module can declare what an entity type exports
        foreach ($storage->declaring_property_ids as $name => $class) {
            $property = $codebase->classlike_storage_provider->get($class)->properties[$name] ?? null;
            // get() of a configuration entity reads public and protected properties
            $widest = isset($exported[$name]) ? 2 : $read;
            if ($property !== null && !$property->is_static && $property->visibility <= $widest) {
                $codebase->addReferenceToProperty(\strtolower($class), $name, true, file_path: $info);
            }
        }
    }

    /**
     * The properties that `config_export` of an entity type names, as keys.
     *
     * @return array<true>
     */
    private static function getExportedProperties(Codebase $codebase, ClassLikeStorage $storage, string $file): array
    {
        $exported = [];
        foreach ($storage->attributes as $attribute) {
            foreach ($attribute->args as $argument) {
                if ($argument->name !== 'config_export') {
                    continue;
                }

                // A constant expression has one type
                $array = $codebase->getAttributeArgType($argument)->getSingleAtomic();
                foreach ($array instanceof TKeyedArray ? $array->properties : [] as $key => $value) {
                    if (\is_string($key)) {
                        $exported[$key] = true;
                    } elseif ($value->isSingleStringLiteral()) {
                        $exported[$value->getSingleStringLiteral()->value] = true;
                    }
                }

                return $exported;
            }
        }

        // The annotation syntax
        \preg_match(self::CONFIG_EXPORT, (string) \file_get_contents($file), $export);
        \preg_match_all(self::EXPORTED, $export[1] ?? '', $matches);

        return \array_fill_keys($matches[1], true);
    }

    /** Whether Drush runs the method, if it is public, as a command or around one */
    private static function isDrushMethod(Codebase $codebase, MethodStorage $method): bool
    {
        if ($method->is_static) {
            return false;
        }

        foreach ($method->attributes as $attribute) {
            foreach (self::DRUSH as $class) {
                if (self::isInstanceOf($codebase, \strtolower($attribute->fq_class_name), $class)) {
                    return true;
                }
            }
        }

        // Drush reads the annotations only of a method without attributes
        $location = $method->stmt_location;
        if ($method->attributes !== [] || $location?->docblock_start === null) {
            return false;
        }

        // Not from the disk: the offsets are those of the text that Psalm parsed, such as an editor buffer
        $length = $location->raw_file_start - $location->docblock_start;
        $text = \substr($codebase->getFileContents($location->file_path), $location->docblock_start, $length);

        // Without the comments between the docblock and the method
        return \preg_match(self::IN_DRUSH_ANNOTATION, \explode('*/', $text)[0]) === 1;
    }

    public static function isRoute(Codebase $codebase, AttributeStorage $attribute): bool
    {
        return self::isInstanceOf($codebase, \strtolower($attribute->fq_class_name), self::ROUTE);
    }

    /** Core reads #[Route] and #[Hook] with ReflectionAttribute::IS_INSTANCEOF, so a subclass counts too */
    private static function isInstanceOf(Codebase $codebase, string $attribute_name, string $class): bool
    {
        // Psalm has no storage for an attribute class that it cannot find
        return $attribute_name === $class
            || ($codebase->classlike_storage_provider->has($attribute_name)
                && isset($codebase->classlike_storage_provider->get($attribute_name)->parent_classes[$class]));
    }

    /** The method that a #[Hook] names, $default without one, null if Psalm does not know the name */
    private static function getHookMethod(Codebase $codebase, AttributeStorage $attribute, string $default): ?string
    {
        foreach ($attribute->args as $position => $argument) {
            if (($argument->name ?? ($position === 1 ? 'method' : null)) === 'method') {
                $type = $codebase->getAttributeArgType($argument);
                if (!$type->isSingleStringLiteral()) {
                    return null;
                }

                // Core also takes an empty name for none
                return $type->getSingleStringLiteral()->value ?: $default;
            }
        }

        return $default;
    }

    /**
     * References each `Drupal\module\Class` and `Drupal\module\Class::method` that the pattern finds in a file.
     *
     * @param non-empty-string $pattern
     */
    private static function referenceNamedClasses(
        Codebase $codebase,
        string $pattern,
        string $file,
        string $referencing_file,
    ): void {
        $text = \str_replace('\\\\', '\\', (string) \file_get_contents($file));
        \preg_match_all($pattern, $text, $matches, \PREG_SET_ORDER);
        foreach ($matches as $match) {
            if (!$codebase->classOrInterfaceExists($match[1])) {
                continue;
            }

            self::referenceCreation($codebase, $match[1], $referencing_file);
            if (isset($match[2])) {
                $codebase->methodExists($match[1] . '::' . $match[2], source_file_path: $referencing_file);
            }
        }
    }

    private static function referenceCreation(Codebase $codebase, string $class, string $file): void
    {
        $codebase->addReferenceToClass(\strtolower($class), file_path: $file);
        foreach (['__construct', 'create'] as $method) {
            $codebase->methodExists($class . '::' . $method, source_file_path: $file);
        }
    }
}
