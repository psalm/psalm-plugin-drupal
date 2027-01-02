<?php

declare(strict_types=1);

namespace Drupal\example\Plugin\Field\FieldType;

use Drupal\Core\Field\Attribute\FieldType;
use Drupal\Core\Field\Plugin\Field\FieldType\StringLongItem;
use Drupal\Core\StringTranslation\TranslatableMarkup;

#[FieldType(id: 'example_note', label: new TranslatableMarkup('Note'))]
final class NoteItem extends StringLongItem
{
    #[\Override]
    public function getString(): string
    {
        return 'Note: ' . parent::getString();
    }
}
