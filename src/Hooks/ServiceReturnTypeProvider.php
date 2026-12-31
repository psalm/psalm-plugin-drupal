<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use Psalm\CodeLocation;
use Psalm\DrupalPlugin\Issues\DeprecatedService;
use Psalm\DrupalPlugin\Project;
use Psalm\IssueBuffer;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Union;

/**
 * `\Drupal::service('renderer')` and `$container->get('renderer')` return the class that *.services.yml gives the id.
 */
final class ServiceReturnTypeProvider implements MethodReturnTypeProviderInterface
{
    private static ?Project $project = null;

    public static function configure(Project $project): void
    {
        self::$project = $project;
    }

    #[\Override]
    public static function getClassLikeNames(): array
    {
        return [
            'Drupal',
            'Psr\Container\ContainerInterface',
            'Symfony\Component\DependencyInjection\ContainerInterface',
            'Drupal\Component\DependencyInjection\ContainerInterface',
        ];
    }

    #[\Override]
    public static function getMethodReturnType(MethodReturnTypeProviderEvent $event): ?Union
    {
        $method = $event->getMethodNameLowercase();
        // Not the first argument of the call, which named arguments can reorder
        $argument = $event->getStmt()->getArg('id', 0);
        if (($method !== 'get' && $method !== 'service') || $argument === null) {
            return null;
        }

        $source = $event->getSource();
        $id = $source->getNodeTypeProvider()->getType($argument->value);
        if ($id === null || !$id->isSingleStringLiteral()) {
            return null;
        }

        $name = $id->getSingleStringLiteral()->value;
        // Before the class is looked up, as a deprecated service can have a class that is unknown
        $deprecation = self::$project?->getServiceDeprecation($name);
        if ($deprecation !== null) {
            IssueBuffer::maybeAdd(
                new DeprecatedService($deprecation, new CodeLocation($source, $argument->value)),
                $source->getSuppressedIssues(),
            );
        }

        // The second argument of get() can ask for null instead of an exception
        $class = \count($event->getCallArgs()) === 1 ? self::$project?->getServiceClass($name) : null;
        if ($class === null || !$source->getCodebase()->classOrInterfaceExists($class)) {
            return null;
        }

        return new Union([new TNamedObject($class)]);
    }
}
