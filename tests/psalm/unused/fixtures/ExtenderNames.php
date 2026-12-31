<?php // extend() knows the extenders of core when only a string names them

// No fixture of this suite may name them with ::class, as Psalm would scan them for that

declare(strict_types=1);

namespace ExtenderNames;

use Drupal\Core\Database\Query\Select;

function names(Select $select): void
{
    // error: ArgumentTypeCoercion
    $pager = $select->extend('Drupal\Core\Database\Query\PagerSelectExtender');
    $pager->limit(50);
    // error: ArgumentTypeCoercion
    $pager->extend('Drupal\Core\Database\Query\TableSortExtender')->orderByHeader([]);
}
