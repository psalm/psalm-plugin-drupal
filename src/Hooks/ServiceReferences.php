<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use Psalm\Codebase;
use Psalm\CodeLocation;
use Psalm\CodeLocation\Raw;
use Psalm\Config;
use Psalm\DrupalPlugin\Issues\DeprecatedService;
use Psalm\DrupalPlugin\Plugin;
use Psalm\DrupalPlugin\Project;
use Psalm\Internal\Provider\ClassLikeStorageProvider;
use Psalm\IssueBuffer;
use Psalm\Plugin\EventHandler\AfterCodebasePopulatedInterface;
use Psalm\Plugin\EventHandler\Event\AfterCodebasePopulatedEvent;
use Psalm\Storage\AttributeStorage;
use Psalm\Storage\ClassLikeStorage;
use Psalm\Storage\FunctionLikeParameter;
use Psalm\Storage\MethodStorage;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TNull;
use Psalm\Type\Union;

/**
 * Reports deprecated services that a constructor gets, by autowiring of its types or by #[Autowire(service: ...)], and
 * those that the *.services.yml files of the analyzed modules pass to other services.
 */
final class ServiceReferences implements AfterCodebasePopulatedInterface
{
    /** On a class, each of them can set an argument of its constructor */
    private const ARGUMENT_ATTRIBUTES = [
        'symfony\component\dependencyinjection\attribute\asdecorator' => true,
        'symfony\component\dependencyinjection\attribute\astagdecorator' => true,
        'symfony\component\dependencyinjection\attribute\autoconfigure' => true,
    ];

    /** The argument of each attribute with which a class decorates other services */
    private const DECORATING_ATTRIBUTES = [
        'symfony\component\dependencyinjection\attribute\asdecorator' => 'decorates',
        'symfony\component\dependencyinjection\attribute\astagdecorator' => 'tag',
    ];

    private const AUTOWIRE = 'symfony\component\dependencyinjection\attribute\autowire';

    private static ?Project $project = null;

    public static function configure(Project $project): void
    {
        self::$project = $project;
    }

    #[\Override]
    public static function afterCodebasePopulated(AfterCodebasePopulatedEvent $event): void
    {
        if (self::$project !== null) {
            self::reportAutowiredTypes(self::$project, $event->getCodebase());
            self::reportNamedServices(self::$project, $event->getCodebase());
            self::reportYamlReferences(self::$project, $event->getCodebase());
        }
    }

    private static function reportAutowiredTypes(Project $project, Codebase $codebase): void
    {
        $decorated = self::getDecoratedByAttributes($project, $codebase->classlike_storage_provider);
        if ($decorated === null) {
            return;
        }

        foreach ($project->getAutowiredServices() as [$class, $arguments]) {
            $constructor = self::getConstructor($codebase->classlike_storage_provider, $class);
            if ($constructor === null) {
                continue;
            }

            [$declaring, $method] = $constructor;
            foreach ($method->params as $position => $parameter) {
                $type = self::getAutowiredType($parameter);
                // What `arguments` pass is reported in the YAML file
                if ($type !== null && !self::isPassed($arguments, $position, $parameter->name, $type)) {
                    $deprecation = $project->getAutowiringDeprecation($type, $decorated);
                    $location = $parameter->signature_type_location;
                    if ($deprecation !== null && $location !== null) {
                        $message = "Autowiring passes the service \"$type\" here. $deprecation";
                        self::report($codebase, $declaring, $method, $parameter, $location, $message);
                    }
                }
            }
        }
    }

    /**
     * In any class, also one without a service: Drupal's AutowireTrait reads the attribute too
     */
    private static function reportNamedServices(Project $project, Codebase $codebase): void
    {
        foreach ($codebase->classlike_storage_provider->getAll() as $storage) {
            $constructor = $storage->methods['__construct'] ?? null;
            if ($constructor === null) {
                continue;
            }

            foreach ($constructor->params as $position => $parameter) {
                foreach ($parameter->attributes as $attribute) {
                    $argument = \strtolower($attribute->fq_class_name) === self::AUTOWIRE
                        ? self::getStringArgument($attribute, 'service', 1)
                        : null;
                    if ($argument === null) {
                        continue;
                    }

                    [$id, $location] = $argument;
                    $deprecation = $project->getServiceDeprecation($id);
                    if ($deprecation !== null
                        && !self::replacesAttribute($project, $storage->name, $position, $parameter)
                    ) {
                        $message = "#[Autowire] names the service \"$id\" here. $deprecation";
                        self::report($codebase, $storage, $constructor, $parameter, $location, $message);
                    }
                }
            }
        }
    }

    /**
     * Whether the container passes something else than what #[Autowire] names: a service of the class has `arguments`
     * for the parameter. A deprecated service can use deprecated ones.
     */
    private static function replacesAttribute(
        Project $project,
        string $class,
        int $position,
        FunctionLikeParameter $parameter,
    ): bool {
        $type = self::getClassType($parameter);
        foreach ($project->getArgumentsOfClass($class) as $arguments) {
            if ($arguments === null || self::isPassed($arguments, $position, $parameter->name, $type)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether `arguments` pass a parameter. A placeholder in a key can stand for any position or name.
     *
     * @param array<array-key, mixed> $arguments
     */
    private static function isPassed(array $arguments, int $position, string $name, ?string $type): bool
    {
        return \array_intersect_key($arguments, [$position => 0, '$' . $name => 0, $type ?? '' => 0]) !== []
            || \str_contains(\implode(\array_keys($arguments)), '%');
    }

    /**
     * An argument of an attribute, by its name or its position, if it is one literal string
     *
     * @return array{string, CodeLocation}|null the value and where it is
     */
    private static function getStringArgument(AttributeStorage $attribute, string $name, int $position): ?array
    {
        foreach ($attribute->args as $offset => $argument) {
            if ($argument->name === $name || ($argument->name === null && $offset === $position)) {
                return $argument->type instanceof Union && $argument->type->isSingleStringLiteral()
                    ? [$argument->type->getSingleStringLiteral()->value, $argument->location]
                    : null;
            }
        }

        return null;
    }

    /**
     * The ids that the classes of services decorate with an attribute. Null if one of them is not a literal string, as
     * any service can then be decorated.
     *
     * @return array<array-key, mixed>|null ids as keys
     */
    private static function getDecoratedByAttributes(Project $project, ClassLikeStorageProvider $classes): ?array
    {
        $decorated = [];
        foreach ($project->getServices() as $class) {
            foreach ($classes->has($class) ? $classes->get($class)->attributes : [] as $attribute) {
                $name = self::DECORATING_ATTRIBUTES[\strtolower($attribute->fq_class_name)] ?? null;
                if ($name === null) {
                    continue;
                }

                $value = self::getStringArgument($attribute, $name, 0)[0] ?? null;
                if ($value === null) {
                    return null;
                }

                $decorated += $name === 'tag' ? $project->getTaggedServices($value) : [$value => true];
            }
        }

        return $decorated;
    }

    /**
     * The constructor that the container calls for a class, and the class that has its code: it can be that of a parent
     * or a trait
     *
     * @return array{ClassLikeStorage, MethodStorage}|null
     */
    private static function getConstructor(ClassLikeStorageProvider $classes, string $class): ?array
    {
        if (!$classes->has($class)) {
            return null;
        }

        $storage = $classes->get($class);
        foreach ($storage->attributes as $attribute) {
            if (isset(self::ARGUMENT_ATTRIBUTES[\strtolower($attribute->fq_class_name)])) {
                return null;
            }
        }

        $id = $storage->declaring_method_ids['__construct'] ?? null;
        if ($id === null) {
            return null;
        }

        $declaring = $classes->get($id->fq_class_name);
        $method = $declaring->methods['__construct'] ?? null;

        return $method === null ? null : [$declaring, $method];
    }

    /**
     * The class whose name is the id of the service that the container passes, null if that is not certain
     */
    private static function getAutowiredType(FunctionLikeParameter $parameter): ?string
    {
        // An attribute such as #[Autowire] or #[Target] can choose another service
        return $parameter->attributes !== [] || $parameter->is_variadic ? null : self::getClassType($parameter);
    }

    /**
     * The one class of the native type of a parameter, also if it is nullable
     */
    private static function getClassType(FunctionLikeParameter $parameter): ?string
    {
        // Symfony passes the service to a nullable or optional parameter too
        $types = \array_filter(
            $parameter->signature_type?->getAtomicTypes() ?? [],
            static fn($type): bool => !$type instanceof TNull,
        );
        $type = \count($types) === 1 ? \reset($types) : null;

        return $type instanceof TNamedObject && $type->extra_types === [] ? $type->value : null;
    }

    private static function report(
        Codebase $codebase,
        ClassLikeStorage $declaring,
        MethodStorage $constructor,
        FunctionLikeParameter $parameter,
        CodeLocation $location,
        string $message,
    ): void {
        // A class can be in core, and `psalm src/Cart.php` only asks for that file
        if (!$codebase->analyzer->canReportIssues($location->file_path)) {
            return;
        }

        // The docblock of a promoted parameter is that of its property
        $property = $parameter->promoted_property ? $declaring->properties[$parameter->name] ?? null : null;

        // Psalm drops the same issue of a second service with this constructor
        IssueBuffer::maybeAdd(
            new DeprecatedService($message, $location),
            $declaring->suppressed_issues + $constructor->suppressed_issues + ($property->suppressed_issues ?? []),
        );
    }

    private static function reportYamlReferences(Project $project, Codebase $codebase): void
    {
        // `psalm path/to/File.php` only asks for the issues of that path. The field that tells it is internal.
        // @todo-by https://github.com/vimeo/psalm/issues/19062 use the public way to ask, once a Psalm release has it
        if ($codebase->analyzer->analyzes_part_of_the_project) {
            return;
        }

        foreach ($project->getServiceFiles() as $file) {
            // Psalm compares paths as they are, and on Windows these have `\` except before the file name
            $file = \str_replace('/', \DIRECTORY_SEPARATOR, $file);
            if (!self::isAnalyzed($codebase->config, $file)) {
                continue;
            }

            $text = (string) \file_get_contents($file);
            foreach (Project::getServiceReferences($text) as $offset => $id) {
                $deprecation = $project->getServiceDeprecation($id);
                if ($deprecation === null) {
                    continue;
                }

                $end = $offset + \strcspn($text, "'\",]} \t\r\n", $offset) - 1;
                $codebase->addReportableFiles([$file]);
                IssueBuffer::maybeAdd(new DeprecatedService(
                    $deprecation,
                    new Raw($text, $file, $codebase->config->shortenFileName($file), $offset, $end),
                ));
            }
        }
    }

    /**
     * Whether the project has code of the module of a *.services.yml file. It may list the src or includes directory
     * alone, or a file such as `<name>.module`.
     */
    private static function isAnalyzed(Config $config, string $file): bool
    {
        $directory = \dirname($file) . \DIRECTORY_SEPARATOR;
        $paths = [$file, $directory . 'src' . \DIRECTORY_SEPARATOR, $directory . 'includes' . \DIRECTORY_SEPARATOR];
        foreach (Plugin::FILE_EXTENSIONS as $extension) {
            $paths[] = $directory . \basename($file, 'services.yml') . $extension;
        }

        return \array_filter($paths, $config->isInProjectDirs(...)) !== [];
    }
}
