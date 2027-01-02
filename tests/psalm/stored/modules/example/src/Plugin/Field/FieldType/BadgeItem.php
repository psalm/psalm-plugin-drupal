<?php

declare(strict_types=1);

namespace Drupal\example\Plugin\Field\FieldType;

use Drupal\Component\Utility\Html;
use Drupal\Core\Field\Attribute\FieldType;
use Drupal\Core\Field\Plugin\Field\FieldType\StringItem;
use Drupal\Core\StringTranslation\TranslatableMarkup;

#[FieldType(id: 'example_badge', label: new TranslatableMarkup('Badge'))]
final class BadgeItem extends StringItem
{
    #[\Override]
    public function getString(): string
    {
        return Html::escape(parent::getString());
    }

    /** @return array{value: string} */
    #[\Override]
    public function getValue(): array
    {
        return ['value' => 'badge'];
    }
}
