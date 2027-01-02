<?php // A parameter of a route is text of the URL, also in the callback that `_custom_access` names

declare(strict_types=1);

namespace Drupal\example\Access;

use Drupal\Core\Render\Markup;

final class PageAccess
{
    /** The controller of the same route */
    public function view(string $slug): void
    {
        Markup::create($slug); // error: TaintedHtml "Detected tainted HTML"
    }

    public static function check(string $slug, int $page, string $item, string $other = ''): void
    {
        Markup::create($slug); // error: TaintedHtml "Detected tainted HTML"
        Markup::create($page);
        Markup::create($item);
        Markup::create($other);
    }

    public function mixedSlug(mixed $slug): void
    {
        Markup::create($slug); // error: TaintedHtml "Detected tainted HTML"
    }

    /** Only for administrators */
    public function admin(string $slug): void
    {
        Markup::create($slug);
    }

    /** Runs before the permission is checked */
    public function beforePermission(string $slug): void
    {
        Markup::create($slug); // error: TaintedHtml "Detected tainted HTML"
    }

    /** Only for administrators */
    public function afterPermission(string $slug): void
    {
        Markup::create($slug);
    }

    /** No route names it */
    public function unnamed(string $slug): void
    {
        Markup::create($slug);
    }
}

/** The routes name it as a service */
final class ServiceAccess
{
    public function check(string $slug): void
    {
        Markup::create($slug); // error: TaintedHtml "Detected tainted HTML"
    }
}

/** The route names a service that no file defines */
final class UnknownServiceAccess
{
    public function check(string $slug): void
    {
        Markup::create($slug);
    }
}

/** The route names the class without a method */
final class InvokableAccess
{
    public function __invoke(string $slug): void
    {
        Markup::create($slug);
    }
}

/** A service has the name of this class, and its class is a parameter of the container */
final class ParameterAccess
{
    public function check(string $slug): void
    {
        Markup::create($slug);
    }
}

/** A service has the name of this class but another class, whose instance method Drupal may call */
final class ReplacedAccess
{
    public function check(string $slug): void
    {
        Markup::create($slug);
    }
}

/** The class of that service */
final class ReplacementAccess
{
    public function check(string $slug): void
    {
        Markup::create($slug);
    }
}

/** No service has the name of this class, so the route means the class */
final class UndeclaredAccess
{
    public function check(string $slug): void
    {
        Markup::create($slug); // error: TaintedHtml "Detected tainted HTML"
    }
}

/** An alias with a leading backslash, as core has in toolbar.services.yml, names a service of this same class */
final class AliasedAccess
{
    public static function check(string $slug): void
    {
        Markup::create($slug); // error: TaintedHtml "Detected tainted HTML"
    }
}
