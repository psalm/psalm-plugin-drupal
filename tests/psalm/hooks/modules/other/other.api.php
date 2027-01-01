<?php

/**
 * As in the module `example`.
 *
 * @param string $a
 */
function hook_example_shared($a): void {
}

/**
 * Unlike in the module `example`.
 *
 * @param string $a
 * @param int $b
 */
function hook_example_disputed($a, $b): void {
}

/**
 * Unlike in the module `example`.
 *
 * @param string $a
 */
function hook_example_disputed_example($a) {
  return $a;
}

/**
 * Unlike in the module `example`.
 *
 * @param \Drupal\missing\OtherThing $thing
 * @param string $name
 */
function hook_example_disputed_missing($thing, $name): void {
}

/**
 * Unlike in core.
 *
 * @param string $field_storage
 */
function hook_field_purge_field_storage($field_storage): void {
}
