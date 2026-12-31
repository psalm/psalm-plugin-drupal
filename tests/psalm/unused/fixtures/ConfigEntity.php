<?php // Drupal exports the properties of a configuration entity that config_export names

declare(strict_types=1);

namespace Drupal\example\Entity;

use Drupal\Core\Config\Entity\ConfigEntityBase;
use Drupal\Core\Entity\Attribute\ConfigEntityType;

abstract class RecipeBase extends ConfigEntityBase
{
    protected string $inherited = '';
}

#[ConfigEntityType(
    id: 'recipe',
    config_export: [
        'id',
        'inherited',
        'steps' => 'exported_steps',
        Recipe::LABEL,
        self::COLOR => 'shade',
        // 'draft',
    ],
)]
abstract class Recipe extends RecipeBase
{
    private const LABEL = 'label';
    private const COLOR = 'color';

    public string $label = '';
    public string $color = '';
    public string $draft = ''; // error: PossiblyUnusedProperty "Recipe::$draft"
    public string $id = '';
    protected array $steps = [];
    public array $exported_steps = []; // error: PossiblyUnusedProperty "Recipe::$exported_steps"
    public string $forgotten = ''; // error: PossiblyUnusedProperty "Recipe::$forgotten"
}
