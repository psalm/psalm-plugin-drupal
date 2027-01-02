<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use Psalm\Plugin\EventHandler\Event\AddRemoveTaintsEvent;
use Psalm\Plugin\EventHandler\RemoveTaintsInterface;

/**
 * A helper returns no input if its argument cannot hold any, such as a literal. All calls share the flow of the stub,
 * so without this hook the input of another caller comes back. An annotation in the stub loses real input:
 * `@psalm-taint-specialize` that of `Html::getClass(...)` given as a callable, even if other code calls the method,
 * and a conditional `@psalm-taint-escape` of `getClass()`, whose parameter is `mixed`, that of an argument whose
 * docblock type is wrong.
 *
 * @todo-by https://github.com/vimeo/psalm/issues/19051 check if `@psalm-taint-specialize` in the stub can replace this class
 */
final class HelperTaints implements RemoveTaintsInterface
{
    /** Not those of a subclass: the helpers call each other through `static::`, so an override can bring input in */
    private const HELPERS = [
        'drupal\component\utility\html::getclass' => true,
        'drupal\component\utility\html::getid' => true,
        'drupal\component\utility\html::getuniqueid' => true,
        'drupal\component\utility\xss::filter' => true,
        'drupal\component\utility\xss::filteradmin' => true,
        'drupal\component\utility\urlhelper::filterbadprotocol' => true,
    ];

    #[\Override]
    public static function removeTaints(AddRemoveTaintsEvent $event): int
    {
        $call = $event->getExpr();
        if (!$call instanceof StaticCall
            || !$call->class instanceof Name
            || !$call->name instanceof Identifier
            || $call->isFirstClassCallable()
        ) {
            return 0;
        }

        /** @var string $class */
        $class = $call->class->getAttribute('resolvedName');
        $argument = $call->getArgs()[0] ?? null;
        if (!isset(self::HELPERS[\strtolower($class . '::' . $call->name->name)])
            || $argument === null
            || $argument->unpack
            || $argument->name !== null
        ) {
            return 0;
        }

        // Psalm knows the real flows of a helper whose body it analyzes, such as through the cache of `Html`
        $codebase = $event->getCodebase();
        $classes = $codebase->classlike_storage_provider;
        if (!$classes->has($class) || !$classes->get($class)->stubbed) {
            return 0;
        }

        $type = $event->getStatementsSource()->getNodeTypeProvider()->getType($argument->value);
        $input = $codebase->getInputTaints();
        $removed = $type?->getTaintsToRemove($input) ?? 0;

        // All or nothing: no string can hold a NoSQL query, so each call would get its own node, and Psalm would print
        // other paths. $removed can have more than $input: the kind of encoded input.
        return ($removed & $input) === $input ? $removed : 0;
    }
}
