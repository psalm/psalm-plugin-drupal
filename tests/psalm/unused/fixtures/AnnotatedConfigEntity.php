<?php // config_export in an annotation

declare(strict_types=1);

namespace Drupal\example\Entity;

use Drupal\Core\Config\Entity\ConfigEntityBase;

/**
 * @ConfigEntityType(
 *   id = "dish",
 *   config_export = {
 *     "id",
 *     "steps" = "exported_steps",
 *   }
 * )
 */
abstract class Dish extends ConfigEntityBase
{
    public string $id = '';
    protected array $steps = [];
    public string $forgotten = ''; // error: PossiblyUnusedProperty "Dish::$forgotten"
}
