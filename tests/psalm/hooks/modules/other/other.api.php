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
