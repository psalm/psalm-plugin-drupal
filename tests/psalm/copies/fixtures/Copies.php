<?php // Of two copies of a module, the one that Drupal uses counts

declare(strict_types=1);

namespace Copies;

use function Psalm\Testing\assertType;

function services(): void
{
    // modules/contrib replaces core/modules
    assertType('\Drupal\contributed\Greeter', \Drupal::service('contributed.greeter'));
    assertType('string', \Drupal::service('contributed.greeter')->greet());

    // In modules, the last path wins: custom/ after contrib/
    assertType('\Drupal\patched\Greeter', \Drupal::service('patched.greeter'));
    assertType('string', \Drupal::service('patched.greeter')->greet());

    // Drupal searches neither packages/ nor modules/.disabled/, so their copies do not replace the one of core
    assertType('\Drupal\stray\Greeter', \Drupal::service('stray.greeter'));

    // modules/ replaces a profile, although profiles/ is searched later. The class is that of another module.
    assertType('\Drupal\contributed\Greeter', \Drupal::service('profiled.greeter'));

    // sites/default replaces modules/
    assertType('\Drupal\patched\Greeter', \Drupal::service('sited.greeter'));
}
