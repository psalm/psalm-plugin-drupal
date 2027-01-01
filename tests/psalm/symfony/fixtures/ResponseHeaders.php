<?php // With the Symfony plugin too, the headers of a response are not input, those of a request are

declare(strict_types=1);

namespace Drupal\example\ResponseHeaders;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/** @return list<Response> */
function headers(Request $request, Response $response): array
{
    return [
        new Response($response->headers->get('X-Name')),
        new Response($request->headers->get('X-Name')), // error: TaintedHtml "Detected tainted HTML"
    ];
}
