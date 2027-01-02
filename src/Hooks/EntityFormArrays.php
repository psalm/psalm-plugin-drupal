<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\Type;
use Psalm\Type\Union;

/**
 * `parent::form()` and `parent::actionsElement()` of an entity form return an array, which core does not document.
 *
 * Only for a call that runs the code of core. A stub would also give the type to each method that overrides these, but
 * an override of actionsElement() may return NULL: buildForm() of core skips an empty result.
 */
final class EntityFormArrays implements MethodReturnTypeProviderInterface
{
    /** Class => its own methods that return an array */
    private const METHODS = [
        'Drupal\Core\Entity\EntityForm' => ['form' => true, 'actionselement' => true],
        'Drupal\Core\Entity\ContentEntityForm' => ['form' => true],
    ];

    #[\Override]
    public static function getClassLikeNames(): array
    {
        return \array_keys(self::METHODS);
    }

    #[\Override]
    public static function getMethodReturnType(MethodReturnTypeProviderEvent $event): ?Union
    {
        $call = $event->getStmt();
        if (!$call instanceof StaticCall
            || !$call->class instanceof Name
            || $call->class->toLowerString() === 'static'
            || !isset(self::METHODS[$event->getFqClasslikeName()][$event->getMethodNameLowercase()])
        ) {
            return null;
        }

        return Type::getArray();
    }
}
