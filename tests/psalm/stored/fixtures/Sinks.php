<?php // Stored text is reported in HTML only, and not after an escape

declare(strict_types=1);

namespace Drupal\example\Sinks;

use Drupal\Component\Render\FormattableMarkup;
use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\Xss;
use Drupal\Core\Database\Connection;
use Drupal\Core\Render\Markup;
use Drupal\file\FileInterface;
use Drupal\node\NodeInterface;
use Symfony\Component\HttpFoundation\Response;

function html(NodeInterface $node): Response
{
    $title = (string) $node->label();
    Markup::create('<b>' . $title . '</b>'); // error: TaintedStoredHtml
    new FormattableMarkup($title, []); // error: TaintedStoredHtml
    new Response((string) t($title)); // error: TaintedStoredHtml
    echo $title; // error: TaintedStoredHtml

    return new Response('<h1>' . $title . '</h1>'); // error: TaintedStoredHtml
}

/** @return list<array<string, mixed>> */
function escaped(NodeInterface $node): array
{
    $title = (string) $node->label();
    Markup::create(Html::escape($title));
    Markup::create(Xss::filter($title));
    Markup::create(htmlspecialchars($title));
    new FormattableMarkup('<b>@title</b>', ['@title' => $title]);
    echo t('Read @title', ['@title' => $title]);

    return [
        ['#plain_text' => $title],
        ['#markup' => $title],
    ];
}

function no_html(NodeInterface $node, Connection $database, FileInterface $file): void
{
    file_get_contents((string) $file->getFileUri());
    // Psalm gives decoded input all its taints back
    $database->query(html_entity_decode((string) $node->label()));
}
