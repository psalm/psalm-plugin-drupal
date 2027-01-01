<?php // Input of a request must not reach the text of a prepared statement or of a temporary table

declare(strict_types=1);

namespace Drupal\example\SqlSinks;

use Drupal\Core\Database\Connection;
use Drupal\Core\Database\SupportsTemporaryTablesInterface;
use Symfony\Component\HttpFoundation\Request;

function prepared(Connection $database, Request $request): void
{
    $name = $request->query->getString('name');
    $database->prepareStatement("SELECT * FROM {users} WHERE name = '$name'", []); // error: TaintedSql "Detected tainted SQL"
    $database->prepareStatement('SELECT * FROM {users} WHERE name = :name', [])->execute([':name' => $name]);
}

function temporaryTables(Connection $database, SupportsTemporaryTablesInterface $tables, Request $request): void
{
    $name = $request->query->getString('name');
    $tables->queryTemporary("SELECT * FROM {users} WHERE name = '$name'"); // error: TaintedSql "Detected tainted SQL"
    $tables->queryTemporary('SELECT * FROM {users} WHERE name = :name', [':name' => $name]);

    // Search API stores the results of a search like this
    $select = $database->select('users', 'u');
    $select->condition('u.name', $name);
    $tables->queryTemporary((string) $select, $select->getArguments());
}
