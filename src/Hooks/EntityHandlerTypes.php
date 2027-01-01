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
 * The other handlers and the forms of an entity type have their own class too.
 *
 * Many entity types share a storage class, so the type of the storage carries the class of the entity:
 * `SqlContentEntityStorage<Redirect>`. The class itself has no template parameter.
 */
final class EntityHandlerTypes implements MethodReturnTypeProviderInterface
{
    private const MANAGERS = [
        'Drupal\Core\Entity\EntityTypeManagerInterface',
        'Drupal\Core\Entity\EntityTypeManager',
    ];

    /** Method of the manager => type of the handler, and the interface that the method declares */
    private const METHODS = [
        'getstorage' => ['storage', 'Drupal\Core\Entity\EntityStorageInterface'],
        'getaccesscontrolhandler' => ['access', 'Drupal\Core\Entity\EntityAccessControlHandlerInterface'],
        'getviewbuilder' => ['view_builder', 'Drupal\Core\Entity\EntityViewBuilderInterface'],
        'getlistbuilder' => ['list_builder', 'Drupal\Core\Entity\EntityListBuilderInterface'],
        'getformobject' => ['form', 'Drupal\Core\Entity\EntityFormInterface'],
    ];

    /** The classes and interfaces that declare the methods of a storage */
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
            $storage = $type->handlers['storage'] ?? null;
            if ($storage !== null) {
                $classes[\strtolower($storage)] = $storage;
            }
        }

        return \array_values($classes);
    }

    #[\Override]
    public static function getMethodReturnType(MethodReturnTypeProviderEvent $event): ?Union
    {
        if (\in_array($event->getFqClasslikeName(), self::MANAGERS, true)) {
            return self::getHandler($event);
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

    private static function getHandler(MethodReturnTypeProviderEvent $event): ?Union
    {
        $method = $event->getMethodNameLowercase();
        if ($method === 'gethandler') {
            $handler = self::getLiteral($event, 'handler_type', 1);
            // The same type as getStorage() gives
            $interface = $handler === 'storage' ? self::METHODS['getstorage'][1] : null;
        } else {
            [$handler, $interface] = self::METHODS[$method] ?? [null, null];
        }

        if ($handler === null) {
            return null;
        }

        $id = self::getLiteral($event, 'entity_type_id', 0);
        $type = $id === null ? null : self::$entity_types->types[$id] ?? null;
        if ($type === null) {
            return null;
        }

        $class = $method === 'getformobject'
            ? $type->forms[self::getLiteral($event, 'operation', 1) ?? ''] ?? null
            : $type->handlers[$handler] ?? null;
        $codebase = $event->getSource()->getCodebase();
        if ($class === null || !$codebase->classOrInterfaceExists($class)) {
            return null;
        }

        // Unlike classImplements(), also right for an interface, such as the declared one itself
        if ($interface !== null && !$codebase->isTypeContainedByType(
            new Union([new TNamedObject($class)]),
            new Union([new TNamedObject($interface)]),
        )) {
            return null;
        }

        if ($handler !== 'storage') {
            return new Union([new TNamedObject($class)]);
        }

        return $codebase->classOrInterfaceExists($type->class)
            ? new Union([new TGenericObject($class, [new Union([new TNamedObject($type->class)])])])
            : null;
    }

    /**
     * The string literal that a call passes for a parameter. Null if the call unpacks any argument.
     */
    private static function getLiteral(MethodReturnTypeProviderEvent $event, string $name, int $position): ?string
    {
        $value = null;
        foreach ($event->getCallArgs() as $index => $argument) {
            if ($argument->unpack) {
                return null;
            }

            if ($argument->name === null ? $index === $position : $argument->name->name === $name) {
                $value = $argument->value;
            }
        }

        $type = $value === null ? null : $event->getSource()->getNodeTypeProvider()->getType($value);

        return $type !== null && $type->isSingleStringLiteral() ? $type->getSingleStringLiteral()->value : null;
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
            $storage = $type->handlers['storage'] ?? null;
            if ($storage !== null && \strtolower($storage) === \strtolower($class)) {
                if ($entity !== null || \in_array($storage, self::STORAGES, true)) {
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
