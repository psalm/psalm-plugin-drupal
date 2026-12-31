<?php // extend() of a query returns the extender, so its methods and sinks are known

declare(strict_types=1);

namespace QueryExtenders;

use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\PagerSelectExtender;
use Drupal\Core\Database\Query\Select;
use Drupal\Core\Database\Query\SelectExtender;
use Drupal\Core\Database\Query\TableSortExtender;
use Symfony\Component\HttpFoundation\Request;

use function Psalm\Testing\assertType;

function classNames(Connection $database, Request $request): void
{
    $name = $request->query->getString('name');
    $pager = $database->select('users', 'u')->extend(PagerSelectExtender::class);
    $pager->limit(50);
    $pager->leftJoin('users', 'u', "u.name = '$name'"); // error: TaintedSql "Detected tainted SQL"
    $pager->addJoin('LEFT', 'users', 'u', "u.name = '$name'"); // error: TaintedSql "Detected tainted SQL"
    $sorted = $pager->extend(TableSortExtender::class);
    assertType('\Drupal\Core\Database\Query\TableSortExtender', $sorted);
    // The outer extender forwards limit() to the pager
    $sorted->limit(50);
    $sorted->leftJoin('users', 'u', "u.name = '$name'"); // error: TaintedSql "Detected tainted SQL"
}

// Modules often pass the class as a string, which Psalm reports but the plugin still understands
function strings(Connection $database, Select $select, string $extender): void
{
    // error: ArgumentTypeCoercion
    $pager = $database->select('users', 'u')->extend('Drupal\Core\Database\Query\PagerSelectExtender');
    assertType('\Drupal\Core\Database\Query\PagerSelectExtender', $pager);
    // error: ArgumentTypeCoercion
    assertType('\Drupal\Core\Database\Query\TableSortExtender', $pager->extend('\Drupal\Core\Database\Query\TableSortExtender'));
    // error: ArgumentTypeCoercion
    assertType('\Drupal\Core\Database\Query\PagerSelectExtender', $select->extend('\Drupal\Core\Database\Query\PagerSelectExtender'));

    // error: ArgumentTypeCoercion, UndefinedClass
    assertType('\Drupal\Core\Database\Query\ExtendableInterface', $select->extend('Drupal\example\MissingExtender'));
    // error: ArgumentTypeCoercion
    assertType('\Drupal\Core\Database\Query\ExtendableInterface', $select->extend('stdClass'));
    // error: ArgumentTypeCoercion
    assertType('\Drupal\Core\Database\Query\ExtendableInterface', $select->extend($extender));
}

/**
 * Core documents any class-string
 *
 * @param class-string $extender
 */
function anyClassString(Select $select, string $extender): void
{
    $query = $select->extend($extender);
    assertType('\Drupal\Core\Database\Query\ExtendableInterface', $query);
    assertType('\Drupal\Core\Database\Query\ExtendableInterface', $query->extend($extender));
}

// An extender that skips the constructor of the base class is still reported
// error: PropertyNotSetInConstructor "UnsetExtender::$query "
// error: PropertyNotSetInConstructor "UnsetExtender::$connection "
// error: PropertyNotSetInConstructor "UnsetExtender::$uniqueIdentifier "
final class UnsetExtender extends SelectExtender
{
    public function __construct() {}

    // Drupal 11 declares these two without the documented parameter, which Psalm reports for each subclass
    #[\Override]
    public function hasAllTags(mixed ...$tags): bool
    {
        return false;
    }

    #[\Override]
    public function hasAnyTag(mixed ...$tags): bool
    {
        return false;
    }
}
