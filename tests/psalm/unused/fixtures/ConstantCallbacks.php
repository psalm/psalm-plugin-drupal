<?php // The name of the service before `:method` can be a constant

declare(strict_types=1);

namespace Drupal\example\Hook;

use Drupal\Core\Hook\Attribute\Hook;

final class Resource
{
    public function byStatic(): void {}

    public function bySelf(): void {}

    public function byClass(): void {}

    public function add(): void {}

    public function remove(): void {}

    /** Only a constant that names no service names it */
    public function forgotten(): void {} // error: PossiblyUnusedMethod "Resource::forgotten"
}

interface Names
{
    public const string RESOURCE = 'example.resource';
}

/** Psalm does not tell the value of `static::RESOURCE`, as the class is not final */
abstract class ResourceHooksBase
{
    public const string RESOURCE = 'example.resource';
    public const string UNKNOWN = 'example.unknown';

    #[Hook('page_top')]
    public function pageTop(bool $is_new): array
    {
        $methods = ['POST' => 'add', 'DELETE' => 'remove'];

        return [
            static::RESOURCE . ':byStatic',
            self::RESOURCE . ':bySelf',
            Names::RESOURCE . ':byClass',
            static::RESOURCE . ":{$methods[$is_new ? 'POST' : 'DELETE']}",
            static::UNKNOWN . ':forgotten',
        ];
    }
}

final class ResourceHooks extends ResourceHooksBase {}
