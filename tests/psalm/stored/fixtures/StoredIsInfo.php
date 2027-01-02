<?php // <PluginIssue name="TaintedStoredHtml"> in psalm.xml says that stored text is an info here

declare(strict_types=1);

namespace Drupal\example\StoredIsInfo;

use Drupal\Core\Render\Markup;
use Drupal\node\NodeInterface;
use Symfony\Component\HttpFoundation\Request;

function stored(NodeInterface $node): void
{
    $text = (string) $node->label();
    Markup::create($text);
}

function request(Request $request): void
{
    $text = $request->query->getString('a');
    Markup::create($text); // error: TaintedHtml
}
