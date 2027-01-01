<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use Psalm\Codebase;
use Psalm\DrupalPlugin\Entity\Definition;
use Psalm\DrupalPlugin\Entity\EntityTypes;
use Psalm\Plugin\EventHandler\AfterExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterExpressionAnalysisEvent;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\Event\PropertyExistenceProviderEvent;
use Psalm\Plugin\EventHandler\Event\PropertyTypeProviderEvent;
use Psalm\Plugin\EventHandler\Event\PropertyVisibilityProviderEvent;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\Plugin\EventHandler\PropertyExistenceProviderInterface;
use Psalm\Plugin\EventHandler\PropertyTypeProviderInterface;
use Psalm\Plugin\EventHandler\PropertyVisibilityProviderInterface;
use Psalm\StatementsSource;
use Psalm\Type;
use Psalm\Type\Atomic\TGenericObject;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TNull;
use Psalm\Type\Union;

/**
 * `$node->title` and `$node->get('title')` are lists of field items, and `$node->title->value` is a property of the
 * first item. Entities, lists and items answer these with __get(), so there is nothing that Psalm could read.
 */
final class EntityFieldTypes implements
    PropertyExistenceProviderInterface,
    PropertyVisibilityProviderInterface,
    PropertyTypeProviderInterface,
    MethodReturnTypeProviderInterface,
    AfterExpressionAnalysisInterface
{
    private const ENTITY = 'Drupal\Core\Entity\EntityInterface';
    private const ENTITIES = [
        'Drupal\Core\Entity\FieldableEntityInterface',
        'Drupal\Core\Entity\ContentEntityInterface',
        'Drupal\Core\Entity\ContentEntityBase',
        'Drupal\Core\Entity\EditorialContentEntityBase',
        'Drupal\Core\Entity\RevisionableContentEntityBase',
    ];

    private const ITEM = 'Drupal\Core\Field\FieldItemInterface';
    private const LIST = 'Drupal\Core\Field\FieldItemListInterface';
    private const LISTS_AND_ITEMS = [
        self::ITEM,
        self::LIST,
        'Drupal\Core\Field\FieldItemBase',
        'Drupal\Core\Field\FieldItemList',
        'Drupal\Core\Field\EntityReferenceFieldItemListInterface',
        'Drupal\Core\Field\EntityReferenceFieldItemList',
    ];

    private static ?EntityTypes $entity_types = null;

    private static ?Codebase $codebase = null;

    /** @var array<string, true> the classes and interfaces of entities with fields, in lower case */
    private static array $entities = [];

    /** @var array<string, true> these, and the classes and interfaces of lists and items */
    private static array $classes = [];

    public static function configure(EntityTypes $entity_types, Codebase $codebase): void
    {
        self::$codebase = $codebase;
        self::$entity_types = $entity_types;
        self::$entities = [];
        foreach (self::ENTITIES as $class) {
            self::$entities[\strtolower($class)] = true;
        }

        self::$classes = [];
        foreach (self::LISTS_AND_ITEMS as $class) {
            self::$classes[\strtolower($class)] = true;
        }

        foreach ($entity_types->field_types as $type) {
            self::$classes[\strtolower($type->class)] = true;
            self::$classes[\strtolower($type->list_class)] = true;
        }

        foreach ($entity_types->types as $type) {
            if ($type->fields === null) {
                continue;
            }

            self::$entities[\strtolower($type->class)] = true;
            foreach ($type->interfaces as $interface) {
                // An entity can also implement an interface that has nothing to do with entities
                if (\str_starts_with($interface, 'Drupal\\')) {
                    self::$entities[\strtolower($interface)] = true;
                }
            }
        }

        self::$classes += self::$entities;
    }

    /**
     * Whether the class or interface is of an entity with fields, of a list of field items or of a field item
     */
    public static function hasMagicFields(string $class): bool
    {
        return isset(self::$classes[\strtolower($class)]);
    }

    #[\Override]
    public static function getClassLikeNames(): array
    {
        return \array_keys(self::$classes);
    }

    #[\Override]
    public static function doesPropertyExist(PropertyExistenceProviderEvent $event): ?bool
    {
        // Psalm looks for the declaration of a property that exists when code writes to it, and also after it asked
        // without a source, and it crashes without one. __set() is enough for a write.
        // @todo-by https://github.com/vimeo/psalm/pull/19042 remove the isReadMode() and getSource() conditions, isPropertyVisible() and PropertyVisibilityProviderInterface once a Psalm release has it and https://github.com/vimeo/psalm/pull/19036
        // getPropertyType() still answers for reads only.
        return $event->isReadMode()
            && $event->getSource() !== null
            && self::isMagic($event->getFqClasslikeName(), $event->getPropertyName())
                ? true
                : null;
    }

    #[\Override]
    public static function isPropertyVisible(PropertyVisibilityProviderEvent $event): ?bool
    {
        return $event->isReadMode() && self::isMagic($event->getFqClasslikeName(), $event->getPropertyName())
            ? true
            : null;
    }

    #[\Override]
    public static function getPropertyType(PropertyTypeProviderEvent $event): ?Union
    {
        $class = $event->getFqClasslikeName();
        $name = $event->getPropertyName();
        if (!$event->isReadMode() || !self::isMagic($class, $name)) {
            return null;
        }

        return isset(self::$entities[\strtolower($class)])
            ? self::getFieldType($class, $name) ?? Type::getMixed()
            : self::getItemPropertyType($class, $name);
    }

    #[\Override]
    public static function getMethodReturnType(MethodReturnTypeProviderEvent $event): ?Union
    {
        $argument = $event->getCallArgs()[0]->value ?? null;
        $class = $event->getCalledFqClasslikeName() ?? $event->getFqClasslikeName();
        if ($event->getMethodNameLowercase() !== 'get'
            || $argument === null
            || !isset(self::$entities[\strtolower($event->getFqClasslikeName())])
        ) {
            return null;
        }

        $name = $event->getSource()->getNodeTypeProvider()->getType($argument);

        return $name !== null && $name->isSingleStringLiteral()
            ? self::getFieldType($class, $name->getSingleStringLiteral()->value)
            : null;
    }

    /**
     * What the class of a list or an item does not tell: the class of the items, and the entity that a field refers to
     */
    #[\Override]
    public static function afterExpressionAnalysis(AfterExpressionAnalysisEvent $event): ?bool
    {
        $fetch = $event->getExpr();
        if (!$fetch instanceof PropertyFetch || !$fetch->name instanceof Identifier) {
            return null;
        }

        $source = $event->getStatementsSource();
        $types = $source->getNodeTypeProvider();
        $old = $types->getType($fetch);
        $list = $types->getType($fetch->var);
        if ($old === null || $list === null || !$list->isSingleAtomic()) {
            return null;
        }

        $list = $list->getSingleAtomic();
        if (!$list instanceof TNamedObject) {
            return null;
        }

        $name = $fetch->name->name;
        $new = null;
        if ($name === 'entity') {
            $target = self::getField($source, $fetch->var)?->target;
            $class = $target === null ? null : self::$entity_types->types[$target]->class ?? null;
            if ($class !== null && $event->getCodebase()->classOrInterfaceExists($class)) {
                $new = new Union([new TNamedObject($class), new TNull()]);
            }
        } elseif ($list instanceof TGenericObject
            && isset($list->type_params[0])
            && self::isMagic($list->value, $name)
            && !isset(self::$entities[\strtolower($list->value)])
        ) {
            foreach ($list->type_params[0]->getAtomicTypes() as $item) {
                if ($item instanceof TNamedObject && $item->value !== self::ITEM) {
                    $new = self::getItemPropertyType($item->value, $name);
                }
            }
        }

        if ($new !== null) {
            $types->setType($fetch, $new->setParentNodes($old->parent_nodes));
        }

        return null;
    }

    /**
     * The definition of the field that an expression reads: `$node->uid` or `$node->get('uid')`
     */
    private static function getField(StatementsSource $source, Expr $expr): ?Definition
    {
        $name = null;
        if ($expr instanceof PropertyFetch && $expr->name instanceof Identifier) {
            $name = $expr->name->name;
        } elseif ($expr instanceof MethodCall
            && $expr->name instanceof Identifier
            && \strtolower($expr->name->name) === 'get'
            && !$expr->isFirstClassCallable()
        ) {
            $argument = $expr->getArgs()[0]->value ?? null;
            $name = $argument instanceof String_ ? $argument->value : null;
        }

        if ($name === null || (!$expr instanceof PropertyFetch && !$expr instanceof MethodCall)) {
            return null;
        }

        $type = $source->getNodeTypeProvider()->getType($expr->var);
        $entity = $type !== null && $type->isSingleAtomic() ? $type->getSingleAtomic() : null;

        return $entity instanceof TNamedObject ? self::getDefinition($entity->value, $name) : null;
    }

    private static function getDefinition(string $class, string $name): ?Definition
    {
        return self::$codebase === null
            ? null
            : self::$entity_types?->getByClass(self::$codebase, $class)->fields[$name] ?? null;
    }

    private static function getFieldType(string $class, string $name): ?Union
    {
        $codebase = self::$codebase;
        $definition = self::getDefinition($class, $name);
        $type = $definition === null ? null : self::$entity_types->field_types[$definition->type] ?? null;
        if ($type !== null
            && $codebase !== null
            && $codebase->classOrInterfaceExists($type->class)
            && $codebase->classOrInterfaceExists($type->list_class)
        ) {
            return new Union([new TGenericObject($type->list_class, [new Union([new TNamedObject($type->class)])])]);
        }

        // Drupal adds this prefix to the fields that a site builder creates
        return \str_starts_with($name, 'field_')
            ? new Union([new TGenericObject(self::LIST, [new Union([new TNamedObject(self::ITEM)])])])
            : null;
    }

    private static function getItemPropertyType(string $class, string $name): Union
    {
        $definition = self::$entity_types?->getProperties($class)[$name] ?? null;

        // These two mean the same in each field type for references
        if ($name === 'target_id') {
            return new Union([new Type\Atomic\TInt(), new Type\Atomic\TString(), new TNull()]);
        }

        if ($name === 'entity') {
            return new Union([new TNamedObject(self::ENTITY), new TNull()]);
        }

        if ($definition === null || $definition->has_class) {
            return Type::getMixed();
        }

        // Drupal sets PDO::ATTR_STRINGIFY_FETCHES, so a number of a loaded entity is a string, but a new entity has the
        // value that the code gave it
        return match ($definition->type) {
            'string', 'uri', 'email', 'filter_format' => Type::parseString('string|null'),
            'integer', 'timestamp' => Type::parseString('int|string|null'),
            'float', 'decimal' => Type::parseString('float|int|string|null'),
            'boolean' => Type::parseString('bool|int|string|null'),
            default => Type::getMixed(),
        };
    }

    /**
     * Whether __get() answers for the property, rather than a declaration
     */
    private static function isMagic(string $class, string $name): bool
    {
        $codebase = self::$codebase;
        if ($codebase === null || !$codebase->classOrInterfaceExists($class)) {
            return false;
        }

        $storage = $codebase->classlike_storage_provider->get($class);

        return !isset($storage->declaring_property_ids[$name]) && !isset($storage->pseudo_property_get_types['$' . $name]);
    }
}
