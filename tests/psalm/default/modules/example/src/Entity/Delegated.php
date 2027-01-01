<?php

declare(strict_types=1);

namespace Drupal\example\Entity;

use Drupal\Core\Config\Entity\ConfigEntityBase;
use Drupal\Core\Entity\Attribute\ConfigEntityType;

/** The handlers are no literal array */
#[ConfigEntityType(id: 'example_delegated', handlers: self::HANDLERS)]
class Delegated extends ConfigEntityBase
{
    private const HANDLERS = ['access' => 'Drupal\example\ExampleAccess'];
}
