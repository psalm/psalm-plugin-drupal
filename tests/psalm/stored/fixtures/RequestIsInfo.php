<?php // <TaintedHtml> in psalm.xml says that the input of a request is an info here

declare(strict_types=1);

namespace Drupal\example\RequestIsInfo;

use Drupal\Core\Render\Markup;
use Drupal\node\NodeInterface;
use Symfony\Component\HttpFoundation\Request;

function stored(NodeInterface $node): void
{
    $text = (string) $node->label();
    Markup::create($text); // error: TaintedStoredHtml
}

function request(Request $request): void
{
    $text = $request->query->getString('a');
    Markup::create($text);
}
