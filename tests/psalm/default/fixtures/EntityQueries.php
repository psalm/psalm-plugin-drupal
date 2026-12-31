<?php // An entity query returns ids, and an int after count()

declare(strict_types=1);

namespace EntityQueries;

use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\KeyValueStore\KeyValueContentEntityStorage;
use Drupal\Core\Entity\Query\QueryAggregateInterface;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\Core\Entity\Sql\SqlContentEntityStorage;
use Drupal\node\NodeStorage;

use function Psalm\Testing\assertType;

function results(string $type, EntityStorageInterface $storage): void
{
    $ids = \Drupal::entityQuery('node')->accessCheck(TRUE)->execute();
    assertType('array<int|string, string>', $ids);
    $storage->loadMultiple($ids);
    assertType('array<int|string, string>', \Drupal::entityQuery($type)->accessCheck(TRUE)->execute());
    assertType('int', \Drupal::entityQuery('node')->count()->condition('status', 1)->range(0, 1)->accessCheck(TRUE)->execute());
    assertType('int', \Drupal::entityQuery('node')->condition('status', 1)->addTag('example')->count()->execute());
    // PHP turns the alias '123' of a column into an int key
    assertType('list<array<array-key, null|string>>', \Drupal::entityQueryAggregate('node')->groupBy('type')->execute());
    assertType('int', \Drupal::entityQueryAggregate('node')->count()->groupBy('type')->execute());
}

function arguments(): void
{
    \Drupal::entityQuery(1); // error: InvalidArgument "Argument 1"
    \Drupal::entityQuery('node', 1); // error: InvalidArgument "Argument 2"
    \Drupal::entityQueryAggregate(1); // error: InvalidArgument "Argument 1"
    \Drupal::entityQueryAggregate('node', 1); // error: InvalidArgument "Argument 2"
}

function storages(EntityStorageInterface $any, NodeStorage $nodes, KeyValueContentEntityStorage $key_value, EntityTypeManagerInterface $manager): void
{
    $query = $any->getQuery()->accessCheck(TRUE);
    assertType('array<int|string, string>', $query->execute());
    assertType('list<array<array-key, null|string>>', $any->getAggregateQuery()->groupBy('type')->execute());
    assertType('array<int|string, string>', $nodes->getQuery()->execute());
    assertType('int', $manager->getStorage('example')->getQuery()->count()->execute());

    // Its ids are the keys of an array
    assertType('array<array-key, mixed>|int', $key_value->getQuery()->execute());

    // This storage overrides getQuery()
    assertType('array<array-key, mixed>|int', $manager->getStorage('example_own')->getQuery()->execute());
}

abstract class Storage extends SqlContentEntityStorage
{
    public function ids(): void
    {
        assertType('array<int|string, string>', $this->getQuery()->accessCheck(TRUE)->execute());
        assertType('int', $this->getAggregateQuery()->count()->execute());
    }
}

function countQuery(QueryInterface $query): bool
{
    $query->count();
    assertType('int', $query->execute());

    return true;
}

function unknown(QueryInterface $query, QueryAggregateInterface $aggregate, QueryAggregateInterface $other, bool $maybe): void
{
    assertType('array<array-key, mixed>|int', $query->execute());
    assertType('array<array-key, mixed>', $aggregate->execute());
    if ($maybe) {
        $aggregate->count();
    }
    assertType('array<array-key, mixed>|int', $aggregate->execute());
    $query->accessCheck(TRUE)->count();
    assertType('int', $query->execute());
    $aggregate->groupBy('type')->count();
    assertType('int', $aggregate->execute());
    ($maybe ? $aggregate : $other)->groupBy('type')->count();
    assertType('array<array-key, mixed>|int', $other->execute());
}

function statements(bool $maybe, iterable $items): void
{
    $query = \Drupal::entityQuery('node')->accessCheck(TRUE);
    assertType('int', (clone $query)->count()->execute());
    $query = $query->condition($query->orConditionGroup()->condition('status', 1)->condition('uid', 1));
    assertType('array<int|string, string>', $query->execute());
    if ($maybe) {
        $query->count();
    }
    assertType('array<int|string, string>|int', $query->execute());
    $query->count();
    assertType('int', $query->execute());

    $query = \Drupal::entityQuery('node');
    $query = $maybe ? $query->condition('status', 1) : $query;
    assertType('array<int|string, string>', $query->execute());

    $query = \Drupal::entityQuery('node');
    foreach ($items as $_) {
        assertType('array<int|string, string>|int', $query->execute());
        $query->accessCheck(TRUE)->count();
    }

    $query = \Drupal::entityQuery('node');
    try {
        $query->accessCheck(TRUE)->count();
        $query->execute();
    } catch (\Exception) {
        assertType('array<int|string, string>|int', $query->execute());
    }
}

function conditions(bool $maybe): void
{
    $query = \Drupal::entityQuery('node');
    if ($query->count()->execute() > 0) {
        return;
    }
    assertType('int', $query->execute());

    $query = \Drupal::entityQuery('node');
    if ($query->accessCheck(TRUE)->count()->execute() > 0) {
        return;
    }
    assertType('int', $query->execute());

    $query = \Drupal::entityQuery('node');
    if (countQuery($query)) {
        return;
    }
    assertType('array<int|string, string>|int', $query->execute());

    $query = \Drupal::entityQuery('node');
    if ($maybe && $query->count()->execute() > 0) {
        return;
    }
    assertType('array<int|string, string>|int', $query->execute());
}

function nullable(?EntityStorageInterface $storage, ?string $name): void
{
    assertType('int|null', $storage?->getQuery()->accessCheck(TRUE)->count()->execute());
    $query = $storage?->getQuery();
    if ($query === null && $name === null) {
        return;
    }
    $either = $query?->accessCheck(TRUE) ?: \Drupal::entityQuery('user');
    $either->count();
    assertType('array<int|string, string>|int|null', $query?->execute());
    $query?->accessCheck(TRUE)?->count();
    assertType('int|null', $query?->execute());
    if ($name === null) {
        assertType('int', $query->execute());
    }
}

/** Another holder of the query may count it, or see that it is counted */
function shared(bool $maybe, string $method): void
{
    $query = \Drupal::entityQuery('node');
    countQuery($query->accessCheck(TRUE));
    assertType('array<int|string, string>|int', $query->execute());
    $query->count();
    countQuery($query);
    assertType('int', $query->execute());

    $query = \Drupal::entityQuery('node');
    $second = $query->accessCheck(TRUE);
    $second->count();
    assertType('int', $second->execute());
    assertType('array<int|string, string>|int', $query->execute());

    $second = $third = \Drupal::entityQuery('node');
    $third->count();
    assertType('array<int|string, string>|int', $second->execute());

    $query = \Drupal::entityQuery('node');
    $reference = &$query;
    assertType('array<int|string, string>|int', $query->execute());
    $reference->accessCheck(TRUE)->count();
    assertType('int', $query->execute());

    $query = \Drupal::entityQuery('node');
    $either = $maybe ? $query : \Drupal::entityQuery('user');
    $either->count();
    assertType('array<int|string, string>|int', $query->execute());

    $query = \Drupal::entityQuery('node');
    $either = match ($method) {
        'count' => $query,
        default => \Drupal::entityQuery('user'),
    };
    $either->count();
    assertType('array<int|string, string>|int', $query->execute());

    $query = \Drupal::entityQuery('node');
    ($maybe ? $query : \Drupal::entityQuery('user'))->accessCheck(TRUE)->count();
    assertType('array<int|string, string>|int', $query->execute());

    $query = \Drupal::entityQuery('node');
    $query->$method();
    assertType('array<int|string, string>|int', $query->execute());

    $query = \Drupal::entityQuery('node');
    $count = $query->count(...);
    $count();
    assertType('array<int|string, string>|int', $query->execute());
}

function defaults(?QueryInterface $given, ?QueryInterface $other): void
{
    $query = \Drupal::entityQuery('node');
    $either = $given ?? $query;
    $either->count();
    assertType('array<int|string, string>|int', $query->execute());

    $query = \Drupal::entityQuery('node');
    $other ??= $query;
    $other->count();
    assertType('array<int|string, string>|int', $query->execute());
}

function closures(): void
{
    $query = \Drupal::entityQuery('node');
    $closure = function () use ($query): void {
        assertType('array<int|string, string>|int', $query->execute());
    };
    $query->count();
    $closure();

    $query = \Drupal::entityQuery('node');
    $arrow = fn(): int|array => assertType('array<int|string, string>|int', $query->execute());
    $query->count();
    $arrow();
}

/** @return \Generator<int, QueryInterface> */
function generator(): \Generator
{
    $query = \Drupal::entityQuery('node');
    yield $query;
    assertType('array<int|string, string>|int', $query->execute());
}

function arrays(): void
{
    $query = \Drupal::entityQuery('node');
    $queries = [$query, \Drupal::entityQuery('user')];
    foreach ($queries as $item) {
        $item->count();
    }
    assertType('array<int|string, string>|int', $query->execute());
    assertType('array<int|string, string>|int', $queries[1]->execute());

    $query = \Drupal::entityQuery('node');
    assertType('array<int|string, string>', [$query, $query->execute()][1]);

    $query = \Drupal::entityQuery('node');
    $queries = [];
    \array_push($queries, \Drupal::entityQuery('node'));
    foreach ($queries as $item) {
        assertType('array<int|string, string>|int', $item->execute());
    }
    \array_push($queries, \Drupal::entityQuery('node'), $query->execute());
    assertType('array<int|string, string>', $query->execute());

    $queries = ['a' => \Drupal::entityQuery('node'), \Drupal::entityQuery('user')];
    $queries['a']->accessCheck(TRUE)->count();
    assertType('int', $queries['a']->execute());
    $queries[0]->accessCheck(TRUE)->count();
    assertType('int', $queries[0]->execute());

    $lists = ['a' => []];
    \array_push($lists['a'], \Drupal::entityQuery('node'));
    foreach ($lists['a'] as $item) {
        assertType('array<int|string, string>|int', $item->execute());
    }

    $queries = [];
    $queries['node'] = \Drupal::entityQuery('node');
    foreach ($queries as $item) {
        assertType('array<int|string, string>|int', $item->execute());
    }
}

/**
 * @template T of QueryInterface
 * @param T $query
 * @return T
 */
function same(QueryInterface $query): QueryInterface
{
    return $query;
}

/** @param list<string> $types */
function calls(array $types): void
{
    $queries = \array_map(static fn(string $type) => \Drupal::entityQuery($type), $types);
    foreach ($queries as $item) {
        assertType('array<int|string, string>|int', $item->execute());
    }

    $factories = \array_map(static fn(string $type) => static fn() => \Drupal::entityQuery($type), $types);
    foreach ($factories as $factory) {
        assertType('array<int|string, string>', $factory()->execute());
    }

    assertType('array<int|string, string>|int', same(\Drupal::entityQuery('node'))->execute());
    $query = \Drupal::entityQuery('node')->addMetaData('users', \Drupal::entityQuery('user'));
    assertType('array<int|string, string>', $query->execute());
}

final class Holder
{
    public ?QueryInterface $query = null;

    public function hold(): void
    {
        $query = \Drupal::entityQuery('node');
        $own = \Drupal::entityQuery('node');
        $this->query = $query;
        assertType('array<int|string, string>|int', $query->execute());
        assertType('array<int|string, string>|int', $this->query->execute());
        assertType('array<int|string, string>', $own->execute());
        $this->query->count();
        assertType('int', $this->query->execute());
    }

    public function follow(): void
    {
        $this->query?->accessCheck(TRUE)->count();
        assertType('int|null', $this->query?->execute());
        $this->query = \Drupal::entityQuery('node');
        $this->query->accessCheck(TRUE)->count();
        assertType('int', $this->query->execute());
    }

    public static function nested(NestedHolder $nested): void
    {
        $nested->holder->query?->accessCheck(TRUE)->count();
        assertType('int|null', $nested->holder->query?->execute());
    }
}

final class NestedHolder
{
    public function __construct(public Holder $holder) {}
}

/** An argument may count the query, or give it to somebody who does */
function builders(): void
{
    $query = \Drupal::entityQuery('node');
    assertType('array<int|string, string>|int', $query->range(0, $query->count()->execute())->execute());

    $query = \Drupal::entityQuery('node');
    $query = $query->range(0, countQuery($query) ? 1 : 2);
    assertType('array<int|string, string>|int', $query->execute());

    $query = \Drupal::entityQuery('node');
    $query->range(0, \strlen(($query = \Drupal::entityQuery('user'))->getEntityTypeId()))->count();
    assertType('array<int|string, string>', $query->execute());
}

function callables(): void
{
    $query = \Drupal::entityQuery('node');
    $run = $query->execute(...);
    $query->count();
    assertType('array<int|string, string>|int', $run());
}
