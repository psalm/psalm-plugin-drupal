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
        self::ATTRIBUTE_BASE => 2,
        'symfony\component\validator\constraint' => 1,
    ];
    private const ATTRIBUTE_BASE = 'drupal\component\plugin\attribute\attributebase';
    /** An attribute with a get() that returns only the ID, the class and the provider */
    private const PLUGIN_ID = 'drupal\component\plugin\attribute\pluginid';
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
        $core = self::$project->core ?? null;
        foreach (self::$project->extensions ?? [] as $directory) {
            // Core names no class of another module. The project may only be the src directory of a module.
            if ($core !== null && \str_starts_with($directory, $core . '/')) {
                continue;
            }

            foreach (Project::glob($directory . '/*.yml') as $file) {
                self::referenceNamedClasses($codebase, self::IN_YAML, $file, $file);
            }
        }

        // Not found in the text above: the class of `service:method` is in another file
        foreach (self::$project?->getRouteMethods() ?? [] as $file => $methods) {
            foreach ($methods as $method) {
                $codebase->methodExists($method, source_file_path: $file);
            }
        }

        foreach ($codebase->classlike_storage_provider->getAll() as $storage) {
            $file = $storage->location?->file_path;
            if ($file !== null && $codebase->config->isInProjectDirs($file)) {
                self::referenceClass($codebase, $storage, $file);
            }
        }
    }

    /**
     * The methods of a class that are hooks, by a #[Hook] on the class or on the method
     *
     * @return array<lowercase-string, non-empty-list<string>> method => its hooks. The method is an empty string for the
     *     __invoke() of a #[Hook] on a class that names no method, a hook for a name that Psalm does not know.
     */
    public static function getHookMethods(Codebase $codebase, ClassLikeStorage $storage): array
    {
        $methods = [];
        foreach ($storage->attributes as $attribute) {
            if (self::isInstanceOf($codebase, \strtolower($attribute->fq_class_name), self::HOOK)) {
                $method = self::getHookArgument($codebase, $attribute, 1, 'method', '');
                if ($method !== null) {
                    $methods[\strtolower($method)][] = self::getHookName($codebase, $attribute);
                }
            }
        }

        // With the methods of traits and parents, which core also finds on the class
        foreach ($storage->declaring_method_ids as $name => $method_id) {
            $declaring_storage = $codebase->classlike_storage_provider->get($method_id->fq_class_name);
            foreach ($declaring_storage->methods[$method_id->method_name]->attributes ?? [] as $attribute) {
                if (self::isInstanceOf($codebase, \strtolower($attribute->fq_class_name), self::HOOK)) {
                    $method = self::getHookArgument($codebase, $attribute, 1, 'method', $name);
                    // Core reads the attributes of public methods only, so another method cannot come from the rest
                    if ($method !== null
                        && (\strtolower($method) === $name || self::isPublic($codebase, $storage, $name))
                    ) {
                        $methods[\strtolower($method)][] = self::getHookName($codebase, $attribute);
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

        foreach (self::getHookMethods($codebase, $storage) as $method => $_) {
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

        if (!isset($storage->class_implements[self::SUBSCRIBER])) {
            return;
        }

        // Not from getSubscribedEvents(): Psalm drops the references of a method when it analyzes its file
        foreach ($storage->methods as $name => $method) {
            if ($method->visibility === 1) {
                $codebase->addReferenceToFunctionLike(\strtolower($storage->name) . '::' . $name, file_path: $info);
            }
        }
    }

    private static function referenceProperties(
        Codebase $codebase,
        ClassLikeStorage $storage,
        string $file,
        string $info,
    ): void {
        $bases = $storage->parent_classes;
        if (isset($bases[self::PLUGIN_ID])) {
            unset($bases[self::ATTRIBUTE_BASE]);
        }

        $read = \max([0, ...\array_values(\array_intersect_key(self::READ_BY_NAME, $bases))]);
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

    /** The hook of a #[Hook], an empty string if Psalm does not know it */
    private static function getHookName(Codebase $codebase, AttributeStorage $attribute): string
    {
        $class = $attribute->fq_class_name;
        $constructor = $codebase->classlike_storage_provider->has($class)
            ? $codebase->getDeclaringMethodId($class . '::__construct')
            : null;

        // A subclass with a constructor of its own can have other parameters
        return \strtolower($constructor ?? '') === self::HOOK . '::__construct'
            ? self::getHookArgument($codebase, $attribute, 0, 'hook', '') ?? ''
            : '';
    }

    /** What a #[Hook] has for a parameter, $default without a value, null if Psalm does not know the value */
    private static function getHookArgument(
        Codebase $codebase,
        AttributeStorage $attribute,
        int $offset,
        string $name,
        string $default,
    ): ?string {
        foreach ($attribute->args as $position => $argument) {
            if (($argument->name ?? ($position === $offset ? $name : null)) === $name) {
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
