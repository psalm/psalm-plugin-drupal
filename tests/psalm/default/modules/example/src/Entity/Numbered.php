<?php

declare(strict_types=1);

namespace Drupal\example\Entity;

use Drupal\Core\Entity\ContentEntityBase;

/**
 * Declares a narrower id(), and a getKey() that has nothing to do with entity types
 *
 * @ContentEntityType(
 *   id = "numbered",
 *   label = @Translation("Numbered"),
 * )
 */
class Numbered extends ContentEntityBase
{
    public function id(): int
    {
        return (int) parent::id();
    }

    public function getKey(): string
    {
        $this->set('key', 'read');

        return 'key';
    }
}
