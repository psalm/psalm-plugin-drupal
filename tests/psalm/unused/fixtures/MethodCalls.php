<?php // A service provider can add a method call to the definition of a service

declare(strict_types=1);

namespace Drupal\example\MethodCalls;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\ServiceModifierInterface;
use Symfony\Component\DependencyInjection\Definition;

final class Altered
{
    public function setByChain(): void {}

    public function setByVariable(): void {}

    /** Only called on the definition of another service */
    public function setElsewhere(): void {} // error: PossiblyUnusedMethod "Altered::setElsewhere"

    /** The variable held the definition before */
    public function setOnNew(): void {} // error: PossiblyUnusedMethod "Altered::setOnNew"

    public function setInLoop(): void {} // error: PossiblyUnusedMethod "Altered::setInLoop"

    public function setOnUnpacked(): void {} // error: PossiblyUnusedMethod "Altered::setOnUnpacked"

    /** A variable of the same name in another function */
    public function setInFunction(): void {} // error: PossiblyUnusedMethod "Altered::setInFunction"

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

        $definition = $container->getDefinition('example.altered');
        $definition->setPublic(true);
        $definition = new Definition();
        $definition->addMethodCall('setOnNew');

        $definition = $container->getDefinition('example.altered');
        $definition->setPublic(true);
        foreach ($container->getDefinitions() as $definition) {
            $definition->addMethodCall('setInLoop');
        }

        $definition = $container->getDefinition('example.altered');
        $definition->setPublic(true);
        [$definition] = [new Definition()];
        $definition->addMethodCall('setOnUnpacked');
    }
}

function get_definition(ContainerBuilder $container): Definition
{
    $definition = $container->getDefinition('example.altered');

    return $definition;
}

function alter_definition(Definition $definition): void
{
    $definition->addMethodCall('setInFunction');
}
