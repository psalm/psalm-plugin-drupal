<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Config;

/**
 * A part of a configuration object whose type the schema tells
 */
final readonly class Element
{
    /**
     * @param array<array-key, mixed> $definition with what it inherits from its type
     * @param bool $is_nullable whether a read can give null: the value is null, or it is missing
     */
    public function __construct(
        public ValueType $type,
        public array $definition,
        public bool $is_nullable,
    ) {}
}
