<?php // Core gets the cache contexts from the container by a name that it builds

declare(strict_types=1);

namespace Drupal\Core\Cache\Context;

interface CalculatedCacheContextInterface
{
    public static function getLabel(): string;

    public function getContext(?string $parameter = null): string;

    public function getCacheableMetadata(?string $parameter = null): object;

    public function forgotten(): void; // error: PossiblyUnusedMethod "CalculatedCacheContextInterface::forgotten"
}

/** The class of core that calls them */
final class CacheContextsManager {}
