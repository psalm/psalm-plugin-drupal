<?php // Input of a request must not reach SQL, HTML, code, files or a trusted redirect

declare(strict_types=1);

namespace Drupal\example\Taints;

use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\UrlHelper;
use Drupal\Component\Utility\Xss;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\Update;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Routing\TrustedRedirectResponse;
use Drupal\Core\Routing\UrlGeneratorInterface;
use Drupal\Core\Url;
use Drupal\Core\Utility\UnroutedUrlAssembler;
use Drupal\Core\Utility\UnroutedUrlAssemblerInterface;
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

function url(Request $request, UnroutedUrlAssemblerInterface $assembler, UnroutedUrlAssembler $core, UrlGeneratorInterface $generator): void
{
    $to = $request->query->getString('to');

    new TrustedRedirectResponse(Url::fromUri($to)->toString()); // error: TaintedRedirect "Detected tainted redirect target"
    new TrustedRedirectResponse(Url::fromUri($to)->toString(TRUE)->getGeneratedUrl()); // error: TaintedRedirect "Detected tainted redirect target"
    new TrustedRedirectResponse(Url::fromUri($to)->setAbsolute()->toString()); // error: TaintedRedirect "Detected tainted redirect target"
    new TrustedRedirectResponse($assembler->assemble($to)); // error: TaintedRedirect "Detected tainted redirect target"
    new TrustedRedirectResponse($core->assemble($to)); // error: TaintedRedirect "Detected tainted redirect target"

    // These stay on the site, or take nothing of the request into the URL string
    new TrustedRedirectResponse(Url::fromUri('base:' . $to)->toString());
    new TrustedRedirectResponse($assembler->assemble('base:' . $to));
    new TrustedRedirectResponse(Url::fromUri('internal:/' . $to)->toString());
    new TrustedRedirectResponse(Url::fromUserInput('/' . $to)->toString());
    new TrustedRedirectResponse($generator->generateFromRoute('entity.node.canonical', ['node' => $to]));
    new TrustedRedirectResponse(Url::fromUri('https://example.com')->toString());
}

function urlOfSeveralStarts(Request $request, bool $local): TrustedRedirectResponse
{
    $uri = $request->query->getString('to');
    if ($local) {
        $uri = 'base:' . $uri;
    }

    return new TrustedRedirectResponse(Url::fromUri($uri)->toString()); // error: TaintedRedirect "Detected tainted redirect target"
}

function conditionalUrl(Request $request, UnroutedUrlAssemblerInterface $assembler, bool $local): void
{
    $to = $request->query->getString('to');

    // Every arm stays on the site
    new TrustedRedirectResponse(Url::fromUri($local ? 'base:files/' . $to : 'base:node')->toString());
    new TrustedRedirectResponse($assembler->assemble(match ($request->query->getString('kind')) {
        'file' => $local ? 'base:files/' . $to : 'internal:/' . $to,
        'node' => 'base:' . $to ?: 'base:node',
        default => throw new \InvalidArgumentException(),
    }));

    new TrustedRedirectResponse(Url::fromUri($local ? 'base:' . $to : $to)->toString()); // error: TaintedRedirect "Detected tainted redirect target"
}

/** What one caller passes to a helper does not come back to another */
function helpers(FileSystemInterface $files, Request $request): void
{
    $input = $request->query->getString('name');
    $files->delete('public://' . Html::getClass($input)); // error: TaintedFile "Detected tainted file handling"
    $files->delete('public://' . Html::getClass('Old report'));
    $files->delete('public://' . Html::getId($input)); // error: TaintedFile "Detected tainted file handling"
    $files->delete('public://' . Html::getId('Old report'));
    $files->delete('public://' . Html::getUniqueId($input)); // error: TaintedFile "Detected tainted file handling"
    $files->delete('public://' . Html::getUniqueId('Old report'));
    $files->delete('public://' . Xss::filter($input)); // error: TaintedFile "Detected tainted file handling"
    $files->delete('public://' . Xss::filter('old-report'));
    $files->delete('public://' . Xss::filterAdmin($input)); // error: TaintedFile "Detected tainted file handling"
    $files->delete('public://' . Xss::filterAdmin('old-report'));
    $files->delete('public://' . UrlHelper::filterBadProtocol($input)); // error: TaintedFile "Detected tainted file handling"
    $files->delete('public://' . UrlHelper::filterBadProtocol('old-report'));
}

function files(FileSystemInterface $files, Request $request): void
{
    $files->delete($request->query->getString('file')); // error: TaintedFile "Detected tainted file handling"
}
