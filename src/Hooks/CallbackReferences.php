<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use Psalm\CodeLocation;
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
 */
final class CallbackReferences implements AfterExpressionAnalysisInterface
{
    #[\Override]
    public static function afterExpressionAnalysis(AfterExpressionAnalysisEvent $event): ?bool
    {
        $expr = $event->getExpr();
        if ($expr instanceof String_) {
            if (\preg_match('/^\\\\?(Drupal(?:\\\\\w+){2,})$/D', $expr->value, $matches) === 1) {
                self::referenceClass($event, $matches[1]);

                return null;
            }

            $self = $event->getContext()->self;
            if ($self !== null && \preg_match('/^::\w+$/D', $expr->value) === 1) {
                self::referenceCallback($event, $self, \substr($expr->value, 2));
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
            self::referenceCallbacks($event, $type, $expr->items[1]->value->value);
        }

        return null;
    }

    /** `[$object, 'method']`, on each class that the type of the object can be */
    private static function referenceCallbacks(AfterExpressionAnalysisEvent $event, Union $type, string $method): void
    {
        foreach ($type->getAtomicTypes() as $atomic) {
            // get_class($this)
            if ($atomic instanceof TDependentGetClass) {
                self::referenceCallbacks($event, $atomic->as_type, $method);

                continue;
            }

            $class = match (true) {
                $atomic instanceof TNamedObject, $atomic instanceof TLiteralClassString => $atomic->value,
                $atomic instanceof TClassString => $atomic->as_type?->value,
                // Another string is not surely the name of a class
                $atomic instanceof TLiteralString && \preg_match('/^\\\\?Drupal\\\\/', $atomic->value) === 1
                    => \ltrim($atomic->value, '\\'),
                default => null,
            };
            if ($class !== null) {
                self::referenceCallback($event, $class, $method);
            }
        }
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
