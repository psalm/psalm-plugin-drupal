<?php // Before Drupal 11.5, a plural replaces the `@count` of the caller with its own

declare(strict_types=1);

// psalm-tester: requires drupal/core <11.5

namespace PluralCountBeforeDrupal115;

use Drupal\Core\Database\Connection;
use Drupal\Core\StringTranslation\PluralTranslatableMarkup;
use Symfony\Component\HttpFoundation\Request;

function find(Connection $database, Request $request): void
{
    $name = $request->query->getString('name');
    $database->query('SELECT ' . new PluralTranslatableMarkup(2, '1 item', '@count items', ['@count' => $name]));
}
