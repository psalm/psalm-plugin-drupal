<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Entity;

use Psalm\Codebase;
use Psalm\DrupalPlugin\Project;

/**
 * The entity types and field types of core and of the modules, from their PHP files and from configuration files
 */
final class EntityTypes
{
    private const ACCESS_HANDLER = 'Drupal\Core\Entity\EntityAccessControlHandler';

    /** The handlers that core gives a type which does not write them */
    private const CONTENT_HANDLERS = [
        'access' => self::ACCESS_HANDLER,
        'storage' => 'Drupal\Core\Entity\Sql\SqlContentEntityStorage',
        'view_builder' => 'Drupal\Core\Entity\EntityViewBuilder',
    ];
    private const CONFIG_HANDLERS = [
        'access' => self::ACCESS_HANDLER,
        'storage' => 'Drupal\Core\Config\Entity\ConfigEntityStorage',
    ];

    private const LIST_CLASS = 'Drupal\Core\Field\FieldItemList';

    /** The fields that ContentEntityBase and the traits for owners and published entities define for an entity key */
    private const KEYS = [
        'id' => 'integer',
        'uuid' => 'uuid',
        'revision' => 'integer',
        'langcode' => 'language',
        'published' => 'boolean',
    ];

    /** @var array<string, EntityType|null> class in lower case => entity type */
    private array $by_class = [];

    /**
     * @param array<string, EntityType> $types by id
     * @param array<string, FieldType> $field_types by id
     * @param array<string, array<string, Definition>> $properties class of an item in lower case => its properties
     */
    private function __construct(
        public readonly array $types,
        public readonly array $field_types,
        private readonly array $properties,
    ) {}

    public static function read(Project $project): self
    {
        $field_types = [];
        $properties = [];
        $parents = [];
        foreach ($project->getClassFiles('Plugin/Field/FieldType') as $path) {
            $file = DefinitionFile::read($path);
            if ($file === null) {
                continue;
            }

            $class = \strtolower($file->name);
            $parents[$class] = \strtolower($file->getParent() ?? '');
            $properties[$class] = $file->getCreated('DataDefinition') + $file->getCreated('DataReferenceDefinition');
            $id = $file->get('FieldType', 'id');
            if ($id !== null) {
                $field_types[$id] = new FieldType(
                    $file->name,
                    $file->get('FieldType', 'list_class') ?? self::LIST_CLASS,
                );
            }
        }

        foreach ($properties as $class => $own) {
            for ($parent = $parents[$class]; isset($properties[$parent]); $parent = $parents[$parent]) {
                $own += $properties[$parent];
                if ($parents[$parent] === $parent) {
                    break;
                }
            }

            $properties[$class] = $own;
        }

        $configured = $project->getConfiguredFields();
        $types = [];
        foreach ($project->getClassFiles('Entity') as $path) {
            $file = DefinitionFile::read($path);
            $type = $file === null ? null : self::readType($file, $configured);
            if ($type !== null) {
                $types[$type->id] = $type;
            }
        }

        return new self($types, $field_types, $properties);
    }

    /**
     * The entity type of a class, of a subclass of it, or of an interface that only this type implements
     */
    public function getByClass(Codebase $codebase, string $class): ?EntityType
    {
        $key = \strtolower($class);
        if (\array_key_exists($key, $this->by_class)) {
            return $this->by_class[$key];
        }

        $found = [];
        foreach ($this->types as $type) {
            if (\strtolower($type->class) === $key) {
                return $this->by_class[$key] = $type;
            }

            if ($codebase->classOrInterfaceExists($type->class)
                && ($codebase->interfaceExists($class)
                    ? $codebase->classImplements($type->class, $class)
                    : $codebase->classExists($class) && $codebase->classExtends($class, $type->class))
            ) {
                $found[] = $type;
            }
        }

        return $this->by_class[$key] = \count($found) === 1 ? $found[0] : null;
    }

    /**
     * @return array<string, Definition>|null null for a class that is no field item of core or of a module
     */
    public function getProperties(string $item_class): ?array
    {
        return $this->properties[\strtolower($item_class)] ?? null;
    }

    /**
     * @return list<string> the classes that Psalm has to know, because the plugin names them
     */
    public function getClasses(): array
    {
        $classes = [];
        foreach ($this->types as $type) {
            foreach ([$type->class, ...\array_values($type->handlers), ...\array_values($type->forms)] as $class) {
                $classes[$class] = $class;
            }
        }

        foreach ($this->field_types as $type) {
            $classes[$type->class] = $type->class;
            $classes[$type->list_class] = $type->list_class;
        }

        return \array_values($classes);
    }

    /**
     * @param array<string, array<string, Definition>> $configured
     */
    private static function readType(DefinitionFile $file, array $configured): ?EntityType
    {
        $is_content = $file->has('ContentEntityType');
        $definition = $is_content ? 'ContentEntityType' : 'ConfigEntityType';
        $id = $file->get($definition, 'id');
        if ($id === null) {
            return null;
        }

        // A written handler that cannot be read is null, which keeps the default away. If the array cannot be read
        // in full, any handler may be written in it, so the type gets none.
        $written = $file->getItems($definition, 'handlers');
        $handlers = $written === null ? [] : $written + ($is_content ? self::CONTENT_HANDLERS : self::CONFIG_HANDLERS);
        $forms = $written === null ? [] : $file->getItems($definition, 'handlers', 'form') ?? [];

        $fields = $is_content ? \array_replace(
            $configured[$id] ?? [],
            self::readKeys($file),
            $file->getCreated('BaseFieldDefinition'),
        ) : null;
        // These name an entity or a bundle, whatever the definition of the field says
        foreach (['id', 'bundle'] as $key) {
            $name = $file->get($definition, 'entity_keys', $key) ?? '';
            $field = $fields[$name] ?? null;
            if ($field !== null) {
                $restricted = [...$field->restricted, ...Definition::MAIN_PROPERTIES];
                $fields[$name] = new Definition($field->type, $field->target, $field->has_class, $restricted);
            }
        }

        return new EntityType(
            $id,
            $file->name,
            $file->getInterfaces(),
            \array_filter($handlers, \is_string(...)),
            \array_filter($forms, \is_string(...)),
            $fields,
        );
    }

    /**
     * @return array<string, Definition>
     */
    private static function readKeys(DefinitionFile $file): array
    {
        $fields = [];
        foreach (self::KEYS as $key => $type) {
            $name = $file->get('ContentEntityType', 'entity_keys', $key);
            if ($name !== null && $name !== '') {
                $fields[$name] = new Definition($type);
            }
        }

        $owner = $file->get('ContentEntityType', 'entity_keys', 'owner');
        if ($owner !== null && $owner !== '') {
            $fields[$owner] = new Definition('entity_reference', 'user');
        }

        $bundle = $file->get('ContentEntityType', 'entity_keys', 'bundle');
        if ($bundle !== null && $bundle !== '') {
            $target = $file->get('ContentEntityType', 'bundle_entity_type');
            $fields[$bundle] = $target === null
                ? new Definition('string')
                : new Definition('entity_reference', $target);
        }

        return $fields;
    }
}
