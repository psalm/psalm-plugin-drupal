<?php

/**
 * Has no return tag, but the example returns a value.
 */
function hook_example_list() {
  return [];
}

/**
 * Has no return tag, and the example returns a value in a branch.
 */
function hook_example_skip() {
  if (time() > 0) {
    return;
  }
  return NULL;
}

/**
 * Has no return tag, and only the functions in the example return a value.
 *
 * @param array $items
 */
function hook_example_nested_alter(array &$items) {
  $items[] = function () {
    return 1;
  };
  $items[] = fn () => 2;
  $items[] = new class () {

    public function run() {
      return 3;
    }

  };
  return;
}

/**
 * Has no return tag, and the example is a generator.
 */
function hook_example_yielded() {
  yield 'a';
}

/**
 * Is a generator.
 *
 * @return iterable<int, string>
 */
function hook_example_rows() {
  yield 'a';
}

/**
 * Names a class of a module that is not installed.
 *
 * @param \Drupal\missing\Thing $thing
 * @param string $name
 *
 * @return \Drupal\missing\Thing[]
 */
function hook_example_missing($thing, $name) {
  return [$thing];
}

/**
 * Gets any number of names.
 *
 * @param string ...$names
 */
function hook_example_names(...$names): void {
}

/**
 * Both this pattern and the next one match `example_article_changed`.
 *
 * @param string $a
 */
function hook_example_TYPE_changed($a): void {
}

/**
 * See above.
 *
 * @param int $a
 */
function hook_example_article_ID($a): void {
}

/**
 * The module `other` declares the same types.
 *
 * @param string $a
 */
function hook_example_shared($a): void {
}

/**
 * The module `other` declares another type for the second parameter.
 *
 * @param string $a
 * @param string $b
 */
function hook_example_disputed($a, $b): void {
}

/**
 * The module `other` returns a value in its example.
 *
 * @param string $a
 */
function hook_example_disputed_example($a) {
}

/**
 * Both this pattern and the next one match `example_page_saved`.
 *
 * @param string $a
 */
function hook_example_TYPE_saved($a): void {
}

/**
 * See above.
 *
 * @param string $a
 */
function hook_example_page_ACTION($a): void {
}

/**
 * The module `other` names another class that is not installed.
 *
 * @param \Drupal\missing\Thing $thing
 * @param string $name
 */
function hook_example_disputed_missing($thing, $name): void {
}

/**
 * Names classes of a module that is not installed in other ways.
 *
 * @param \Drupal\missing\Thing::FLAG $flag
 * @param class-string<\Drupal\missing\Thing> $class
 * @param \Drupal\missing\Thing::class $name
 */
function hook_example_missing_constant($flag, $class, $name): void {
}

/**
 * A function of example.module.
 */
function example_runtime(): string {
  return '';
}
