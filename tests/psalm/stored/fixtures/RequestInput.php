<?php // The input of a request stays TaintedHtml, also where stored text reaches the same place

declare(strict_types=1);

namespace Drupal\example\RequestInput;

use Drupal\Core\Render\Markup;
use Drupal\node\NodeInterface;
use Symfony\Component\HttpFoundation\Request;

function alone(Request $request): void
{
    Markup::create($request->query->getString('a')); // error: TaintedHtml
}

function both(NodeInterface $node, Request $request, bool $flag): void
{
    Markup::create((string) $node->label() . $request->query->getString('a')); // error: TaintedHtml
    Markup::create($request->query->getString('a') . (string) $node->label()); // error: TaintedHtml
    $stored_first = $flag ? (string) $node->label() : $request->query->getString('a');
    Markup::create($stored_first); // error: TaintedHtml
    $request_first = $flag ? $request->query->getString('a') : (string) $node->label();
    Markup::create($request_first); // error: TaintedHtml
}

// Stored text is fewer calls away from the place than the request, before and after it in the code

function show_stored_first(string $text): void
{
    Markup::create($text); // error: TaintedHtml
}

function show_request_first(string $text): void
{
    Markup::create($text); // error: TaintedHtml
}

function stored(NodeInterface $node): void
{
    show_stored_first((string) $node->label());
}

function request(Request $request): void
{
    show_stored_first(far($request));
    show_request_first(far($request));
}

function stored_later(NodeInterface $node): void
{
    show_request_first((string) $node->label());
}

function far(Request $request): string
{
    return farther($request) . 'a';
}

function farther(Request $request): string
{
    return $request->query->getString('a') . 'b';
}
