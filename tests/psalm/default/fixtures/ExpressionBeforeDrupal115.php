<?php // Before Drupal 11.5, there is no Expression, and the plugin must not declare it

declare(strict_types=1);

// psalm-tester: requires drupal/core <11.5

namespace Drupal\example\ExpressionBeforeDrupal115;

use Drupal\Core\Database\Expression;

new Expression('hits + 1'); // error: UndefinedClass "Expression"
