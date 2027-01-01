<?php // Attribute escapes the values it prints, a name and a URL from input stay dangerous

declare(strict_types=1);

namespace Drupal\example\Attributes;

use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Database\Connection;
use Drupal\Core\Render\Markup;
use Drupal\Core\Template\Attribute;
use Symfony\Component\HttpFoundation\Request;

final class LinkAttributes extends Attribute
{
}

function values(Request $request, int $delta, string $unknown): void
{
    $title = $request->query->getString('title');
    $attributes = new Attribute(['title' => $title]);
    $attributes['class'] = [$title];
    $attributes['title'] = $title;
    $attributes['data-item-' . $delta] = $title;
    $attributes[$unknown] = $title;
    $attributes->setAttribute('alt', $title)->addClass($title);
    $attributes->setAttribute('data-item-' . $delta, $title);
    $attributes->setAttribute($unknown, $title);
    Markup::create('<div' . $attributes . '></div>');
    Markup::create("<div$attributes></div>");
    Markup::create((string) $attributes);
    Markup::create($attributes->__toString());
    echo $attributes;
}

function names(Request $request): void
{
    $name = $request->query->getString('name');
    $attributes = new Attribute();
    $attributes[$name] = 'x'; // error: TaintedHtmlAttribute "Detected tainted unquoted attribute value"
    $attributes->setAttribute('data-' . $name, 'x'); // error: TaintedHtmlAttribute "Detected tainted unquoted attribute value"
    // Escaping keeps a space
    $attributes->setAttribute('data-' . Html::escape($name), 'x'); // error: TaintedHtmlAttribute "Detected tainted unquoted attribute value"
    $attributes[Html::getClass($name)] = 'x';
    $attributes[Html::getId($name)] = 'x';
    $attributes[Html::getUniqueId($name)] = 'x';
}

function urls(Request $request): void
{
    $url = $request->query->getString('url');
    $link = new Attribute();
    $link['href'] = $url; // error: TaintedUrlScheme "Detected tainted URL scheme"
    $link['HREF'] = $url; // error: TaintedUrlScheme "Detected tainted URL scheme"
    $link['xlink:href'] = $url; // error: TaintedUrlScheme "Detected tainted URL scheme"
    $link->setAttribute('src', $url); // error: TaintedUrlScheme "Detected tainted URL scheme"
    $link->setAttribute(value: $url, attribute: 'formAction'); // error: TaintedUrlScheme "Detected tainted URL scheme"
    $link['action'] = Html::escape($url); // error: TaintedUrlScheme "Detected tainted URL scheme"
    $subclass = new LinkAttributes();
    $subclass['href'] = $url; // error: TaintedUrlScheme "Detected tainted URL scheme"
    $link['href'] = UrlHelper::filterBadProtocol($url);
    $link->setAttribute('src', UrlHelper::filterBadProtocol($url));
    // Core drops the ':' of the input
    $link['href'] = Html::getClass($url) . '.html';
    $link['href'] = Html::getId($url) . '.html';
    $link['href'] = Html::getUniqueId($url) . '.html';
    // Core drops the keys, so the first item decides the scheme
    $link['href'] = ['https://example.com/', $url];
    $link['href '] = $url; // error: TaintedUrlScheme "Detected tainted URL scheme"
    templated([$url]);
    templatedString($url);
}

/**
 * @template T of array<string>
 * @param T $urls
 */
function templated(array $urls): void
{
    $link = new Attribute();
    $link['href'] = $urls;
}

/**
 * @template T of string
 * @param T $url
 */
function templatedString(string $url): void
{
    $link = new Attribute();
    $link['href'] = $url; // error: TaintedUrlScheme "Detected tainted URL scheme"
}

function others(Connection $database, Request $request): void
{
    $title = $request->query->getString('title');
    Markup::create('<div title="' . $title . '"></div>'); // error: TaintedHtml "Detected tainted HTML"
    $attributes = new Attribute();
    $attributes['title'] = $title;
    $database->query('SELECT ' . $attributes); // error: TaintedSql "Detected tainted SQL"
}
