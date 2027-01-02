<?php // Where the analyzed code overrides a method, its body decides

declare(strict_types=1);

namespace Drupal\example\Overrides;

use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Render\Markup;
use Drupal\example\Plugin\Field\FieldType\BadgeItem;
use Drupal\example\Plugin\Field\FieldType\NoteItem;
use Drupal\node\Entity\Node;

/** @param FieldItemListInterface<BadgeItem> $badges */
function items(BadgeItem $badge, FieldItemListInterface $badges, NoteItem $note): void
{
    Markup::create($badge->getString());
    Markup::create($badge->getValue()['value']);
    Markup::create($badges->getString());
    Markup::create($badge->value); // error: TaintedStoredHtml
    Markup::create($note->getString()); // error: TaintedStoredHtml
}

abstract class Article extends Node
{
    #[\Override]
    public function getTitle(): string
    {
        return 'Article ' . (string) parent::getTitle();
    }
}

abstract class Recipe extends Node
{
    #[\Override]
    public function getTitle(): string
    {
        return 'Recipe ' . (int) $this->id();
    }
}

abstract class Poem extends Node
{
    public function show(): void
    {
        Markup::create(self::getTitle()); // error: TaintedStoredHtml
        Markup::create(static::getTitle()); // error: TaintedStoredHtml
        Markup::create(parent::getTitle()); // error: TaintedStoredHtml
    }
}

function getters(Article $article, Recipe $recipe): void
{
    Markup::create($article->getTitle()); // error: TaintedStoredHtml
    Markup::create($recipe->getTitle());
}
