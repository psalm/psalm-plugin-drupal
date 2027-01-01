<?php // The content of a response is HTML, unless its constructor gets a type no browser shows as HTML, or an attachment

declare(strict_types=1);

namespace Drupal\example\Responses;

use Drupal\Core\Cache\CacheableJsonResponse;
use Drupal\Core\Cache\CacheableResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class Download extends Response
{
}

/** The arguments are not those of a response */
final class Page extends Response
{
    /** @param array<string, string> $data */
    public function __construct(string $title, int $status, array $data)
    {
        echo $title; // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
        parent::__construct('', $status, $data);
    }
}

/** @return list<Response> */
function safeTypes(Request $request): array
{
    $text = $request->query->getString('text');

    return [
        new Response($text, 200, ['Content-Type' => 'text/plain']),
        new Response($text, 200, ['content-TYPE' => 'Text/CSV; charset=utf-8']),
        new Response($text, 200, ['content-type' => 'text/css']),
        new Response($text, 200, ['Content-Type' => 'text/csv; delimiter=","']),
        new Response($text, 200, ['Content-Type' => 'text/csv; delimiter=";"; enclosure="\""']),
        new Response($text, 200, ['Content-Type' => 'application/pdf; name="24\" poster.pdf"']),
        new Response($text, 200, ['X-Text' => 'x', 'Content-Type' => ['application/json']]),
        new \Symfony\Component\HttpFoundation\Response($text, headers: ['Content-Type' => 'APPLICATION/PDF']),
        new Response(headers: ['Content-Type' => 'text/plain'], content: $text),
        new CacheableResponse($text, 200, ['Content-Type' => 'text/plain']),
        new Download($text, 200, ['Content-Type' => 'text/plain']),
    ];
}

/**
 * @param array<string, string> $headers
 * @param list{int} $status
 * @return list<Response>
 */
function otherTypes(Request $request, string $type, array $headers, array $status): array
{
    $text = $request->query->getString('text');

    return [
        new Response($text), // error: TaintedHtml "Detected tainted HTML"
        new CacheableResponse($text), // error: TaintedHtml "Detected tainted HTML"
        new Response($text, 200, ['X-Text' => 'text/plain']), // error: TaintedHtml "Detected tainted HTML"
        new Response($text, 200, ['Content-Type' => 'text/html']), // error: TaintedHtml "Detected tainted HTML"
        new Response($text, 200, ['Content-Type' => 'image/svg+xml']), // error: TaintedHtml "Detected tainted HTML"
        new Response($text, 200, ['Content-Type' => 'application/xml']), // error: TaintedHtml "Detected tainted HTML"
        new Response($text, 200, ['Content-Type' => 'text/plain, text/html']), // error: TaintedHtml "Detected tainted HTML"
        new Response($text, 200, ['Content-Type' => 'text/plain; a, text/html']), // error: TaintedHtml "Detected tainted HTML"
        new Response($text, 200, ['Content-Type' => 'text/plain; a="\"", text/html']), // error: TaintedHtml "Detected tainted HTML"
        new Response($text, 200, ['Content-Type' => 'text/plain; a="\"", text/html"']), // error: TaintedHtml "Detected tainted HTML"
        // Symfony sends the name with the underscore, which no browser reads
        new Response($text, 200, ['content_type' => 'text/css']), // error: TaintedHtml "Detected tainted HTML"
        new Response($text, 200, ['Content-Type' => ['text/plain', 'text/html']]), // error: TaintedHtml "Detected tainted HTML"
        new Response($text, 200, ['Content-Type' => $type]), // error: TaintedHtml "Detected tainted HTML"
        new Response($text, 200, $headers), // error: TaintedHtml "Detected tainted HTML"
        new Response($text, 200, ['Content-Type' => 'text/plain', ...$headers]), // error: TaintedHtml "Detected tainted HTML"
        new Response($text, 200, ['Content-Type' => 'text/plain', $type => 'text/html']), // error: TaintedHtml "Detected tainted HTML"
        new Response($text, 200, ['Content-Type' => 'text/plain', 'content_type' => 'text/html']), // error: TaintedHtml "Detected tainted HTML"
        new Response($text, 200, ['Content-Type' => 'text/html', 'content-type' => 'text/plain']), // error: TaintedHtml "Detected tainted HTML"
        new Response($text, ...$status, headers: ['Content-Type' => 'text/plain']), // error: TaintedHtml "Detected tainted HTML"
        new Page($text, 200, ['Content-Type' => 'text/plain']),
    ];
}

/** @return list<Response> */
function attachments(Request $request): array
{
    $text = $request->query->getString('text');
    $name = 'report.html';

    return [
        new Response($text, 200, ['Content-Disposition' => 'attachment']),
        new Response($text, 200, ['content-disposition' => ['ATTACHMENT; filename="a.html"']]),
        new Response($text, 200, ['Content-Disposition' => 'attachment ; filename="a.html"']),
        new Response($text, 200, ['Content-Disposition' => 'attachment ; filename="' . $name . '"']),
        new Response($text, 200, ['content_disposition' => ['ATTACHMENT; filename="a.html"']]), // error: TaintedHtml "Detected tainted HTML"
        new Response($text, 200, ['Content-Type' => 'text/html', 'Content_Disposition' => 'attachment']), // error: TaintedHtml "Detected tainted HTML"
        new Response($text, 200, ['Content-Type' => 'text/html', 'Content-Disposition' => 'attachment']),
        new Response($text, 200, ['Content-Disposition' => 'attachment; filename="' . $name . '"']),
        new Response($text, 200, ['Content-Disposition' => "attachment; filename=\"$name\""]),
        new Response($text, 200, ['Content-Disposition' => 'inline']), // error: TaintedHtml "Detected tainted HTML"
        new Response($text, 200, ['Content-Disposition' => 'attachments']), // error: TaintedHtml "Detected tainted HTML"
        new Response($text, 200, ['Content-Disposition' => 'attachment' . $name]), // error: TaintedHtml "Detected tainted HTML"
        new Response($text, 200, ['Content-Disposition' => "attachment$name"]), // error: TaintedHtml "Detected tainted HTML"
        new Response($text, 200, ['Content-Disposition' => "$name; attachment;"]), // error: TaintedHtml "Detected tainted HTML"
        new Response($text, 200, ['Content-Disposition' => HeaderUtils::makeDisposition('attachment', $name)]), // error: TaintedHtml "Detected tainted HTML"
        new Response($text, 200, ['Content-Disposition' => 'attachment', 'content-disposition' => 'inline']), // error: TaintedHtml "Detected tainted HTML"
    ];
}

/** Only the content of that response is no HTML */
function onlyContent(Request $request): void
{
    $text = $request->query->getString('text');
    echo $text; // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
    new Response($html = $text, 200, ['Content-Type' => 'text/plain']);
    echo $html; // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
    echo $text; // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"

    $csv = $request->query->getString('csv');
    new Response($csv .= "\n", 200, ['Content-Type' => 'text/csv']);
    echo $csv; // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}

function nested(Request $request): Response
{
    $text = $request->query->getString('text');

    return new Response((string) new Response($text), 200, ['Content-Type' => 'text/plain']); // error: TaintedHtml "Detected tainted HTML"
}

function json(Request $request, Response $response): void
{
    $json = $request->query->getString('json');
    new JsonResponse($json);
    new JsonResponse($json, json: true);
    new CacheableJsonResponse($json);
    JsonResponse::fromJsonString($json)->setData($json)->setJson($json)->setContent($json);
    CacheableJsonResponse::fromJsonString($json)->setContent($json);
    $response->setContent($json); // error: TaintedHtml "Detected tainted HTML"
}
