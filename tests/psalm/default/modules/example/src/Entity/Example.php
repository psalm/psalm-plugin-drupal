<?php

declare(strict_types=1);

namespace Drupal\example\Entity;

use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;

/**
 * An entity type with an annotation, and with the storage that most types share.
 *
 * @ContentEntityType(
 *   id = "example",
 *   label = @Translation("Example"),
 *   handlers = {
 *     "form" = {
 *       "default" = "Drupal\Core\Entity\ContentEntityForm",
 *     },
 *   },
 *   entity_keys = {
 *     "id" = "eid",
 *     "uuid" = "uuid",
 *   },
 * )
 */
class Example extends ContentEntityBase
{
    /** @var int declared, so it is no field */
    public $weight = 0;

    public static function baseFieldDefinitions(EntityTypeInterface $entity_type)
    {
        $fields = parent::baseFieldDefinitions($entity_type);
        $fields['author'] = BaseFieldDefinition::create('entity_reference')
            ->setLabel('Author')
            ->setSetting('target_type', 'user')
            ->setRequired(true);

        return $fields;
    }
}
