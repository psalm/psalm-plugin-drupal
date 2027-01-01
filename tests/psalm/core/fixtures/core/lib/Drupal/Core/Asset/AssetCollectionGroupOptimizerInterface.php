<?php // Only the controller of the system module calls the method, and it is not analyzed here

declare(strict_types=1);

namespace Drupal\Core\Asset;

interface AssetCollectionGroupOptimizerInterface
{
    public function optimizeGroup(array $group): string; // error: PossiblyUnusedMethod "AssetCollectionGroupOptimizerInterface::optimizeGroup"
}
