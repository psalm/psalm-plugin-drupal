<?php

declare(strict_types=1);

namespace Drupal\example\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\example\Field\MergingBaseFieldDefinition;

#[ContentEntityType(id: 'example_shelf', label: new TranslatableMarkup('Shelf'), entity_keys: ['id' => 'id', 'bundle' => 'shop'])]
abstract class Shelf extends ContentEntityBase
{
    private const DIRECTIONS = ['AllowedValues' => ['choices' => ['North', 'South']]];
    private const TITLE = 'title';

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
        $fields['constant_last'] = BaseFieldDefinition::create('link')
            ->addPropertyConstraints('title', ['AllowedValues' => ['choices' => ['North', 'South']]])
            ->setPropertyConstraints('title', ['Length' => ['max' => 32]])
            ->addPropertyConstraints('title', self::DIRECTIONS);
        $fields['constant_name_last'] = BaseFieldDefinition::create('link')
            ->addPropertyConstraints('title', ['AllowedValues' => ['choices' => ['North', 'South']]])
            ->setPropertyConstraints('title', ['Length' => ['max' => 32]])
            ->setPropertyConstraints(self::TITLE, ['AllowedValues' => ['choices' => ['North', 'South']]]);
        $fields['other_case_last'] = BaseFieldDefinition::create('link')
            ->addPropertyConstraints('title', ['AllowedValues' => ['choices' => ['North', 'South']]])
            ->setPropertyConstraints('title', ['Length' => ['max' => 32]])
            ->SetPropertyConstraints('title', ['AllowedValues' => ['choices' => ['North', 'South']]]);
        $setter = 'setPropertyConstraints';
        $fields['variable_method_last'] = BaseFieldDefinition::create('link')
            ->addPropertyConstraints('title', ['AllowedValues' => ['choices' => ['North', 'South']]])
            ->setPropertyConstraints('title', ['Length' => ['max' => 32]])
            ->{$setter}('title', self::DIRECTIONS);
        $fields['item_replaced_last'] = BaseFieldDefinition::create('link')
            ->addPropertyConstraints('title', ['AllowedValues' => ['choices' => ['North', 'South']]])
            ->setPropertyConstraints('title', ['Length' => ['max' => 32]])
            ->setItemDefinition($fields['shop']->getItemDefinition());
        $fields['replaced_by_choice'] = BaseFieldDefinition::create('link')
            ->addPropertyConstraints('title', ['AllowedValues' => ['choices' => ['North', 'South']]])
            ->setPropertyConstraints('title', ['Choice' => ['choices' => ['North', 'South']]]);
        $fields['replaced_by_normalizer'] = BaseFieldDefinition::create('link')
            ->addPropertyConstraints('title', ['AllowedValues' => ['choices' => ['North', 'South']]])
            ->setPropertyConstraints('title', ['NotBlank' => ['normalizer' => 'trim']]);
        $fields['replaced_by_any_text'] = BaseFieldDefinition::create('link')
            ->addPropertyConstraints('title', ['AllowedValues' => ['choices' => ['North', 'South']]])
            ->setPropertyConstraints('title', ['NotBlank' => [], 'Length' => ['max' => 32]]);
        $fields['emptied'] = BaseFieldDefinition::create('link')
            ->addPropertyConstraints('title', ['AllowedValues' => ['choices' => ['North', 'South']]])
            ->setPropertyConstraints('title', ['Choice' => ['choices' => ['North', 'South']]])
            ->setPropertyConstraints('title', []);
        $item = $fields['shop']->getItemDefinition();
        $fields['item_shared'] = BaseFieldDefinition::create('link')
            ->addPropertyConstraints('title', ['AllowedValues' => ['choices' => ['North', 'South']]])
            ->setItemDefinition($item)
            ->setPropertyConstraints('title', ['Length' => ['max' => 32]])
            ->setLabel((string) $item->addConstraint('ComplexData', ['properties' => ['title' => self::DIRECTIONS]])->getLabel());
        $fields['own_setter'] = MergingBaseFieldDefinition::create('link')
            ->addPropertyConstraints('title', ['AllowedValues' => ['choices' => ['North', 'South']]])
            ->setPropertyConstraints('title', ['Length' => ['max' => 32]]);
        $fields['constant_first'] = BaseFieldDefinition::create('link')
            ->addPropertyConstraints('title', ['AllowedValues' => ['choices' => ['North', 'South']]])
            ->setPropertyConstraints(self::TITLE, self::DIRECTIONS)
            ->setPropertyConstraints('title', ['Length' => ['max' => 32]]);
        $fields['whole_field'] = BaseFieldDefinition::create('string')
            ->addConstraint('AllowedValues', ['choices' => ['red', 'blue']])
            ->setPropertyConstraints('value', ['Length' => ['max' => 32]]);

        return $fields;
    }
}
