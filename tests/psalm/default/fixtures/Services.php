<?php // Services have the class that *.services.yml gives them

declare(strict_types=1);

namespace Services;

use Symfony\Component\DependencyInjection\ContainerInterface;

use function Psalm\Testing\assertType;

function services(ContainerInterface $container, string $id): void
{
    assertType('\Drupal\example\Greeter', \Drupal::service('example.greeter'));
    assertType('\Drupal\example\Greeter', $container->get('example.alias'));
    assertType('\Drupal\example\Greeter', $container->get('example.child'));
    assertType('\Drupal\example\Greeter', $container->get(\Drupal\example\Greeter::class));
    assertType('\Drupal\Core\Render\Renderer', \Drupal::service('renderer'));

    // Unknown to the plugin: Psalm's own answer stays
    assertType('object', \Drupal::service('example.parameter'));
    assertType('object', \Drupal::service('nope'));
    assertType('object', \Drupal::service($id));
    assertType('null|object', $container->get('example.greeter', ContainerInterface::NULL_ON_INVALID_REFERENCE));
}

function procedural(): void
{
    \Drupal::service('example.greeter')->greet();
    \batch_process(...);
    echo \ERROR_REPORTING_HIDE;
}
