<?php // A module can extend a query of core, and check any number of its tags

declare(strict_types=1);

namespace QuerySubclasses;

use Drupal\Core\Database\Query\PagerSelectExtender;
use Drupal\Core\Database\Query\Select;
use Drupal\Core\Database\Query\SelectExtender;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Entity\Query\Sql\Query;

use function Psalm\Testing\assertType;

final class Extender extends SelectExtender {}

final class Pager extends PagerSelectExtender {}

final class CustomSelect extends Select {}

// Core does not set $conditionAggregate if there is nothing to aggregate
final class EntityQuery extends Query {} // error: PropertyNotSetInConstructor

function tags(SelectInterface $select, SelectExtender $extender): void
{
    assertType('bool', $select->hasAllTags('a', 'b'));
    assertType('bool', $select->hasAnyTag('a', 'b'));
    assertType('bool', $extender->hasAllTags('a', 'b'));
    assertType('bool', $extender->hasAnyTag('a', 'b'));
}
