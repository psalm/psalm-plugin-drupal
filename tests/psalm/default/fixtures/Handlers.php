<?php // The entity type manager returns the handlers and forms that the definition of an entity type names

declare(strict_types=1);

namespace Handlers;

use Drupal\Core\Entity\EntityTypeManagerInterface;

use function Psalm\Testing\assertType;

function handlers(EntityTypeManagerInterface $manager): void
{
    assertType('\Drupal\node\NodeAccessControlHandler', $manager->getAccessControlHandler('node'));
    assertType('\Drupal\node\NodeViewBuilder', $manager->getViewBuilder('node'));
    assertType('\Drupal\node\NodeListBuilder', $manager->getListBuilder('node'));
    assertType('\Drupal\node\Form\NodeForm', $manager->getFormObject('node', 'edit'));
    assertType('\Drupal\node\NodeTranslationHandler', $manager->getHandler('node', 'translation'));
    assertType('\Drupal\node\NodeStorage<\Drupal\node\Entity\Node>', $manager->getHandler('node', 'storage'));
    assertType('\Drupal\node\Entity\Node|null', $manager->getHandler('node', 'storage')->load(1));
    assertType('\Drupal\node\Form\NodeDeleteForm', $manager->getFormObject(operation: 'delete', entity_type_id: 'node'));
    assertType('\Drupal\node\NodeTranslationHandler', $manager->getHandler(handler_type: 'translation', entity_type_id: 'node'));
}

/** Core gives these to a type that does not write them */
function defaults(EntityTypeManagerInterface $manager): void
{
    assertType('\Drupal\Core\Entity\EntityAccessControlHandler', $manager->getAccessControlHandler('path_alias'));
    assertType('\Drupal\Core\Entity\EntityViewBuilder', $manager->getViewBuilder('path_alias'));
    assertType('\Drupal\Core\Entity\EntityAccessControlHandler', $manager->getAccessControlHandler('comment_type'));

    // No other handler has a default, and configuration has no view builder
    assertType('\Drupal\Core\Entity\EntityViewBuilderInterface', $manager->getViewBuilder('comment_type'));
    assertType('\Drupal\Core\Entity\EntityListBuilderInterface', $manager->getListBuilder('path_alias'));
    assertType('\Drupal\Core\Entity\EntityFormInterface', $manager->getFormObject('path_alias', 'default'));
}

/** The annotation of Example */
function annotated(EntityTypeManagerInterface $manager): void
{
    // The forms have operations with these names too
    assertType('\Drupal\example\ExampleAccess', $manager->getAccessControlHandler('example'));
    assertType('\Drupal\Core\Entity\Sql\SqlContentEntityStorage<\Drupal\example\Entity\Example>', $manager->getHandler('example', 'storage'));
    assertType('\Drupal\Core\Entity\ContentEntityFormInterface', $manager->getFormObject('example', 'interface'));
    assertType('\Drupal\example\Bare', $manager->getHandler('example', 'custom'));

    // A constant, a class that does not exist, and a class without the interface
    assertType('\Drupal\Core\Entity\EntityViewBuilderInterface', $manager->getViewBuilder('example'));
    assertType('\Drupal\Core\Entity\EntityListBuilderInterface', $manager->getListBuilder('example'));
    assertType('\Drupal\Core\Entity\EntityFormInterface', $manager->getFormObject('example', 'bare'));
}

/** A constant as a key, or instead of the array, may name any handler, so there are no defaults either */
function unreadable(EntityTypeManagerInterface $manager): void
{
    assertType('object', $manager->getHandler('example_keyed', 'storage'));
    assertType('object', $manager->getHandler('example_bare_key', 'storage'));
    assertType('\Drupal\Core\Entity\EntityViewBuilderInterface', $manager->getViewBuilder('example_keyed'));
    assertType('\Drupal\Core\Entity\EntityAccessControlHandlerInterface', $manager->getAccessControlHandler('example_delegated'));
}

/** @param list<string> $arguments */
function declared(EntityTypeManagerInterface $manager, string $id, bool $flag, array $arguments): void
{
    assertType('\Drupal\Core\Entity\EntityViewBuilderInterface', $manager->getViewBuilder('nope'));
    assertType('\Drupal\Core\Entity\EntityViewBuilderInterface', $manager->getViewBuilder($id));
    assertType('\Drupal\Core\Entity\EntityViewBuilderInterface', $manager->getViewBuilder($flag ? 'node' : 'user'));
    assertType('\Drupal\Core\Entity\EntityFormInterface', $manager->getFormObject('node', ...$arguments));
    assertType('\Drupal\Core\Entity\EntityViewBuilderInterface', $manager->getViewBuilder('node', ...[]));
    assertType('\Drupal\Core\Entity\EntityFormInterface', $manager->getFormObject('node', 'layout_builder'));
    assertType('object', $manager->getHandler('node', 'nope'));
    assertType('object', $manager->getHandler('node', 'form'));
    assertType('object', $manager->getHandler('example', 'default'));
}
