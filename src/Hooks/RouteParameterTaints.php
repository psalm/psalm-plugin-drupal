<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use Override;
use PhpParser\Node\Expr\Variable;
use Psalm\DrupalPlugin\Project;
use Psalm\Plugin\EventHandler\AddTaintsInterface;
use Psalm\Plugin\EventHandler\Event\AddRemoveTaintsEvent;

use function is_string;

/**
 * The argument `$name` of a controller for the path `/hello/{name}` is text of the URL.
 */
final class RouteParameterTaints implements AddTaintsInterface
{
    /** @var array<string, array<string, true>> */
    private static array $parameters = [];

    public static function configure(Project $project): void
    {
        self::$parameters = $project->getRouteParameters();
    }

    #[Override]
    public static function addTaints(AddRemoveTaintsEvent $event): int
    {
        $variable = $event->getExpr();
        $method = $event->getContext()->calling_method_id;
        if ($method === null
            || !$variable instanceof Variable
            || !is_string($variable->name)
            || !isset(self::$parameters[$method][$variable->name])
        ) {
            return 0;
        }

        // An entity or a number that the declaration of the parameter asks for carries no text of the visitor
        $type = $event->getContext()->vars_in_scope['$' . $variable->name] ?? null;
        if ($type === null || (!$type->hasString() && !$type->hasMixed())) {
            return 0;
        }

        return $event->getCodebase()->getInputTaints();
    }
}
