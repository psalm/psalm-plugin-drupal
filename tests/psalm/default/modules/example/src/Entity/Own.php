<?php

declare(strict_types=1);

namespace Drupal\example\Entity;

use Drupal\Core\Entity\ContentEntityBase;

/**
 * An entity type with a storage that makes its queries itself
 *
 * @ContentEntityType(
 *   id = "example_own",
 *   label = @Translation("Own"),
 *   handlers = {
 *     "storage" = "Drupal\example\OwnStorage",
 *   },
 *   entity_keys = {
 *     "id" = "id",
 *   },
 * )
 */
class Own extends ContentEntityBase {}
