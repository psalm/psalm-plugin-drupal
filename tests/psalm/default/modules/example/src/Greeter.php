<?php

declare(strict_types=1);

namespace Drupal\example;

/** Only Drupal's autoloader finds this class: the plugin has to know where modules are. */
final class Greeter
{
    public function greet(): string
    {
        return 'Hello';
    }
}
