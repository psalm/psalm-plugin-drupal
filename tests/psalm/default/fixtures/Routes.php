<?php // A parameter of a route is text of the URL

declare(strict_types=1);

namespace Drupal\example\Controller;

use Drupal\Component\Utility\Html;
use Drupal\Core\Render\Markup;

final class HelloController
{
    public function hello(string $name, int $count, string $item): void
    {
        Markup::create($name); // error: TaintedHtml "Detected tainted HTML"
        Markup::create(Html::escape($name));
        Markup::create((string) $count);
        Markup::create($item);
    }

    /** Only for administrators */
    public function admin(string $name): void
    {
        Markup::create($name);
    }

    /** Not a controller of a route */
    public function other(string $name): void
    {
        Markup::create($name);
    }
}

/** The routes name it as a service */
final class ReportServiceController
{
    public function build(string $name, string $item): void
    {
        Markup::create($name); // error: TaintedHtml "Detected tainted HTML"
        Markup::create($item);
    }

    public function title(string $name): void
    {
        Markup::create($name); // error: TaintedHtml "Detected tainted HTML"
    }

    /** Only for administrators */
    public function admin(string $name): void
    {
        Markup::create($name);
    }

    public function singleColon(string $name): void
    {
        Markup::create($name); // error: TaintedHtml "Detected tainted HTML"
    }
}

/** A service has the name of this class, but the route names the class */
final class NamedController
{
    public static function build(string $name): void
    {
        Markup::create($name); // error: TaintedHtml "Detected tainted HTML"
    }
}

/** The class of that service, which no route calls */
final class OtherController
{
    public static function build(string $name): void
    {
        Markup::create($name);
    }
}
