<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use Override;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Scalar\String_;
use Psalm\CodeLocation;
use Psalm\Plugin\EventHandler\AfterExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterExpressionAnalysisEvent;
use Psalm\Type\Atomic\TClassString;
use Psalm\Type\Atomic\TLiteralClassString;
use Psalm\Type\Atomic\TNamedObject;

use function count;
use function preg_match;
use function strtolower;
use function substr;

/**
 * Forms and render arrays name methods that Drupal calls later: `'#submit' => ['::save']`, a method of the form, and
 * `'#process' => [[static::class, 'processFoo']]`. Psalm only sees an array of strings, so the method looks unused.
 */
final class CallbackReferences implements AfterExpressionAnalysisInterface
{
    #[Override]
    public static function afterExpressionAnalysis(AfterExpressionAnalysisEvent $event): ?bool
    {
        $expr = $event->getExpr();
        if ($expr instanceof String_) {
            if (preg_match('/^\\\\?(Drupal(?:\\\\\w+){2,})$/D', $expr->value, $matches) === 1) {
                self::referenceClass($event, $matches[1]);

                return null;
            }

            $self = $event->getContext()->self;
            if ($self !== null && preg_match('/^::\w+$/D', $expr->value) === 1) {
                self::reference($event, $self, substr($expr->value, 2));
            }

            return null;
        }

        if (!$expr instanceof Array_
            || count($expr->items) !== 2
            || $expr->items[0]->key !== null
            || !$expr->items[1]->value instanceof String_
        ) {
            return null;
        }

        $type = $event->getStatementsSource()->getNodeTypeProvider()->getType($expr->items[0]->value);
        foreach ($type?->getAtomicTypes() ?? [] as $atomic) {
            $class = match (true) {
                $atomic instanceof TNamedObject, $atomic instanceof TLiteralClassString => $atomic->value,
                $atomic instanceof TClassString => $atomic->as_type?->value,
                default => null,
            };
            if ($class !== null) {
                self::reference($event, $class, $expr->items[1]->value->value);
            }
        }

        return null;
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
        $codebase->addReferenceToClass(strtolower($class), $location, $event->getContext());
        self::reference($event, $class, '__construct');
        self::reference($event, $class, 'create');
    }

    private static function reference(AfterExpressionAnalysisEvent $event, string $class, string $method): void
    {
        $codebase = $event->getCodebase();
        if (preg_match('/^\w+$/D', $method) === 1 && $codebase->classOrInterfaceExists($class)) {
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
