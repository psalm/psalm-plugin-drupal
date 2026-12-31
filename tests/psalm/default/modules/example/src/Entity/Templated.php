<?php

declare(strict_types=1);

namespace Drupal\example\Entity;

use Drupal\Core\Entity\ContentEntityBase;

/**
 * Declares an id() of a class template
 *
 * @template T of int|string
 *
 * @ContentEntityType(
 *   id = "templated",
 *   label = @Translation("Templated"),
 * )
 */
class Templated extends ContentEntityBase
{
    /** @return T */
    public function id(): int|string
    {
        /** @var T */
        return parent::id();
    }
}
