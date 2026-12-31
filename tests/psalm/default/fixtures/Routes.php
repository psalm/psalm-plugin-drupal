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
