<?php // A helper whose body Psalm analyzes can return input that it stored, even if it gets a literal

declare(strict_types=1);

namespace Drupal\Component\Utility;

use Drupal\Core\File\FileSystemInterface;
use Symfony\Component\HttpFoundation\Request;

final class Html
{
    /** @var array<string, string> */
    public static array $classes = [];

    public static function getClass(string $class): string
    {
        return self::$classes[$class] ?? 'none';
    }
}

function stored(FileSystemInterface $files, Request $request): void
{
    Html::$classes['Old report'] = $request->query->getString('name');
    $files->delete('public://' . Html::getClass('Old report')); // error: TaintedFile "Detected tainted file handling"
}
