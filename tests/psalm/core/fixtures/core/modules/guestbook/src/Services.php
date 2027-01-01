<?php // The YAML files of core count when a module of core is analyzed

declare(strict_types=1);

namespace Drupal\guestbook;

/** In the YAML file of its own module */
final class Breadcrumb
{
    public function __construct()
    {
    }

    public function forgotten(): void // error: PossiblyUnusedMethod "Breadcrumb::forgotten"
    {
    }
}

/** In that of another module of core, which is not analyzed */
final class Counter
{
}

/** In core.services.yml */
final class Logger
{
}

final class Forgotten // error: UnusedClass "Forgotten is never used"
{
}
