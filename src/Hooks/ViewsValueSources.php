<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use Psalm\Internal\Provider\ClassLikeStorageProvider;
use Psalm\Plugin\EventHandler\AfterCodebasePopulatedInterface;
use Psalm\Plugin\EventHandler\Event\AfterCodebasePopulatedEvent;
use Psalm\Storage\ClassLikeStorage;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TNull;
use Psalm\Type\TaintKind;

/**
 * Views also runs on backends that are no SQL database, such as a search server. A handler that declares `$query` as
 * the query of one builds no SQL for the view, so its value or argument is no input for the SQL taint.
 */
final class ViewsValueSources implements AfterCodebasePopulatedInterface
{
    /** The base class whose property is a source in stubs/Views.phpstub, by the name of the property */
    private const BASES = [
        'value' => 'drupal\views\plugin\views\filter\filterpluginbase',
        'argument' => 'drupal\views\plugin\views\argument\argumentpluginbase',
    ];
    private const SQL = 'drupal\views\plugin\views\query\sql';
    // The two taints of `sql`. Other sources that a handler declares stay
    private const SQL_TAINTS = TaintKind::INPUT_SQL | TaintKind::INPUT_SQL_UNQUOTED;

    #[\Override]
    public static function afterCodebasePopulated(AfterCodebasePopulatedEvent $event): void
    {
        $storages = $event->getCodebase()->classlike_storage_provider;
        foreach ($storages->getAll() as $storage) {
            foreach (self::BASES as $property => $base) {
                // Each class has its own sources, so a subclass that redeclares $query decides for itself
                if (isset($storage->property_taint_sources[$property], $storage->parent_classes[$base])
                    && self::queriesOtherBackend($storages, $storage)
                ) {
                    $storage->property_taint_sources[$property] &= ~self::SQL_TAINTS;
                }
            }
        }
    }

    /**
     * Whether the declared type of `$query` allows no SQL query. No type, mixed or an unknown class may be one.
     */
    private static function queriesOtherBackend(ClassLikeStorageProvider $storages, ClassLikeStorage $handler): bool
    {
        $declaring = $handler->declaring_property_ids['query'] ?? null;
        $type = $declaring !== null && $storages->has($declaring)
            ? ($storages->get($declaring)->properties['query'] ?? null)?->type
            : null;

        $other = false;
        foreach ($type?->getAtomicTypes() ?? [] as $atomic) {
            if ($atomic instanceof TNull) {
                continue;
            }

            if (!$atomic instanceof TNamedObject || !self::isOtherQuery($storages, $atomic->value)) {
                return false;
            }

            $other = true;
        }

        return $other;
    }

    /** A class that is neither Sql nor can hold one */
    private static function isOtherQuery(ClassLikeStorageProvider $storages, string $class): bool
    {
        if (!$storages->has($class) || !$storages->has(self::SQL)) {
            return false;
        }

        $query = $storages->get($class);
        $name = \strtolower($query->name);

        return !$query->is_interface
            && $query->invalid_dependencies === []
            && $name !== self::SQL
            && !isset($query->parent_classes[self::SQL])
            && !isset($storages->get(self::SQL)->parent_classes[$name]);
    }
}
