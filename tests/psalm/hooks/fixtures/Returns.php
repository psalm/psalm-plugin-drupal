<?php // A hook has the return type of the declaration, except if the function declares one or returns what `void` forbids

declare(strict_types=1);

use Drupal\Core\Access\AccessResult;

use function Psalm\Testing\assertType;

/** Implements hook_help(). */
function returns_help($route_name, $route_match)
{
    return ['#markup' => $route_name];
}

/** Implements hook_entity_access(). */
function returns_entity_access($entity, $operation, $account)
{
    return AccessResult::neutral();
}

/** Implements hook_theme(). Drupal drops NULL. */
function returns_theme($existing, $type)
{
    if ($type === 'module') {
        return ['a' => []];
    }
}

/** Implements hook_library_info_build(). */
function returns_library_info_build()
{
    if (random_int(0, 1) === 1) {
        return;
    }

    return ['a' => []];
}

/** Implements hook_token_info(). */
function returns_token_info()
{
}

/** Implements hook_views_data(). */
function returns_views_data() // error: InvalidReturnType
{
    return 5; // error: InvalidReturnStatement
}

/** Implements hook_example_rows(). */
function returns_example_rows()
{
    yield 'x';
}

/** Implements hook_cron(). The closures return a value, the hook does not. */
function returns_cron()
{
    $low = static fn(): int => random_int(0, 1);
    $high = static function (): int {
        return random_int(1, 2);
    };
    if ($low() === $high()) {
        return;
    }
}

/** Implements hook_cron(). */
function returns_null_cron() // error: MissingReturnType
{
    return null;
}

/** Implements hook_migrate_prepare_row(). Drupal skips the row, although the declaration has `void`. */
function returns_migrate_prepare_row($row, $source, $migration) // error: MissingParamType "$source", MissingReturnType
{
    return false;
}

/** Implements hook_rebuild(). */
function returns_rebuild() // error: MissingReturnType
{
    yield 1;
}

/** Implements hook_example_list(). The declaration forgets the return tag. */
function returns_example_list() // error: MissingReturnType
{
}

/** Implements hook_example_skip(). */
function returns_example_skip() // error: MissingReturnType
{
}

/** Implements hook_example_yielded(). */
function returns_example_yielded() // error: MissingReturnType
{
}

/** Implements hook_example_missing(). */
function returns_example_missing() // error: MissingReturnType
{
    return [];
}

/** Implements hook_example_nested_alter(). Only functions in the example return a value. */
function returns_example_nested_alter(&$items)
{
}

/** Implements hook_entity_operation(). */
function returns_entity_operation(): ?array // error: LessSpecificReturnType
{
    return [];
}

/**
 * Implements hook_node_grants().
 *
 * @return int
 */
function returns_node_grants()
{
    return 1;
}

/**
 * Implements hook_node_grants().
 *
 * @psalm-return 1
 */
function returns_more_node_grants()
{
    return 1;
}

/**
 * Implements hook_node_grants().
 *
 * @return mixed
 */
function returns_mixed_node_grants()
{
    return 1;
}

/** Not a hook */
function returns_nothing(): ?int // error: LessSpecificReturnType
{
    return 1;
}

/** Implements hook_entity_bundle_info(). */
function returns_entity_bundle_info()
{
    $closure = static function (): ?int { // error: LessSpecificReturnType
        return 1;
    };

    return ['a' => [$closure()]];
}

assertType('1', returns_more_node_grants());
assertType('int', returns_node_grants());
// The caller knows whether the function returns something, so NULL is no problem here
assertType('array|null', returns_theme([], 'module'));
$theme = returns_theme([], 'module');
echo count($theme);
