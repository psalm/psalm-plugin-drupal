<?php // Input of a request must not reach SQL, HTML, code, files or a trusted redirect

declare(strict_types=1);

namespace Drupal\example\Taints;

use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\Xss;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\Update;
use Drupal\Core\Database\SupportsTemporaryTablesInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Routing\TrustedRedirectResponse;
use Symfony\Component\HttpFoundation\Request;

function database(Connection $database, Request $request): void
{
    $name = $request->query->getString('name');
    $database->query("SELECT * FROM {users} WHERE name = '$name'"); // error: TaintedSql "Detected tainted SQL"
    $database->query('SELECT * FROM {users} WHERE name = :name', [':name' => $name]);

    $select = $database->select('users', 'u');
    $select->addExpression("MAX($name)"); // error: TaintedSql "Detected tainted SQL"
    $select->where("u.name = '$name'"); // error: TaintedSql "Detected tainted SQL"
    $select->condition('u.name', $name);
    $select->addJoin('LEFT', 'users', 'm', "m.name = '$name'"); // error: TaintedSql "Detected tainted SQL"
    $select->addJoin($name, 'users', 'm', 'm.uid = u.uid'); // error: TaintedSql "Detected tainted SQL"
    $select->addJoin('LEFT', 'users', 'm', 'm.name = :name', [':name' => $name]);

    $database->update('users')->expression('score', "score + $name"); // error: TaintedSql "Detected tainted SQL"
    $database->update('users')->expression('score', 'score + :score', [':score' => $name]);
    $database->update('users')->expression('score', $select);
    $database->merge('users')->expression('score', "score + $name"); // error: TaintedSql "Detected tainted SQL"
    $database->merge('users')->expression('score', 'score + :score', [':score' => $name]);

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

/** The stub keeps the properties that the constructor sets */
final class UpdateUsers extends Update
{
    public function __construct(Connection $database)
    {
        parent::__construct($database, 'users');
    }
}

function html(Request $request): void
{
    $text = (string) $request->request->get('text');
    Markup::create($text); // error: TaintedHtml "Detected tainted HTML"
    Markup::create(Html::escape($text));
    Markup::create(Xss::filter($text));
}

/** @return array<string, mixed> */
function render(Request $request): array
{
    $text = $request->query->getString('text');

    return [
        // The renderer filters it
        'markup' => ['#markup' => $text],
        'template' => ['#type' => 'inline_template', '#template' => $text], // error: TaintedEval "Detected tainted code passed to eval or similar"
        'context' => ['#type' => 'inline_template', '#template' => '{{ text }}', '#context' => ['text' => $text]],
        'callback' => ['#pre_render' => [$text]], // error: TaintedCallable "Detected tainted text"
    ];
}

function redirect(Request $request): TrustedRedirectResponse
{
    return new TrustedRedirectResponse($request->query->getString('to')); // error: TaintedRedirect "Detected tainted redirect target"
}

function files(FileSystemInterface $files, Request $request): void
{
    $files->delete($request->query->getString('file')); // error: TaintedFile "Detected tainted file handling"
}
