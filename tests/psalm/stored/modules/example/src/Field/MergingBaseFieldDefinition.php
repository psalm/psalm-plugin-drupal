<?php

declare(strict_types=1);

namespace Drupal\example\Field;

use Drupal\Core\Field\BaseFieldDefinition;

/** Its setter adds to the constraints, unlike that of core */
final class MergingBaseFieldDefinition extends BaseFieldDefinition
{
    #[\Override]
    public function setPropertyConstraints($name, array $constraints): static
    {
        return $this->addPropertyConstraints($name, $constraints);
    }
}
