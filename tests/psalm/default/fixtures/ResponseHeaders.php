<?php // The server sets the headers of a response: they are not input, those of a request are

declare(strict_types=1);

namespace Drupal\example\ResponseHeaders;

use Drupal\Core\Cache\CacheableResponse;
use Drupal\Core\Render\HtmlResponse;
use Symfony\Component\HttpFoundation\HeaderBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/** @return list<Response> */
function responseHeaders(Response $response, ResponseHeaderBag $headers, HtmlResponse $html, CacheableResponse $cacheable): array
{
    return [
        new Response($response->headers->get('X-Name')),
        new Response($headers->get('X-Name')),
        new Response($html->headers->get('X-Name')),
        new Response($cacheable->headers->get('X-Name')),
    ];
}

/** @return list<Response> */
function requestHeaders(Request $request, HeaderBag $headers): array
{
    return [
        new Response($request->headers->get('X-Name')), // error: TaintedHtml "Detected tainted HTML"
        new Response($headers->get('X-Name')), // error: TaintedHtml "Detected tainted HTML"
    ];
}

/**
 * Without the header, get() returns the default
 *
 * @return list<Response>
 */
function defaults(Request $request, Response $response): array
{
    return [
        new Response($response->headers->get('X-Name', $request->headers->get('X-Name'))), // error: TaintedHtml "Detected tainted HTML"
        new Response($response->headers->get('X-Name', 'text')),
        new Response($response->headers->get('X-Name')),
    ];
}
