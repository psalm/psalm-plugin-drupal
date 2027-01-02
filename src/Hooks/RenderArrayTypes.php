<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\Type;
use Psalm\Type\Atomic\TArray;
use Psalm\Type\Union;

/**
 * What the methods of core that read or build a render array return: `Element::children()`, `parent::form()`.
 *
 * Only for a call that runs the code of core. A stub would also give the type to each method that overrides these, but
 * an override of actionsElement() may return NULL: buildForm() of core skips an empty result.
 */
final class RenderArrayTypes implements MethodReturnTypeProviderInterface
{
    private const ELEMENT = 'Drupal\Core\Render\Element';
    private const FORM = 'Drupal\Core\Entity\EntityForm';
    private const CONTENT_FORM = 'Drupal\Core\Entity\ContentEntityForm';

    #[\Override]
    public static function getClassLikeNames(): array
    {
        return [self::ELEMENT, self::FORM, self::CONTENT_FORM];
    }

    #[\Override]
    public static function getMethodReturnType(MethodReturnTypeProviderEvent $event): ?Union
    {
        $call = $event->getStmt();
        if (!$call instanceof StaticCall
            || !$call->class instanceof Name
            || $call->class->toLowerString() === 'static'
        ) {
            return null;
        }

        return match ($event->getFqClasslikeName() . '::' . $event->getMethodNameLowercase()) {
            // PHP turns a numeric key into an int
            self::ELEMENT . '::children',
            self::ELEMENT . '::getvisiblechildren' => Type::getList(Type::getArrayKey()),
            // Not a list, as array_filter() keeps the offsets. It asks static::property(), which a subclass can override.
            self::ELEMENT . '::properties' => $event->getCalledFqClasslikeName() === null
                ? new Union([new TArray([Type::getInt(), Type::getString()])])
                : null,
            self::FORM . '::form',
            self::FORM . '::actionselement',
            self::CONTENT_FORM . '::form' => Type::getArray(),
            default => null,
        };
    }
}
