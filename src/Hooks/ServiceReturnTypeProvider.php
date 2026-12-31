<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use Override;
use Psalm\DrupalPlugin\Project;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Union;

use function count;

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

    #[Override]
    public static function getClassLikeNames(): array
    {
        return [
            'Drupal',
            'Psr\Container\ContainerInterface',
            'Symfony\Component\DependencyInjection\ContainerInterface',
            'Drupal\Component\DependencyInjection\ContainerInterface',
        ];
    }

    #[Override]
    public static function getMethodReturnType(MethodReturnTypeProviderEvent $event): ?Union
    {
        $method = $event->getMethodNameLowercase();
        $arguments = $event->getCallArgs();
        // The second argument of get() can ask for null instead of an exception
        if (($method !== 'get' && $method !== 'service') || count($arguments) !== 1) {
            return null;
        }

        $source = $event->getSource();
        $id = $source->getNodeTypeProvider()->getType($arguments[0]->value);
        if ($id === null || !$id->isSingleStringLiteral()) {
            return null;
        }

        $class = self::$project?->getServiceClass($id->getSingleStringLiteral()->value);
        if ($class === null || !$source->getCodebase()->classOrInterfaceExists($class)) {
            return null;
        }

        return new Union([new TNamedObject($class)]);
    }
}
