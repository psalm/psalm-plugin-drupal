<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use PhpParser\Node;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use Psalm\Codebase;
use Psalm\CodeLocation;
use Psalm\Plugin\EventHandler\AfterCodebasePopulatedInterface;
use Psalm\Plugin\EventHandler\Event\AfterCodebasePopulatedEvent;
use Psalm\Storage\ClassLikeStorage;

/**
 * Knows the properties that have a value although no constructor gives them one:
 *
 * - those of a base class or a trait of Drupal that sets them later, `FormBase::$configFactory` in configFactory()
 * - those that create() sets, which is how Drupal makes controllers, forms and plugins
 * - those that a method sets which the constructor of a stub calls, as Psalm does not analyze the body of a stub
 * - those that buildForm() of a form and init() of a Views plugin set, which Drupal calls before the other methods
 *
 * A property that the constructor of the base class sets is still reported: a class that does not call that
 * constructor leaves it without a value. The exception is a property that the constructor sets only sometimes and
 * that is NULL otherwise, `ConfigEntityBase::$originalId`.
 */
final class InitializedByDrupal implements AfterCodebasePopulatedInterface
{
    /**
     * Method => the interface that makes Drupal call it first, the class of a stub whose constructor calls it, or null
     * for a static factory
     */
    private const INITIALIZERS = [
        'create' => null,
        'createinstance' => null,
        'buildform' => 'drupal\core\form\forminterface',
        'init' => 'drupal\views\plugin\views\viewsplugininterface',
        // @todo-by https://github.com/vimeo/psalm/issues/19091 remove these, with the constructors in the stubs
        'initialize' => 'symfony\component\httpfoundation\request',
        'getname' => 'symfony\component\httpfoundation\file\uploadedfile',
        'setprefix' => 'drupal\core\database\connection',
    ];

    // @todo-by 2027-06-01 remove NULL_IF_NOT_SET if core has `@var string|null`: https://github.com/psalm/psalm-plugin-drupal/issues/67
    /**
     * Class => the property that its constructor sets only under a condition. It has no native type, so it is NULL
     * until then, but core documents it as a string.
     */
    private const NULL_IF_NOT_SET = [
        'Drupal\Core\Config\Entity\ConfigEntityBase' => 'originalId',
    ];

    #[\Override]
    public static function afterCodebasePopulated(AfterCodebasePopulatedEvent $event): void
    {
        $codebase = $event->getCodebase();
        $seen = [];
        foreach ($codebase->classlike_storage_provider->getAll() as $storage) {
            if (!self::isInProject($codebase, $storage)) {
                continue;
            }

            self::markInitializers($codebase, $storage);

            foreach ($storage->appearing_property_ids as $name => $_) {
                $declaring = $storage->declaring_property_ids[$name] ?? null;
                if ($declaring === null || \array_key_exists($declaring, $seen)) {
                    continue;
                }

                $seen[$declaring] = true;
                $declaring_storage = $codebase->classlike_storage_provider->get($declaring);
                if (\str_starts_with(\strtolower($declaring_storage->name), 'drupal\\')
                    && !self::isInProject($codebase, $declaring_storage)
                ) {
                    self::markSetLater($codebase, $declaring_storage);
                }
            }
        }
    }

    private static function isInProject(Codebase $codebase, ClassLikeStorage $storage): bool
    {
        return $storage->location !== null && $codebase->config->isInProjectDirs($storage->location->file_path);
    }

    /**
     * Marks the properties of a base class or trait of Drupal that its own constructor leaves unset
     */
    private static function markSetLater(Codebase $codebase, ClassLikeStorage $storage): void
    {
        $open = [];
        $location = null;
        foreach ($storage->properties as $name => $property) {
            if (!$property->is_static && !$property->has_default) {
                $open[$name] = true;
                // Not the location of the class: a stub of the class replaces that, but it does not replace the
                // location of a property that the stub does not declare
                $location ??= $property->location;
            }
        }

        $class = $location === null ? null : self::getClass($codebase, $storage, $location);
        if ($class === null) {
            return;
        }

        $constructor = $class->getMethod('__construct');
        $set_by_constructor = $constructor === null ? [] : self::getOwnAssignments($class, $constructor);
        unset($set_by_constructor[self::NULL_IF_NOT_SET[$storage->name] ?? '']);
        $set_by_trait = [];
        if ($storage->is_trait) {
            foreach ($class->getMethods() as $method) {
                $set_by_trait += self::getAssignments($method, 'this');
            }
        }

        foreach ($open as $name => $_) {
            // A trait that never sets the property leaves that to the class
            if (!isset($set_by_constructor[$name]) && (!$storage->is_trait || isset($set_by_trait[$name]))) {
                $storage->initialized_properties[$name] = true;
            }
        }
    }

    /**
     * Marks the properties that the methods which Drupal calls first set
     */
    private static function markInitializers(Codebase $codebase, ClassLikeStorage $storage): void
    {
        $class = null;
        foreach (self::INITIALIZERS as $method_name => $caller) {
            // A class calls it through a stub only if no class in between has a constructor of its own
            if (!isset($storage->methods[$method_name])
                || ($caller !== null && !isset($storage->class_implements[$caller])
                    && \strtolower($storage->declaring_method_ids['__construct']->fq_class_name ?? '') !== $caller)
                || ($caller === null && !$storage->methods[$method_name]->is_static)
            ) {
                continue;
            }

            $class ??= self::getClass($codebase, $storage, $storage->location);
            $method = $class?->getMethod($method_name);
            if ($class === null || $method === null) {
                continue;
            }

            $assigned = $caller === null
                ? self::getAssignments($method, null)
                : self::getOwnAssignments($class, $method);
            foreach ($assigned as $name => $_) {
                $declaring = $storage->declaring_property_ids[$name] ?? null;
                if ($declaring !== null) {
                    $codebase->classlike_storage_provider->get($declaring)->initialized_properties[$name] = true;
                }
            }
        }
    }

    /**
     * The properties of `$this` that a method sets, also through the methods of the class that it calls
     *
     * @return array<string, true>
     */
    private static function getOwnAssignments(ClassLike $class, ClassMethod $method): array
    {
        $assigned = [];
        $queue = [$method];
        $visited = [];
        while (($current = \array_pop($queue)) !== null) {
            if (isset($visited[$current->name->toLowerString()])) {
                continue;
            }

            $visited[$current->name->toLowerString()] = true;
            $assigned += self::getAssignments($current, 'this');
            foreach ($current->params as $parameter) {
                if ($parameter->isPromoted() && $parameter->var instanceof Variable && \is_string($parameter->var->name)) {
                    $assigned[$parameter->var->name] = true;
                }
            }

            foreach ((new NodeFinder())->findInstanceOf($current->stmts ?? [], MethodCall::class) as $call) {
                $called = $call->var instanceof Variable
                    && $call->var->name === 'this'
                    && $call->name instanceof Identifier
                        ? $class->getMethod($call->name->name)
                        : null;
                if ($called !== null) {
                    $queue[] = $called;
                }
            }
        }

        return $assigned;
    }

    /**
     * @param string|null $variable the variable with the object, null for any but `$this`
     * @return array<string, true>
     */
    private static function getAssignments(ClassMethod $method, ?string $variable): array
    {
        $assigned = [];
        $assignments = (new NodeFinder())->find(
            $method->stmts ?? [],
            static fn(Node $node): bool => $node instanceof Assign || $node instanceof Node\Expr\AssignOp\Coalesce,
        );
        foreach ($assignments as $assignment) {
            $target = $assignment instanceof Assign || $assignment instanceof Node\Expr\AssignOp\Coalesce
                ? $assignment->var
                : null;
            if ($target instanceof PropertyFetch
                && $target->name instanceof Identifier
                && $target->var instanceof Variable
                && ($variable === null ? $target->var->name !== 'this' : $target->var->name === $variable)
            ) {
                $assigned[$target->name->name] = true;
            }
        }

        return $assigned;
    }

    private static function getClass(Codebase $codebase, ClassLikeStorage $storage, ?CodeLocation $location): ?ClassLike
    {
        if ($location === null) {
            return null;
        }

        $name = $storage->name;
        $separator = \strrpos($name, '\\');
        $short_name = \strtolower($separator === false ? $name : \substr($name, $separator + 1));

        $statements = $codebase->getStatementsForFile($location->file_path);
        foreach ((new NodeFinder())->findInstanceOf($statements, ClassLike::class) as $class) {
            if ($class->name?->toLowerString() === $short_name) {
                return $class;
            }
        }

        return null;
    }
}
