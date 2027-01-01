<?php

declare(strict_types=1);

namespace Drupal\example\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\KeyValueStore\KeyValueContentEntityStorage;

/** The plugin does not read a constant as a key */
#[ContentEntityType(id: 'example_keyed', handlers: [self::STORAGE => KeyValueContentEntityStorage::class])]
class Keyed extends ContentEntityBase
{
    private const STORAGE = 'storage';
}
