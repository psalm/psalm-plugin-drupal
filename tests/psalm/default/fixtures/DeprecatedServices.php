<?php // Services and aliases that *.services.yml marks as deprecated are reported

declare(strict_types=1);

namespace DeprecatedServices;

use Symfony\Component\DependencyInjection\ContainerInterface;

use function Psalm\Testing\assertType;

function deprecated(ContainerInterface $container, string $id): void
{
    assertType('\Drupal\example\Greeter', \Drupal::service('example.deprecated')); // error: DeprecatedService "The "example.deprecated" service is deprecated in example:1.1.0. Use example.greeter instead."
    $container->get('example.deprecated'); // error: DeprecatedService "The "example.deprecated" service is deprecated in example:1.1.0. Use example.greeter instead."
    $container->get('example.deprecated', ContainerInterface::NULL_ON_INVALID_REFERENCE); // error: DeprecatedService "The "example.deprecated" service is deprecated in example:1.1.0. Use example.greeter instead."
    $container->get(invalidBehavior: ContainerInterface::NULL_ON_INVALID_REFERENCE, id: 'example.deprecated'); // error: DeprecatedService "The "example.deprecated" service is deprecated in example:1.1.0. Use example.greeter instead."
    \Drupal::service('example.deprecated.unknown_class'); // error: DeprecatedService "The "example.deprecated.unknown_class" service is gone."
    \Drupal::service('example.deprecated_alias'); // error: DeprecatedService "The "example.deprecated_alias" alias is deprecated."
    \Drupal::service('example.alias_of_deprecated'); // error: DeprecatedService "The "example.deprecated" service is deprecated in example:1.1.0. Use example.greeter instead."
    \Drupal::service('example.deprecated_alias_of_deprecated'); // error: DeprecatedService "The "example.deprecated_alias_of_deprecated" alias is deprecated."

    // The container only warns for the alias that is asked for and for the service at the end of the chain
    \Drupal::service('example.alias_of_deprecated_alias');
    // `parent` does not inherit `deprecated`, and an empty message deprecates nothing
    \Drupal::service('example.deprecated.child');
    \Drupal::service('example.deprecated.empty');
    // A later file defines it again without `deprecated`
    \Drupal::service('example.redefined');
    \Drupal::service($id);

    /** @psalm-suppress DeprecatedService */
    \Drupal::service('example.deprecated');
}
