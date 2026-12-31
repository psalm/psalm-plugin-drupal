<?php // Since Symfony 8.1, the headers of a Response may also be a ResponseHeaderBag

declare(strict_types=1);

// psalm-tester: requires symfony/http-foundation ^8.1

namespace HeadersSinceSymfony81;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

function page(Request $request): Response
{
    return new Response($request->query->getString('q'), 200, new ResponseHeaderBag()); // error: TaintedHtml "Detected tainted HTML"
}
