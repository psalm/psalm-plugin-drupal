<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Entity;

/**
 * @psalm-immutable
 */
final class EntityType
{
    /**
     * @param list<string> $interfaces the interfaces that the class names itself
     * @param array<string, Definition>|null $fields null for a type without fields, such as configuration
     */
    public function __construct(
        public readonly string $id,
        public readonly string $class,
        public readonly array $interfaces,
        public readonly string $storage,
        public readonly ?array $fields,
    ) {
    }
}
