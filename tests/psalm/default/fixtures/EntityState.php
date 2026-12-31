<?php // An entity that is not new has an id

declare(strict_types=1);

namespace EntityState;

use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityInterface;
use Drupal\example\Entity\Example;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\user\Entity\User;

use function Psalm\Testing\assertType;

function saved(EntityInterface $any, NodeInterface $node, User $user, NodeType $type, Example $example): void
{
    assertType('int|null|string', $any->id());

    if (!$any->isNew()) {
        assertType('int|string', $any->id());
        assertType('int|string', $any->id());
    }

    if ($node->isNew()) {
        assertType('int|null|string', $node->id()); // enforceIsNew() keeps the id

        return;
    }

    assertType('int|string', $node->id());
    assertType('int|string', $user->isNew() ? 0 : $user->id());
    assertType('int|string', $type->isNew() ? 0 : $type->id());
    assertType('int|string', $example->isNew() ? 0 : $example->id());
}

function change(EntityInterface $entity): void
{
    $entity->enforceIsNew();
}

function changed(EntityInterface $a, EntityInterface $b, Node $c, EntityInterface $d): void
{
    if (!$a->isNew()) {
        $a->enforceIsNew();
        assertType('int|null|string', $a->id());
    }

    if (!$b->isNew()) {
        change($b);
        assertType('int|null|string', $b->id());
    }

    if (!$c->isNew()) {
        $c->set('nid', null);
        assertType('int|null|string', $c->id());
    }

    if (!$d->isNew()) {
        $d = $a;
        assertType('int|null|string', $d->id());
    }
}

function savedFirst(EntityInterface $entity): void
{
    if ($entity->id() === null) {
        $entity->save();
    }

    assertType('int|null|string', $entity->id());
}

abstract class Itself extends ContentEntityBase
{
    public function check(): void
    {
        if (!$this->isNew()) {
            assertType('int|string', $this->id());
        }
    }
}

/** An `id()` that is not pure is a fine override */
abstract class Announced extends ContentEntityBase
{
    public function id()
    {
        \Drupal::messenger()->addStatus('id');

        return parent::id();
    }
}
