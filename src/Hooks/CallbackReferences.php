<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use Psalm\Codebase;
use Psalm\CodeLocation;
use Psalm\DrupalPlugin\Project;
use Psalm\Plugin\EventHandler\AfterExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterExpressionAnalysisEvent;
use Psalm\Type\Atomic\TClassString;
use Psalm\Type\Atomic\TDependentGetClass;
use Psalm\Type\Atomic\TLiteralClassString;
use Psalm\Type\Atomic\TLiteralString;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Union;

/**
 * Forms and render arrays name methods that Drupal calls later: `'#submit' => ['::save']`, a method of the form, and
 * `'#process' => [[static::class, 'processFoo']]`. Psalm only sees an array of strings, so the method looks unused.
 * The same for `'service.id:method'` and `static::class . ':method'`, which Drupal's class resolver creates.
 */
final class CallbackReferences implements AfterExpressionAnalysisInterface
{
    /** A class of Drupal as a string */
    private const CLASS_NAME = '/^\\\\?(Drupal(?:\\\\\w+){2,})$/D';

    private static ?Project $project = null;

    public static function configure(Project $project): void
    {
        self::$project = $project;
    }

    #[\Override]
    public static function afterExpressionAnalysis(AfterExpressionAnalysisEvent $event): ?bool
    {
        $expr = $event->getExpr();
        if ($expr instanceof String_) {
            if (\preg_match(self::CLASS_NAME, $expr->value, $matches) === 1) {
                self::referenceClass($event, $matches[1]);

                return null;
            }

            if (\preg_match('/^([\w.\\\\-]+):(\w+)$/D', $expr->value, $matches) === 1) {
                $class = \preg_match(self::CLASS_NAME, $matches[1], $parts) === 1 ? $parts[1] : null;
                self::referenceDefinition($event, $matches[1], $matches[2], $class);

                return null;
            }

            $self = $event->getContext()->self;
            if ($self !== null && \preg_match('/^::\w+$/D', $expr->value) === 1) {
                self::referenceCallback($event, $self, \substr($expr->value, 2));
            }

            return null;
        }

        // static::class . ':method'
        if ($expr instanceof Concat
            && $expr->right instanceof String_
            && \preg_match('/^:\w+$/D', $expr->right->value) === 1
        ) {
            $type = $event->getStatementsSource()->getNodeTypeProvider()->getType($expr->left);
            if ($type !== null) {
                $method = \substr($expr->right->value, 1);
                // An object in a concatenation is not the name of its class
                foreach (self::getClasses($type, objects: false) as $class) {
                    // The container only knows an ID as it is, so a leading backslash names no service
                    self::referenceDefinition($event, $class, $method, \ltrim($class, '\\'));
                }
            }

            return null;
        }

        if (!$expr instanceof Array_
            || \count($expr->items) !== 2
            || $expr->items[0]->key !== null
            || !$expr->items[1]->value instanceof String_
        ) {
            return null;
        }

        // PHP can only call `[$object, 'method']` with the keys 0 and 1. A constant can be 1.
        $key = $expr->items[1]->key;
        if (($key instanceof String_ || $key instanceof Int_) && (string) $key->value !== '1') {
            return null;
        }

        $type = $event->getStatementsSource()->getNodeTypeProvider()->getType($expr->items[0]->value);
        if ($type !== null) {
            // `[$object, 'method']`, on each class that the type of the object can be
            foreach (self::getClasses($type) as $class) {
                self::referenceCallback($event, \ltrim($class, '\\'), $expr->items[1]->value->value);
            }
        }

        return null;
    }

    /**
     * The classes that a type names, as an object or as the name of a class
     *
     * @param bool $objects whether an object names its class
     * @return \Generator<int, string, mixed, void>
     */
    private static function getClasses(Union $type, bool $objects = true): \Generator
    {
        foreach ($type->getAtomicTypes() as $atomic) {
            // get_class($this)
            if ($atomic instanceof TDependentGetClass) {
                yield from self::getClasses($atomic->as_type);

                continue;
            }

            $class = match (true) {
                $atomic instanceof TNamedObject && $objects, $atomic instanceof TLiteralClassString => $atomic->value,
                $atomic instanceof TClassString => $atomic->as_type?->value,
                // Another string is not surely the name of a class
                $atomic instanceof TLiteralString && \preg_match('/^\\\\?Drupal\\\\/', $atomic->value) === 1
                    => $atomic->value,
                default => null,
            };
            if ($class !== null) {
                yield $class;
            }
        }
    }

    /**
     * `'name:method'`, as the class resolver reads it: a service wins over a class
     *
     * @param string|null $class the class that the name is, null if it is not surely one
     */
    private static function referenceDefinition(
        AfterExpressionAnalysisEvent $event,
        string $name,
        string $method,
        ?string $class,
    ): void {
        $service = self::$project?->getServiceClass($name);
        $target = $service ?? $class;
        // The resolver only calls a public method, so nothing is used without one
        if ($target === null || !self::hasPublicMethod($event->getCodebase(), $target, $method)) {
            return;
        }

        if ($service === null) {
            self::referenceClass($event, $target);
        } else {
            // The container creates the service. Its YAML file may not be read, such as one of core.
            self::reference($event, $target, '__construct');
        }

        self::referenceCallback($event, $target, $method);
    }

    /** Unlike Codebase::methodExists(), which also records a use of the class if the method is missing */
    private static function hasPublicMethod(Codebase $codebase, string $class, string $method): bool
    {
        $class = $codebase->classlikes->getUnAliasedName($class);

        return $codebase->classlike_storage_provider->has($class) && UsedByDrupal::isPublic(
            $codebase,
            $codebase->classlike_storage_provider->get($class),
            \strtolower($method),
        );
    }

    /**
     * The name of a class as a string, such as `$form_builder->getForm('Drupal\foo\Form\BarForm')`
     */
    private static function referenceClass(AfterExpressionAnalysisEvent $event, string $class): void
    {
        $codebase = $event->getCodebase();
        if (!$codebase->classOrInterfaceExists($class)) {
            return;
        }

        $location = new CodeLocation($event->getStatementsSource(), $event->getExpr());
        $codebase->addReferenceToClass(\strtolower($class), $location, $event->getContext());
        self::reference($event, $class, '__construct');
        self::reference($event, $class, 'create');
    }

    /** A method that Drupal calls with the arguments that it decides */
    private static function referenceCallback(
        AfterExpressionAnalysisEvent $event,
        string $class,
        string $method,
    ): void {
        self::reference($event, $class, $method);
        $file = $event->getStatementsSource()->getFilePath();
        $referencing = $event->getContext()->calling_method_id ?? $file;
        RequiredParameters::record($event->getCodebase(), $class, $method, $referencing, $file);
    }

    private static function reference(AfterExpressionAnalysisEvent $event, string $class, string $method): void
    {
        $codebase = $event->getCodebase();
        if (\preg_match('/^\w+$/D', $method) === 1 && $codebase->classOrInterfaceExists($class)) {
            $source = $event->getStatementsSource();
            $codebase->methodExists(
                $class . '::' . $method,
                $event->getContext()->calling_method_id,
                new CodeLocation($source, $event->getExpr()),
                $source,
                $source->getFilePath(),
            );
        }
    }
}
