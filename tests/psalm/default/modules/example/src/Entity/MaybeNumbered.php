<?php

declare(strict_types=1);

namespace Drupal\example\Entity;

use Drupal\Core\Entity\ContentEntityBase;

/**
 * Declares a narrower id() that may still be null
 *
 * @ContentEntityType(
 *   id = "maybe_numbered",
 *   label = @Translation("MaybeNumbered"),
 * )
 */
class MaybeNumbered extends ContentEntityBase
{
    public function id(): ?int
    {
        $id = parent::id();

        return $id === null ? null : (int) $id;
    }
}
