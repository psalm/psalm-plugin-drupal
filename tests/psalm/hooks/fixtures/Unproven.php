<?php // A function gets no types if it is not clear which hook it implements

declare(strict_types=1);

// Only its name looks like a hook
function unproven_entity_insert($entity) // error: MissingParamType, MissingReturnType
{
}

/** A helper of hook_entity_insert(). */
function helper_entity_insert($entity) // error: MissingParamType, MissingReturnType
{
}

/** Implements hook_install(). Drupal calls it as another hook. */
function unproven_update_8001(&$sandbox) // error: MissingParamType, MissingReturnType
{
}

/** Implements hook_entity_presave(). Drupal does not call it, as the name of the module is missing. */
function entity_presave($entity) // error: MissingParamType, MissingReturnType
{
}

/** Implements hook_nope_update(). There is no such entity type. */
function unproven_nope_update($entity) // error: MissingParamType, MissingReturnType
{
}

/** Implements hook_ENTITY_TYPE_update(). There is no such entity type. */
function unproven_unknown_update($entity) // error: MissingParamType, MissingReturnType
{
}

/** Implements hook_nobody_declares_this(). */
function unproven_nobody_declares_this($a) // error: MissingParamType, MissingReturnType
{
}

/** Implements hook_block_view_mode_alter(). Two patterns of core match, with other types. */
function unproven_block_view_mode_alter(&$a, $b) // error: MissingParamType "$a", MissingParamType "$b", MissingReturnType
{
}

/** Implements hook_example_article_changed(). Two patterns of a module match, with other types. */
function unproven_example_article_changed($a) // error: MissingParamType, MissingReturnType
{
}

/** Implements hook_example_disputed(). The declarations of two modules differ in the second parameter. */
function unproven_example_disputed($a, $b) // error: MissingParamType "$a", MissingParamType "$b", MissingReturnType
{
}

/** Implements hook_example_disputed_example(). Only the example of one module returns a value. */
function unproven_example_disputed_example($a) // error: MissingParamType "$a", MissingReturnType
{
}

/** Implements hook_field_purge_field_storage(). The module `other` declares another type than core, which is corrected. */
function unproven_field_purge_field_storage($field_storage) // error: MissingParamType, MissingReturnType
{
}

/** Implements hook_example_disputed_missing(). Two modules declare classes that are not installed, but not the same. */
function unproven_example_disputed_missing($thing, $name) // error: MissingParamType "$thing", MissingParamType "$name", MissingReturnType
{
}

/** Implements hook_example_missing_constant(). The classes are not installed. */
function unproven_example_missing_constant($flag, $class, $name) // error: MissingParamType "$flag", MissingParamType "$class", MissingParamType "$name"
{
}
