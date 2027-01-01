<?php

declare(strict_types=1);

namespace Drupal\example\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

#[ContentEntityType(id: 'example_shelf', label: new TranslatableMarkup('Shelf'), entity_keys: ['id' => 'id', 'bundle' => 'shop'])]
abstract class Shelf extends ContentEntityBase
{
    private const DIRECTIONS = ['AllowedValues' => ['choices' => ['North', 'South']]];

    #[\Override]
    public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array
    {
        $fields = parent::baseFieldDefinitions($entity_type);
        $fields['color'] = BaseFieldDefinition::create('string')
            ->addConstraint('AllowedValues', ['choices' => ['red', 'blue']]);
        $fields['title'] = BaseFieldDefinition::create('string')
            ->setSetting('is_ascii', false)
            ->addConstraint('UniqueField')
            ->addPropertyConstraints('value', ['Length' => ['max' => 32]]);
        $fields['shop'] = BaseFieldDefinition::create('link')
            ->addPropertyConstraints('title', ['AllowedValues' => ['choices' => ['North', 'South']]]);
        $fields['replaced'] = BaseFieldDefinition::create('link')
            ->addPropertyConstraints('title', ['AllowedValues' => ['choices' => ['North', 'South']]])
            ->setPropertyConstraints('title', ['Length' => ['max' => 32]]);
        $fields['added_after'] = BaseFieldDefinition::create('link')
            ->setPropertyConstraints('title', ['Length' => ['max' => 32]])
            ->addPropertyConstraints('title', ['AllowedValues' => ['choices' => ['North', 'South']]]);
        $fields['other_replaced'] = BaseFieldDefinition::create('link')
            ->addPropertyConstraints('title', ['AllowedValues' => ['choices' => ['North', 'South']]])
            ->setPropertyConstraints('uri', ['Length' => ['max' => 32]]);
        $fields['replaced_by_constant'] = BaseFieldDefinition::create('link')
            ->addPropertyConstraints('title', ['AllowedValues' => ['choices' => ['North', 'South']]])
            ->setPropertyConstraints('title', self::DIRECTIONS);
        $fields['replaced_by_spread'] = BaseFieldDefinition::create('link')
            ->addPropertyConstraints('title', ['AllowedValues' => ['choices' => ['North', 'South']]])
            ->setPropertyConstraints('title', [...self::DIRECTIONS, 'Length' => ['max' => 32]]);
        $fields['whole_field'] = BaseFieldDefinition::create('string')
            ->addConstraint('AllowedValues', ['choices' => ['red', 'blue']])
            ->setPropertyConstraints('value', ['Length' => ['max' => 32]]);

        return $fields;
    }
}
