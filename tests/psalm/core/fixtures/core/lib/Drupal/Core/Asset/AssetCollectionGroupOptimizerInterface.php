<?php // Core calls the method on a property that it declares with another interface

declare(strict_types=1);

namespace Drupal\Core\Asset;

interface AssetCollectionGroupOptimizerInterface
{
    public function optimizeGroup(array $group): string;

    public function forgotten(): void; // error: PossiblyUnusedMethod "AssetCollectionGroupOptimizerInterface::forgotten"
}
