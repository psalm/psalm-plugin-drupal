<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use Override;
use Psalm\Codebase;
use Psalm\Context;
use Psalm\DrupalPlugin\Project;
use Psalm\Plugin\EventHandler\AfterCodebasePopulatedInterface;
use Psalm\Plugin\EventHandler\Event\AfterCodebasePopulatedEvent;
use Psalm\Storage\ClassLikeStorage;

use function explode;
use function file_get_contents;
use function preg_match_all;
use const PREG_SET_ORDER;
use function str_replace;
use function str_starts_with;
use function strtolower;

/**
 * Tells the detection of unused code what Drupal calls: what the YAML files of a module name, the plugins that Drupal
 * discovers by their namespace, and the methods with a #[Hook].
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
    private const SUBSCRIBER = 'symfony\component\eventdispatcher\eventsubscriberinterface';
    private const SERVICE_MODIFIER = 'drupal\core\dependencyinjection\servicemodifierinterface';
    private const SERVICE_PROVIDER = 'drupal\core\dependencyinjection\serviceproviderinterface';

    private static ?Project $project = null;

    public static function configure(Project $project): void
    {
        self::$project = $project;
    }

    #[Override]
    public static function afterCodebasePopulated(AfterCodebasePopulatedEvent $event): void
    {
        $codebase = $event->getCodebase();
        $core = self::$project->core ?? null;
        foreach (self::$project->extensions ?? [] as $directory) {
            // Core names no class of another module. The project may only be the src directory of a module.
            if ($core !== null && str_starts_with($directory, $core . '/')) {
                continue;
            }

            foreach (Project::glob($directory . '/*.yml') as $file) {
                self::referenceNamedClasses($codebase, self::IN_YAML, $file, $file);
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
        $namespace = explode('\\', $storage->name);
        $extension = $namespace[1] ?? '';
        $info = self::$project->extensions[$extension] ?? null;
        if ($namespace[0] !== 'Drupal' || $info === null) {
            return;
        }

        $info .= "/$extension.info.yml";
        $is_provider = isset($storage->class_implements[self::SERVICE_MODIFIER])
            || isset($storage->class_implements[self::SERVICE_PROVIDER]);
        if ($is_provider || (isset($namespace[3]) && isset(self::DISCOVERED[$namespace[2]]))) {
            self::referenceCreation($codebase, $storage->name, $info);
            // The handlers of an entity type are strings in its annotation
            self::referenceNamedClasses($codebase, self::IN_ANNOTATION, $file, $info);
        }

        $is_subscriber = isset($storage->class_implements[self::SUBSCRIBER]);
        foreach ($storage->methods as $name => $method) {
            foreach ($method->attributes as $attribute) {
                if (strtolower($attribute->fq_class_name) === self::HOOK) {
                    $codebase->methodExists($storage->name . '::' . $name, source_file_path: $info);
                }
            }

            // getSubscribedEvents() names the methods, so they are used if it is
            if ($is_subscriber && $method->visibility === 1 && $name !== 'getsubscribedevents') {
                $context = new Context();
                $context->calling_method_id = strtolower($storage->name) . '::getsubscribedevents';
                $codebase->addReferenceToFunctionLike(strtolower($storage->name) . '::' . $name, null, $context);
            }
        }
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
        $text = str_replace('\\\\', '\\', (string) file_get_contents($file));
        preg_match_all($pattern, $text, $matches, PREG_SET_ORDER);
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
        $codebase->addReferenceToClass(strtolower($class), file_path: $file);
        foreach (['__construct', 'create'] as $method) {
            $codebase->methodExists($class . '::' . $method, source_file_path: $file);
        }
    }
}
