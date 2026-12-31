<?php // Code that names the query interfaces as Drupal documents them stays valid

declare(strict_types=1);

namespace EntityQueryClasses;

use Drupal\Core\Entity\EntityStorageBase;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\Query\QueryAggregateInterface;
use Drupal\Core\Entity\Query\QueryBase;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\Core\Entity\Query\Sql\Query;
use Drupal\Core\Entity\Query\Sql\QueryAggregate;
use Drupal\Core\Entity\Sql\SqlContentEntityStorage;

use function Psalm\Testing\assertType;

abstract class OwnQuery implements QueryInterface
{
    /**
     * {@inheritdoc}
     */
    public function count()
    {
        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public function execute()
    {
        return 0;
    }
}

abstract class OwnAggregate implements QueryAggregateInterface
{
    public function count(): static
    {
        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public function execute()
    {
        return [];
    }
}

/** Before Drupal 12, QueryBase reads the tags with func_get_args(), and Psalm reports that for each class below it */
trait Tags
{
    /** @param string ...$tags */
    public function hasAllTags(...$tags): bool
    {
        return $tags === [];
    }

    /** @param string ...$tags */
    public function hasAnyTag(...$tags): bool
    {
        return $tags !== [];
    }
}

abstract class BaseQuery extends QueryBase
{
    use Tags;

    public function execute(): int|array
    {
        return $this->count ? 1 : ['1' => '1'];
    }
}

abstract class SqlQuery extends Query
{
    use Tags;

    /**
     * {@inheritdoc}
     */
    public function count()
    {
        return parent::count();
    }

    /**
     * {@inheritdoc}
     */
    public function execute()
    {
        return parent::execute();
    }
}

abstract class SqlAggregate extends QueryAggregate
{
    use Tags;

    /**
     * {@inheritdoc}
     */
    public function execute()
    {
        return parent::execute();
    }
}

function concrete(SqlQuery $query, SqlAggregate $aggregate): void
{
    assertType('array<array-key, mixed>|int', $query->execute());
    assertType('array<array-key, mixed>', $aggregate->execute());
}

/** @template T */
interface Decorated extends QueryAggregateInterface {}

/** @param Decorated<string> $query */
function decorated(Decorated $query): void
{
    assertType('array<array-key, mixed>', $query->execute());
}

interface Marker {}

function mark(Marker $marker): void
{
    echo $marker::class;
}

function marked(QueryInterface&Marker $query): void
{
    $query->accessCheck(TRUE)->count();
    mark($query);
    assertType('int', $query->execute());
}

interface CanCopy
{
    public function copy(): QueryInterface;
}

function copied(QueryInterface&CanCopy $query): void
{
    $query->copy()->count();
    assertType('array<array-key, mixed>|int', $query->execute());
}

interface QueryMetaSource
{
    /** @param string $key */
    public function getMetaData($key): QueryInterface;
}

/** @param QueryInterface&QueryMetaSource $query */
function metaData(QueryInterface $query): void
{
    $query->getMetaData('other')->count();
    assertType('array<array-key, mixed>|int', $query->execute());
}

/** @template T */
final class Box
{
    /** @param T $value */
    private function __construct(public mixed $value) {}

    /**
     * @template V
     * @param V $value
     * @return self<V>
     */
    public static function of(mixed $value): self
    {
        return new self($value);
    }
}

/** @param Box<QueryInterface> $box */
function open(Box $box): void
{
    $box->value->count();
}

function boxed(EntityStorageInterface $storage): void
{
    $both = ['query' => $storage->getQuery(), 'box' => Box::of($storage->getQuery())];
    open($both['box']);
    $both['other'] = $storage->getQuery();
    open($both['box']);
    $box = Box::of($storage->getQuery());
    open($box);
}

abstract class SqlStorage extends SqlContentEntityStorage
{
    /**
     * {@inheritdoc}
     */
    public function getQuery($conjunction = 'AND')
    {
        return pass(parent::getQuery($conjunction));
    }

    /**
     * {@inheritdoc}
     */
    public function getAggregateQuery($conjunction = 'AND')
    {
        return parent::getAggregateQuery($conjunction)->count();
    }

    public function own(): void
    {
        assertType('array<array-key, mixed>|int', $this->getQuery()->execute());
    }
}

abstract class BaseStorage extends EntityStorageBase
{
    public function getQuery($conjunction = 'AND'): QueryInterface
    {
        return parent::getQuery($conjunction);
    }
}

abstract class Storage implements EntityStorageInterface
{
    /**
     * @param string $conjunction
     * @return QueryAggregateInterface
     */
    public function getAggregateQuery($conjunction = 'AND')
    {
        return \Drupal::entityQueryAggregate('node', $conjunction);
    }
}

function pass(QueryInterface $query): QueryInterface
{
    return $query;
}

/** @param QueryAggregateInterface $query */
function rows($query): void
{
    foreach ($query->execute() as $id => $_) {
        echo \gettype($id);
    }
}

final class Holder
{
    private QueryInterface $query;

    /** @var list<QueryInterface> */
    public array $queries = [];

    public function __construct()
    {
        $this->query = \Drupal::entityQuery('node');
        $this->queries[] = $this->query;
        $this->queries[] = \Drupal::entityQuery('node')->count();
    }

    /** @return QueryInterface */
    public function get()
    {
        /** @var QueryInterface $query */
        $query = \Drupal::entityQuery('node');
        $this->query = pass($query->count());
        rows(\Drupal::entityQueryAggregate('node'));
        rows(\Drupal::entityQueryAggregate('node')->count());

        return $this->query;
    }
}
