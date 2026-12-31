<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use Psalm\Codebase;
use Psalm\Context;
use Psalm\DrupalPlugin\Project;
use Psalm\Plugin\EventHandler\AfterCodebasePopulatedInterface;
use Psalm\Plugin\EventHandler\Event\AfterCodebasePopulatedEvent;
use Psalm\Storage\AttributeStorage;
use Psalm\Storage\ClassLikeStorage;

/**
 * Tells the detection of unused code what Drupal calls: what the YAML files of a module name, the plugins that Drupal
 * discovers by their namespace, the methods of a #[Hook], and the routes and console commands that it finds by their
 * attribute.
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
    private const SUBSCRIBER = 'symfony\component\eventdispatcher\eventsubscriberinterface';
    private const SERVICE_MODIFIER = 'drupal\core\dependencyinjection\servicemodifierinterface';
    private const SERVICE_PROVIDER = 'drupal\core\dependencyinjection\serviceproviderinterface';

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
                    && self::isInstanceOf($codebase, $attribute_name, self::ROUTE))
            ) {
                self::referenceCreation($codebase, $storage->name, $info);
            } elseif (self::isInstanceOf($codebase, $attribute_name, self::HOOK)) {
                // Without a method it is __invoke(), which Psalm does not report
                $method = self::getHookMethod($codebase, $attribute);
                if ($method !== null) {
                    $codebase->methodExists($storage->name . '::' . $method, source_file_path: $info);
                }
            }
        }

        // With the methods of traits and parents, which core also finds on the class
        foreach ($storage->declaring_method_ids as $name => $method_id) {
            $declaring_storage = $codebase->classlike_storage_provider->get($method_id->fq_class_name);
            foreach ($declaring_storage->methods[$method_id->method_name]->attributes ?? [] as $attribute) {
                $attribute_name = \strtolower($attribute->fq_class_name);
                // Core does not read the methods of a form
                $is_route = $kind === 'Controller' && self::isInstanceOf($codebase, $attribute_name, self::ROUTE);
                if ($is_route) {
                    self::referenceCreation($codebase, $storage->name, $info);
                }

                if ($is_route || self::isInstanceOf($codebase, $attribute_name, self::HOOK)) {
                    $codebase->methodExists($storage->name . '::' . $name, source_file_path: $info);
                }
            }
        }

        $is_subscriber = isset($storage->class_implements[self::SUBSCRIBER]);
        foreach ($storage->methods as $name => $method) {
            // getSubscribedEvents() names the methods, so they are used if it is
            if ($is_subscriber && $method->visibility === 1 && $name !== 'getsubscribedevents') {
                $context = new Context();
                $context->calling_method_id = \strtolower($storage->name) . '::getsubscribedevents';
                $codebase->addReferenceToFunctionLike(\strtolower($storage->name) . '::' . $name, null, $context);
            }
        }
    }

    /** Core reads #[Route] and #[Hook] with ReflectionAttribute::IS_INSTANCEOF, so a subclass counts too */
    private static function isInstanceOf(Codebase $codebase, string $attribute_name, string $class): bool
    {
        // Psalm has no storage for an attribute class that it cannot find
        return $attribute_name === $class
            || ($codebase->classlike_storage_provider->has($attribute_name)
                && isset($codebase->classlike_storage_provider->get($attribute_name)->parent_classes[$class]));
    }

    /** The method that a #[Hook] on a class names */
    private static function getHookMethod(Codebase $codebase, AttributeStorage $attribute): ?string
    {
        foreach ($attribute->args as $position => $argument) {
            if (($argument->name ?? ($position === 1 ? 'method' : null)) === 'method') {
                $type = $codebase->getAttributeArgType($argument);

                return $type->isSingleStringLiteral() ? $type->getSingleStringLiteral()->value : null;
            }
        }

        return null;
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
