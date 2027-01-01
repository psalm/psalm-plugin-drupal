<?php // The parameters of a hook have the types of the declaration, except those that the function declares itself

declare(strict_types=1);

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\node\NodeInterface;

use function Psalm\Testing\assertType;

/**
 * Implements hook_entity_presave().
 */
function example_entity_presave($entity)
{
    $entity->id();
    assertType('\Drupal\Core\Entity\EntityInterface', $entity);
}

/** Implements hook_ENTITY_TYPE_presave() for nodes. */
function parameters_node_presave($entity)
{
    assertType('\Drupal\Core\Entity\EntityInterface', $entity);
}

/** Implements hook_node_update(). */
function parameters_node_update($node)
{
    assertType('\Drupal\Core\Entity\EntityInterface', $node);
}

/** Implements hook_form_FORM_ID_alter() for node_form. */
function parameters_form_node_form_alter(&$form, $form_state, $form_id)
{
    assertType('array', $form);
    assertType('\Drupal\Core\Form\FormStateInterface', $form_state);
    assertType('string', $form_id);
}

/** Implements hook_form_node_form_alter(). */
function other_form_node_form_alter(&$form)
{
    assertType('array', $form);
}

/** Implements hook_preprocess_HOOK() for block.html.twig. */
function parameters_preprocess_block(&$variables)
{
    assertType('array', $variables);
}

/** Implements hook_preprocess_node__teaser(). */
function parameters_preprocess_node__teaser(&$variables)
{
    assertType('array', $variables);
}

/** Implements hook_theme_suggestions_node_alter(), which the pattern theme_suggestions_HOOK also matches. */
function parameters_theme_suggestions_node_alter(&$suggestions, $variables)
{
    assertType('array', $suggestions);
    assertType('array', $variables);
}

/** Implements hook_example_shared(), which two modules declare. */
function parameters_example_shared($a)
{
    assertType('string', $a);
}

/** Implements hook_example_page_saved(). Two patterns match, neither is the more specific one, and the types are the same. */
function parameters_example_page_saved($a)
{
    assertType('string', $a);
}

/** Implements hook_editor_xss_filter_alter(). */
function parameters_editor_xss_filter_alter(&$class, $format, $original_format = NULL)
{
    assertType('\Drupal\filter\FilterFormatInterface', $format);
    assertType('\Drupal\filter\FilterFormatInterface|null', $original_format);
}

/** Implements hook_entity_bundle_create(). The function declares a default of its own. */
function parameters_entity_bundle_create($entity_type_id, $bundle = null)
{
    assertType('string|null', $bundle);
}

/** Implements hook_file_url_alter(). A reference can get another type, as Drupal does not check it. */
function parameters_file_url_alter(&$uri)
{
    assertType('string', $uri);
    $uri = false;
}

/** Implements hook_entity_insert(). The native type is the more precise one. */
function parameters_entity_insert(NodeInterface $entity)
{
    assertType('\Drupal\node\NodeInterface', $entity);
}

/**
 * Implements hook_entity_access().
 *
 * @param \Drupal\node\NodeInterface $entity
 * @psalm-param 'view' $operation
 */
function parameters_entity_access($entity, $operation, $account): AccessResultInterface
{
    assertType('\Drupal\node\NodeInterface', $entity);
    assertType("'view'", $operation);
    assertType('\Drupal\Core\Session\AccountInterface', $account);

    return AccessResult::neutral();
}

/** Implements hook_entity_delete(). `mixed` is a type too. */
function parameters_entity_delete(mixed $entity)
{
    assertType('mixed', $entity);
}

/**
 * Implements hook_form_alter().
 *
 * @param mixed $form
 * @param-out array{'#id': string} $form
 */
function parameters_form_alter(&$form, $form_state, string|int $form_id)
{
    assertType('mixed', $form);
    assertType('\Drupal\Core\Form\FormStateInterface', $form_state);
    assertType('int|string', $form_id);
    $form = ['#id' => 'example'];
}

/**
 * Implements hook_entity_type_alter().
 *
 * @param-out array<string, string> $entity_types
 */
function parameters_entity_type_alter(&$entity_types) // error: ReferenceConstraintViolation
{
    assertType('array<array-key, \Drupal\Core\Entity\EntityTypeInterface>', $entity_types);
    $entity_types = [1 => 'a'];
}

/** Implements hook_example_missing(). Only the class of the first parameter is not installed. */
function parameters_example_missing($thing, $name): void // error: MissingParamType "$thing"
{
    assertType('string', $name);
}

/** Implements hook_example_names(). */
function parameters_example_names($first, ...$names) // error: MissingParamType "$first", MissingParamType "$names"
{
}

/** Implements hook_entity_predelete(). Drupal does not pass the second parameter. */
function parameters_entity_predelete($entity, $force = false) // error: MissingParamType "$force"
{
    assertType('\Drupal\Core\Entity\EntityInterface', $entity);
}
