<?php // A service provider can add a method call to the definition of a service

declare(strict_types=1);

namespace Drupal\example\MethodCalls;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\ServiceModifierInterface;

final class Altered
{
    public function setByChain(): void {}

    public function setByVariable(): void {}

    /** Only called on the definition of another service */
    public function setElsewhere(): void {} // error: PossiblyUnusedMethod "Altered::setElsewhere"

    /** The ID of the service is not known */
    public function setUnknown(): void {} // error: PossiblyUnusedMethod "Altered::setUnknown"

    public function forgotten(): void {} // error: PossiblyUnusedMethod "Altered::forgotten"
}

final class ExampleServiceProvider implements ServiceModifierInterface
{
    #[\Override]
    public function alter(ContainerBuilder $container): void
    {
        $container->getDefinition('example.altered')->setPublic(true)->addMethodCall('setByChain');

        $definition = $container->getDefinition('example.altered');
        $definition->setPublic(true);
        $definition->addMethodCall('setByVariable')->addMethodCall('missing');

        $definition = $container->getDefinition('example.maker');
        $definition->addMethodCall('setElsewhere');

        foreach ($container->getDefinitions() as $definition) {
            $definition->addMethodCall('setUnknown');
        }
    }
}
