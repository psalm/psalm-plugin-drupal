<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\Type\Atomic\TLiteralClassString;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Union;

/**
 * `$query->extend('Drupal\Core\Database\Query\PagerSelectExtender')` returns that class, as the stub does for `::class`.
 */
final class ExtenderReturnTypeProvider implements MethodReturnTypeProviderInterface
{
    #[\Override]
    public static function getClassLikeNames(): array
    {
        return [
            'Drupal\Core\Database\Query\ExtendableInterface',
            'Drupal\Core\Database\Query\Select',
            'Drupal\Core\Database\Query\SelectExtender',
        ];
    }

    #[\Override]
    public static function getMethodReturnType(MethodReturnTypeProviderEvent $event): ?Union
    {
        $argument = $event->getStmt()->getArg('extender_name', 0);
        if ($event->getMethodNameLowercase() !== 'extend' || $argument === null) {
            return null;
        }

        $source = $event->getSource();
        $name = $source->getNodeTypeProvider()->getType($argument->value);
        $literal = $name !== null && $name->isSingleStringLiteral() ? $name->getSingleStringLiteral() : null;
        // The stub knows what `::class` gives
        if ($literal === null || $literal instanceof TLiteralClassString) {
            return null;
        }

        $class = \ltrim($literal->value, '\\');
        $codebase = $source->getCodebase();
        if (
            !$codebase->classExists($class)
            || !$codebase->classImplements($class, 'Drupal\Core\Database\Query\ExtendableInterface')
        ) {
            return null;
        }

        return new Union([new TNamedObject($class)]);
    }
}
