<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Entity;

/**
 * @psalm-immutable
 */
final class FieldType
{
    /**
     * @param string $class the class of an item
     * @param string $list_class the class of the list of items, which is the value of the field
     */
    public function __construct(
        public readonly string $class,
        public readonly string $list_class,
    ) {
    }
}
