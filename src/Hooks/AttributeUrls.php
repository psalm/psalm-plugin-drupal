<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use Psalm\CodeLocation;
use Psalm\Plugin\EventHandler\AfterMethodCallAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterMethodCallAnalysisEvent;
use Psalm\Type;
use Psalm\Type\TaintKind;

/**
 * The URLs of an Attribute that can run code. A conditional `@psalm-taint-sink` in the stub cannot do this: it takes
 * both branches for a name that is not literal, and it cannot ignore case. Psalm calls offsetSet() for `$a[$k] = $v`.
 */
final class AttributeUrls implements AfterMethodCallAnalysisInterface
{
    private const METHODS = ['Drupal\Core\Template\Attribute::offsetset', 'Drupal\Core\Template\Attribute::setattribute'];
    private const NAMES = ['href', 'xlink:href', 'src', 'action', 'formaction'];

    #[\Override]
    public static function afterMethodCallAnalysis(AfterMethodCallAnalysisEvent $event): void
    {
        $codebase = $event->getCodebase();
        $source = $event->getStatementsSource();
        if (!\in_array($event->getDeclaringMethodId(), self::METHODS, true) || !$codebase->tracksTaintFlow($source)) {
            return;
        }

        $arguments = [];
        foreach ($event->getExpr()->getArgs() as $position => $argument) {
            // What follows an unpacked argument has no known position
            if ($argument->unpack) {
                return;
            }

            $arguments[$argument->name->name ?? $position] = $argument->value;
        }

        $name = $arguments[0] ?? $arguments['attribute'] ?? $arguments['name'] ?? null;
        $value = $arguments[1] ?? $arguments['value'] ?? null;
        $types = $source->getNodeTypeProvider();
        $name_type = $name === null ? null : $types->getType($name);
        if ($value === null || $name_type?->allStringLiterals() !== true) {
            return;
        }

        foreach ($name_type->getLiteralStrings() as $literal) {
            // HTML ignores whitespace around a name
            if (!\in_array(\strtolower(\trim($literal->value, " \t\n\r\f")), self::NAMES, true)) {
                return;
            }
        }

        // Core drops the keys of an array, so which item decides the scheme is unknown. A template may be an array
        $type = $types->getType($value);
        $may_be_array = $type?->hasTemplate() && !$codebase->isTypeContainedByType($type, Type::getString());
        $nodes = $may_be_array || $type?->hasArray() ? [] : $type->parent_nodes ?? [];
        $sink = $nodes === [] ? null
            : $codebase->addTaintSink('drupal:attribute-url', new CodeLocation($source, $value), TaintKind::INPUT_URL_SCHEME);
        if ($sink !== null) {
            foreach ($nodes as $node) {
                $codebase->addTaintPath($source, $node, $sink);
            }
        }
    }
}
