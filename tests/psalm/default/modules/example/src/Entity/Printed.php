<?php

declare(strict_types=1);

namespace Drupal\example\Entity;

use Drupal\Core\Entity\ContentEntityBase;

/**
 * Says that its id() writes output
 *
 * @ContentEntityType(
 *   id = "printed",
 *   label = @Translation("Printed"),
 * )
 */
class Printed extends ContentEntityBase
{
    /** @psalm-capabilities io */
    public function id()
    {
        echo 'id';

        return 1;
    }
}
