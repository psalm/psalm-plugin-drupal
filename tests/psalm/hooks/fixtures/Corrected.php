<?php // The declarations in core that are wrong do not give their types to a hook

declare(strict_types=1);

use Drupal\Core\Access\AccessResult;

use function Psalm\Testing\assertType;

/** Implements hook_entity_base_field_info_alter(). */
function corrected_entity_base_field_info_alter(&$fields, $entity_type)
{
    assertType('array', $fields);
    assertType('\Drupal\Core\Entity\EntityTypeInterface', $entity_type);
}

/** Implements hook_entity_bundle_field_info_alter(). */
function corrected_entity_bundle_field_info_alter(&$fields)
{
    assertType('array', $fields);
}

/** Implements hook_entity_field_storage_info_alter(). */
function corrected_entity_field_storage_info_alter(&$fields)
{
    assertType('array', $fields);
}

/** Implements hook_entity_create_access(). */
function corrected_entity_create_access($account, array $context, $entity_bundle)
{
    assertType('string|null', $entity_bundle);

    return AccessResult::allowedIf($entity_bundle === null);
}

/** Implements hook_ENTITY_TYPE_create_access() for nodes. Only an entity type without bundles has none. */
function corrected_node_create_access($account, array $context, $entity_bundle)
{
    return AccessResult::allowedIf(str_starts_with($entity_bundle, 'public_'));
}

/** Implements hook_install_tasks_alter(). */
function corrected_install_tasks_alter(&$tasks, $install_state)
{
    assertType('array', $tasks);
}

/** Implements hook_countries_alter(). */
function corrected_countries_alter(&$countries)
{
    assertType('array', $countries);
    $countries['EB'] = 'Elbonia';
}

/** Implements hook_ajax_render_alter(). */
function corrected_ajax_render_alter(&$data)
{
    assertType('array', $data);
}

/** Implements hook_views_ui_display_tab_alter(). */
function corrected_views_ui_display_tab_alter(&$build)
{
    assertType('array', $build);
}

/** Implements hook_views_ui_display_top_links_alter(). */
function corrected_views_ui_display_top_links_alter(&$links, $view)
{
    assertType('\Drupal\views_ui\ViewUI', $view);
}

/** Implements hook_field_purge_field(). */
function corrected_field_purge_field($field)
{
    assertType('\Drupal\Core\Field\FieldDefinitionInterface', $field);
}

/** Implements hook_entity_revision_create(). */
function corrected_entity_revision_create($new_revision, $entity)
{
    $new_revision->set('title', $entity->get('title'));
}

/** Implements hook_ENTITY_TYPE_revision_create() for nodes. */
function corrected_node_revision_create($new_revision, $entity)
{
    $new_revision->set('title', $entity->get('title'));
}

/** Implements hook_entity_revision_delete(). */
function corrected_entity_revision_delete($entity)
{
    $entity->getRevisionId();
}

/** Implements hook_ENTITY_TYPE_revision_delete() for nodes. */
function corrected_node_revision_delete($entity)
{
    $entity->getRevisionId();
}

/** Implements hook_entity_translation_insert(). */
function corrected_entity_translation_insert($translation)
{
    $translation->getUntranslated();
}

/** Implements hook_ENTITY_TYPE_translation_insert() for nodes. */
function corrected_node_translation_insert($translation)
{
    $translation->getUntranslated();
}

/** Implements hook_field_storage_config_update_forbid(). */
function corrected_field_storage_config_update_forbid($field_storage, $prior_field_storage)
{
    $field_storage->hasData();
    $prior_field_storage->hasData();
}

/** Implements hook_query_alter(). Most queries have more methods than the declared interface. */
function corrected_query_alter($query) // error: MissingParamType
{
}

/** Implements hook_query_TAG_alter() for the tag node_access. */
function corrected_query_node_access_alter($query) // error: MissingParamType
{
}

/** Implements hook_views_query_alter(). */
function corrected_views_query_alter($view, $query) // error: MissingParamType "$query"
{
    assertType('\Drupal\views\ViewExecutable', $view);
}

/** Implements hook_migrate_MIGRATION_ID_prepare_row() for the migration example. */
function corrected_migrate_example_prepare_row($row, $source) // error: MissingParamType "$source"
{
    assertType('\Drupal\migrate\Row', $row);
}

/** Implements hook_update_N(). */
function corrected_update_8001(&$sandbox)
{
    return t('Done');
}

/** Implements hook_post_update_NAME(). */
function corrected_post_update_done(&$sandbox)
{
    return t('Done');
}

/** Implements hook_schema(). Drupal also accepts an array, so the declared class is not the whole type. */
function corrected_schema() // error: MissingReturnType
{
    return [];
}

/** Implements hook_requirements(). The declared docblock has keys that are optional. */
function corrected_requirements($phase)
{
    return ['example' => ['title' => $phase]];
}
