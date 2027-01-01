<?php // Extensions behind a symbolic link, as Composer links path repositories, have their real directory

declare(strict_types=1);

namespace LinkedExtensions;

use function Psalm\Testing\assertType;

function services(): void
{
    // modules/example_linked -> ../packages/example_linked, which holds a link into a circle. It comes before the
    // extension of the same name in modules/later, whatever the name of the directory it leads to.
    assertType('\Drupal\example_linked\Greeter', \Drupal::service('example_linked.greeter'));
    assertType('string', \Drupal::service('example_linked.greeter')->greet());

    // modules/smoke -> ../../../smoke, a package outside of the project
    assertType('\Drupal\smoke\Report', \Drupal::service('smoke.report'));
}
