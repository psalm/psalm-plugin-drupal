<?php // Storages and fields of entities have the types that Drupal's definitions give them

declare(strict_types=1);

namespace Entities;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\example\Entity\Example;
use Drupal\node\NodeInterface;
use Drupal\node\NodeStorage;

use function Psalm\Testing\assertType;

function storages(EntityTypeManagerInterface $manager, string $id): void
{
    assertType('NodeStorage<\Drupal\node\Entity\Node>', $manager->getStorage('node'));
    assertType('\Drupal\node\Entity\Node|null', $manager->getStorage('node')->load(1));
    assertType('array<\Drupal\node\Entity\Node>', $manager->getStorage('node')->loadMultiple());
    assertType('\Drupal\node\Entity\Node', $manager->getStorage('node')->create());
    assertType('Example|null', $manager->getStorage('example')->load(1));
    assertType('array<\Drupal\user\Entity\Role>', $manager->getStorage('user_role')->loadByProperties());
    assertType('\Drupal\node\Entity\Node|null', \Drupal::entityTypeManager()->getStorage('node')->loadRevision(1));

    // Unknown to the plugin
    assertType('EntityStorageInterface', $manager->getStorage('nope'));
    assertType('\Drupal\Core\Entity\EntityInterface|null', $manager->getStorage($id)->load(1));
}

function declared(NodeStorage $nodes, EntityStorageInterface $any): void
{
    assertType('\Drupal\node\Entity\Node|null', $nodes->load(1));
    assertType('\Drupal\Core\Entity\EntityInterface|null', $any->load(1));
}

/** The class of the entity in the type must not get in the way of a declared type */
function passed(EntityTypeManagerInterface $manager): EntityStorageInterface
{
    declared($manager->getStorage('node'), $manager->getStorage('example'));

    return $manager->getStorage('node');
}

function fields(NodeInterface $node, Example $example): void
{
    assertType('\Drupal\Core\Field\FieldItemList<\Drupal\Core\Field\Plugin\Field\FieldType\StringItem>', $node->title);
    assertType('null|string', $node->title->value);
    assertType('null|string', $node->get('title')->value);
    assertType('int|null|string', $node->created->value);
    assertType('bool|int|null|string', $node->sticky->value);
    assertType('int|null|string', $node->uid->target_id);
    assertType('\Drupal\user\Entity\User|null', $node->uid->entity);
    assertType('\Drupal\user\Entity\User|null', $node->get('uid')->entity);
    assertType('\Drupal\Core\Field\EntityReferenceFieldItemList<\Drupal\Core\Field\Plugin\Field\FieldType\EntityReferenceItem>', $node->field_example_tags);
    assertType('\Drupal\taxonomy\Entity\Term|null', $node->field_example_tags->entity);
    assertType('int|null|string', $example->eid->value);
    assertType('\Drupal\user\Entity\User|null', $example->author->entity);
    assertType('int', $example->weight);

    foreach ($node->field_example_tags as $item) {
        assertType('\Drupal\Core\Field\Plugin\Field\FieldType\EntityReferenceItem', $item);
        assertType('int|null|string', $item->target_id);
    }

    $node->title = 'New';
    $node->title->value = 'New';
}

function unknown(ContentEntityInterface $entity, NodeInterface $node): void
{
    assertType('\Drupal\Core\Field\FieldItemListInterface<\Drupal\Core\Field\FieldItemInterface>', $entity->field_nope);
    assertType('\Drupal\Core\Entity\EntityInterface|null', $entity->field_nope->entity);
    assertType('\Drupal\Core\Field\FieldItemListInterface<\Drupal\Core\Field\FieldItemInterface>', $entity->get('title'));
    assertType('mixed', $node->nope);
}
