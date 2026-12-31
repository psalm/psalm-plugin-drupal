<?php // Before Symfony 8.1, the headers of a Response are an array only

declare(strict_types=1);

// psalm-tester: requires symfony/http-foundation <8.1

namespace HeadersBeforeSymfony81;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

function page(Request $request): Response
{
    return new Response($request->query->getString('q')); // error: TaintedHtml "Detected tainted HTML"
}

function headers(): Response
{
    return new Response('x', 200, new ResponseHeaderBag()); // error: InvalidArgument "Argument 3"
}
