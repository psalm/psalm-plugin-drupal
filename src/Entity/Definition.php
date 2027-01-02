<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Entity;

/**
 * The definition of a field, or of a property of a field item
 *
 * @psalm-immutable
 */
final class Definition
{
    /** The properties that a restriction of the whole field is about */
    public const MAIN_PROPERTIES = ['value', 'target_id'];

    /**
     * @param string $type the id of a field type or of a data type
     * @param string|null $target the id of the entity type that a reference leads to
     * @param bool $has_class whether a class computes the value, which can then have any type
     * @param list<string> $restricted the properties that hold no free text: a machine name, or what a constraint checks
     */
    public function __construct(
        public readonly string $type,
        public readonly ?string $target = null,
        public readonly bool $has_class = false,
        public readonly array $restricted = [],
    ) {}
}
