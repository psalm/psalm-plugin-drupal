<?php // Core gets the context providers from the container by an ID that it does not know

declare(strict_types=1);

namespace Drupal\Core\Plugin\Context;

interface ContextProviderInterface
{
    /**
     * @param string[] $unqualified_context_ids
     * @return array<string, object>
     */
    public function getRuntimeContexts(array $unqualified_context_ids): array;

    /** @return array<string, object> */
    public function getAvailableContexts(): array;

    public function forgotten(): void; // error: PossiblyUnusedMethod "ContextProviderInterface::forgotten"
}

/** The class of core that calls them */
final class LazyContextRepository {}
