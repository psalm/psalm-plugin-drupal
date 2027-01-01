<?php

declare(strict_types=1);

namespace Drupal\example\Entity;

use Drupal\Core\Entity\ContentEntityBase;

/**
 * An unquoted key of an array in an annotation is a constant
 *
 * @ContentEntityType(
 *   id = "example_bare_key",
 *   handlers = {
 *     EXAMPLE_STORAGE = "Drupal\Core\Entity\KeyValueStore\KeyValueContentEntityStorage",
 *   },
 * )
 */
class BareKey extends ContentEntityBase {}
