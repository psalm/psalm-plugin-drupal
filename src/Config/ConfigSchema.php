<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Config;

use Psalm\DrupalPlugin\Project;

/**
 * The types of configuration in the files of `config/schema`, looked up as Drupal's TypedConfigManager does it
 */
final class ConfigSchema
{
    /** The classes of the basic types, which all others extend */
    private const CLASSES = [
        'Drupal\Core\TypedData\Plugin\DataType\StringData' => ValueType::String,
        'Drupal\Core\TypedData\Plugin\DataType\Uri' => ValueType::String,
        'Drupal\Core\TypedData\Plugin\DataType\Email' => ValueType::String,
        'Drupal\Core\TypedData\Plugin\DataType\IntegerData' => ValueType::Integer,
        'Drupal\Core\TypedData\Plugin\DataType\Timestamp' => ValueType::Integer,
        'Drupal\Core\TypedData\Plugin\DataType\FloatData' => ValueType::Float,
        'Drupal\Core\TypedData\Plugin\DataType\BooleanData' => ValueType::Boolean,
        'Drupal\Core\Config\Schema\Mapping' => ValueType::Mapping,
        'Drupal\Core\Config\Schema\Sequence' => ValueType::Sequence,
    ];

    /** @var array<array-key, array<array-key, mixed>>|null type => definition, as the files have it */
    private ?array $types = null;

    /** @var array<string, array<array-key, mixed>> type => definition, with what it inherits */
    private array $definitions = [];

    public function __construct(private readonly Project $project) {}

    /**
     * What `$config->get($key)` reads from the object with this name. An empty key reads the whole object, and that
     * element has the constraints of the schema in its definition, `FullyValidatable` for example.
     */
    public function find(string $name, string $key): Element|Unknown
    {
        $definition = $this->getDefinition($name);
        $element = self::createElement($definition, false);
        if (!$element instanceof Element) {
            return Unknown::Object;
        }

        // Drupal only insists on a value if the type of the whole object asks for it
        $constraints = Project::getArray($definition, 'constraints') ?? [];
        $is_nullable = !\array_key_exists('FullyValidatable', $constraints);
        foreach ($key === '' ? [] : \explode('.', $key) as $part) {
            $element = $this->getChild($element, $part, $is_nullable);
            if (!$element instanceof Element) {
                return $element;
            }

            $is_nullable = $element->is_nullable;
        }

        return $element;
    }

    /**
     * What the items of a sequence are. A read of one item can find nothing, but this one is there.
     */
    public function getItem(Element $sequence): Element|Unknown
    {
        return $this->createChild(Project::getArray($sequence->definition, 'sequence'), false);
    }

    private function getChild(Element $parent, string $key, bool $is_nullable): Element|Unknown
    {
        if ($parent->type === ValueType::Sequence) {
            // The schema does not tell which keys a sequence has
            return $this->createChild(Project::getArray($parent->definition, 'sequence'), true);
        }

        $mapping = Project::getArray($parent->definition, 'mapping') ?? [];
        if (!\array_key_exists($key, $mapping)) {
            return Unknown::Key;
        }

        $child = Project::getArray($mapping, $key) ?? [];
        $is_required = !isset($child['deprecated']) && ($child['requiredKey'] ?? true) === true;

        return $this->createChild($child, $is_nullable || !$is_required);
    }

    /**
     * @param array<array-key, mixed>|null $definition as the file has it
     */
    private function createChild(?array $definition, bool $is_nullable): Element|Unknown
    {
        $type = Project::getString($definition ?? [], 'type');

        // `block.settings.[%parent.plugin]` depends on the value next to it
        return $definition === null || $type === null || \str_contains($type, ']')
            ? Unknown::Type
            : self::createElement($definition + $this->getDefinition($type), $is_nullable);
    }

    /**
     * @param array<array-key, mixed> $definition with what it inherits
     */
    private static function createElement(array $definition, bool $is_nullable): Element|Unknown
    {
        $type = self::CLASSES[\ltrim(Project::getString($definition, 'class') ?? '', '\\')] ?? null;

        return $type === null
            ? Unknown::Type
            : new Element($type, $definition, $is_nullable || ($definition['nullable'] ?? false) !== false);
    }

    /**
     * @return array<array-key, mixed> empty for an unknown type
     */
    private function getDefinition(string $name): array
    {
        $type = $this->findType($name);
        if ($type === null || isset($this->definitions[$type])) {
            return $this->definitions[$type ?? ''] ?? [];
        }

        $definition = $this->getTypes()[$type] ?? [];
        $base = Project::getString($definition, 'type');
        if ($base !== null) {
            $this->definitions[$type] = []; // The end for a type that extends itself
            $definition = \array_replace_recursive($this->getDefinition($base), $definition);
        }

        return $this->definitions[$type] = $definition;
    }

    /**
     * The type of `views.view.frontpage` is `views.view.frontpage`, else `views.view.*`, `views.*.*` or `views.*`
     */
    private function findType(string $name): ?string
    {
        $types = $this->getTypes();
        while (!isset($types[$name])) {
            $wildcard = (string) \preg_replace('/([^.:]+)([.:*]*)$/', '*$2', $name);
            if ($wildcard === $name) {
                return null;
            }

            $short = (string) \preg_replace('/\.[:.*]*$/', '.*', $wildcard);
            $name = isset($types[$wildcard]) || !isset($types[$short]) ? $wildcard : $short;
        }

        return $name;
    }

    /**
     * @return array<array-key, array<array-key, mixed>>
     */
    private function getTypes(): array
    {
        return $this->types ??= $this->project->getConfigTypes();
    }
}
