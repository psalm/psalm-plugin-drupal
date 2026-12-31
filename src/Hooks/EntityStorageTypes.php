<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use Psalm\DrupalPlugin\Entity\EntityTypes;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\Type;
use Psalm\Type\Atomic\TArray;
use Psalm\Type\Atomic\TGenericObject;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TNull;
use Psalm\Type\Union;

/**
 * `$entity_type_manager->getStorage('node')` returns the storage of nodes, and that storage loads nodes.
 *
 * Many entity types share a storage class, so the type of the storage carries the class of the entity:
 * `SqlContentEntityStorage<Redirect>`. The class itself has no template parameter.
 */
final class EntityStorageTypes implements MethodReturnTypeProviderInterface
{
    private const MANAGERS = [
        'Drupal\Core\Entity\EntityTypeManagerInterface',
        'Drupal\Core\Entity\EntityTypeManager',
    ];

    /** The classes and interfaces that declare the methods */
    private const STORAGES = [
        'Drupal\Core\Entity\EntityStorageInterface',
        'Drupal\Core\Entity\EntityStorageBase',
        'Drupal\Core\Entity\RevisionableStorageInterface',
        'Drupal\Core\Entity\ContentEntityStorageInterface',
        'Drupal\Core\Entity\ContentEntityStorageBase',
        'Drupal\Core\Entity\Sql\SqlContentEntityStorage',
        'Drupal\Core\Config\Entity\ConfigEntityStorageInterface',
        'Drupal\Core\Config\Entity\ConfigEntityStorage',
    ];

    private static ?EntityTypes $entity_types = null;

    public static function configure(EntityTypes $entity_types): void
    {
        self::$entity_types = $entity_types;
    }

    #[\Override]
    public static function getClassLikeNames(): array
    {
        $classes = [];
        foreach ([...self::MANAGERS, ...self::STORAGES] as $class) {
            $classes[\strtolower($class)] = $class;
        }

        foreach (self::$entity_types->types ?? [] as $type) {
            $classes[\strtolower($type->storage)] = $type->storage;
        }

        return \array_values($classes);
    }

    #[\Override]
    public static function getMethodReturnType(MethodReturnTypeProviderEvent $event): ?Union
    {
        if (\in_array($event->getFqClasslikeName(), self::MANAGERS, true)) {
            return $event->getMethodNameLowercase() === 'getstorage' ? self::getStorage($event) : null;
        }

        $method = $event->getMethodNameLowercase();
        if ($method === 'getquery' || $method === 'getaggregatequery') {
            return self::getQuery($event);
        }

        $is_list = \in_array($method, ['loadmultiple', 'loadbyproperties', 'loadmultiplerevisions'], true);
        $is_nullable = \in_array($method, ['load', 'loadunchanged', 'loadrevision', 'loadrevisionunchanged'], true);
        if (!$is_list && !$is_nullable && $method !== 'create') {
            return null;
        }

        $entity = self::getEntity($event);
        if ($entity === null) {
            return null;
        }

        return match (true) {
            $is_list => new Union([new TArray([Type::getArrayKey(), new Union([$entity])])]),
            $is_nullable => new Union([$entity, new TNull()]),
            default => new Union([$entity]),
        };
    }

    /**
     * The type that the stub gives to the method of \Drupal. A stub of this method would also be checked against a class
     * that overrides it, and that one may return any query.
     */
    private static function getQuery(MethodReturnTypeProviderEvent $event): ?Union
    {
        $method = $event->getMethodNameLowercase();
        $codebase = $event->getSource()->getCodebase();
        $declaring = $codebase->getDeclaringMethodId($event->getFqClasslikeName() . '::' . $method);
        if ($declaring !== 'Drupal\Core\Entity\EntityStorageInterface::' . $method
            && $declaring !== 'Drupal\Core\Entity\EntityStorageBase::' . $method
        ) {
            return null;
        }

        // Its queries return the keys of an array, in which PHP turns a numeric id into an int
        $key_value = 'Drupal\Core\Entity\KeyValueStore\KeyValueEntityStorage';
        $storage = $event->getCalledFqClasslikeName() ?? $event->getFqClasslikeName();
        if ($storage === $key_value || $codebase->classExtends($storage, $key_value)) {
            return null;
        }

        $class = null;

        return $codebase->getMethodReturnType(
            $method === 'getquery' ? 'Drupal::entityquery' : 'Drupal::entityqueryaggregate',
            $class,
        );
    }

    private static function getStorage(MethodReturnTypeProviderEvent $event): ?Union
    {
        $argument = $event->getCallArgs()[0]->value ?? null;
        $id = $argument === null ? null : $event->getSource()->getNodeTypeProvider()->getType($argument);
        if ($id === null || !$id->isSingleStringLiteral()) {
            return null;
        }

        $type = self::$entity_types->types[$id->getSingleStringLiteral()->value] ?? null;
        $codebase = $event->getSource()->getCodebase();
        if ($type === null
            || !$codebase->classOrInterfaceExists($type->storage)
            || !$codebase->classOrInterfaceExists($type->class)
        ) {
            return null;
        }

        return new Union([new TGenericObject($type->storage, [new Union([new TNamedObject($type->class)])])]);
    }

    private static function getEntity(MethodReturnTypeProviderEvent $event): ?TNamedObject
    {
        foreach (($event->getTemplateTypeParameters()[0] ?? null)?->getAtomicTypes() ?? [] as $atomic) {
            return $atomic instanceof TNamedObject ? $atomic : null;
        }

        // A storage of one entity type only, whose type is declared: `NodeStorage $storage`
        $class = $event->getCalledFqClasslikeName() ?? $event->getFqClasslikeName();
        $entity = null;
        foreach (self::$entity_types->types ?? [] as $type) {
            if (\strtolower($type->storage) === \strtolower($class)) {
                if ($entity !== null || \in_array($type->storage, self::STORAGES, true)) {
                    return null;
                }

                $entity = $type->class;
            }
        }

        return $entity !== null && $event->getSource()->getCodebase()->classOrInterfaceExists($entity)
            ? new TNamedObject($entity)
            : null;
    }
}
