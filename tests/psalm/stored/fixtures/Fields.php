<?php // The text of a field is input, and nothing else in the field

declare(strict_types=1);

namespace Drupal\example\Fields;

use Drupal\comment\Entity\Comment;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\Plugin\Field\FieldType\IntegerItem;
use Drupal\Core\Field\Plugin\Field\FieldType\LanguageItem;
use Drupal\Core\Field\Plugin\Field\FieldType\PasswordItem;
use Drupal\Core\Field\Plugin\Field\FieldType\StringItem;
use Drupal\Core\Field\Plugin\Field\FieldType\StringLongItem;
use Drupal\Core\Render\Markup;
use Drupal\image\Plugin\Field\FieldType\ImageItem;
use Drupal\link\Plugin\Field\FieldType\LinkItem;
use Drupal\node\Entity\Node;
use Drupal\options\Plugin\Field\FieldType\ListStringItem;
use Drupal\path\Plugin\Field\FieldType\PathItem;
use Drupal\taxonomy\TermInterface;
use Drupal\text\Plugin\Field\FieldType\TextLongItem;

function text(Comment $comment, Node $node, TermInterface $term, TextLongItem $item): void
{
    Markup::create($comment->get('subject')->value); // error: TaintedStoredHtml "Detected stored text in HTML without an escape"
    Markup::create($comment->subject->value); // error: TaintedStoredHtml
    Markup::create($node->get('title')->first()?->value); // error: TaintedStoredHtml
    Markup::create($term->get('description')->value); // error: TaintedStoredHtml
    Markup::create($comment->get('homepage')->value); // error: TaintedStoredHtml
    Markup::create($comment->get('subject')->getString()); // error: TaintedStoredHtml
    Markup::create($term->get('description')->getString()); // error: TaintedStoredHtml

    /** @var array<array{value: string, format: string}> $descriptions */
    $descriptions = $term->get('description')->getValue();
    Markup::create($descriptions[0]['value']); // error: TaintedStoredHtml
    Markup::create($descriptions[0]['format']);

    /** @var array{value: string, format: string} $values */
    $values = $item->getValue();
    Markup::create($values['value']); // error: TaintedStoredHtml
    Markup::create($values['format']);
}

/** Only the properties with text, whatever the type of the field */
function other_properties(ImageItem $image, LinkItem $link, PathItem $path): void
{
    Markup::create($image->alt); // error: TaintedStoredHtml
    Markup::create($image->width);
    Markup::create($image->target_id);
    Markup::create($image->getString()); // error: TaintedStoredHtml
    Markup::create($link->title); // error: TaintedStoredHtml
    Markup::create($link->uri); // error: TaintedStoredHtml
    Markup::create($path->alias); // error: TaintedStoredHtml
    Markup::create($path->langcode);
}

function no_text(
    Comment $comment,
    Node $node,
    TermInterface $term,
    LanguageItem $language,
    ListStringItem $option,
    PasswordItem $password,
): void {
    Markup::create($term->get('description')->processed);
    Markup::create($term->get('description')->format);
    Markup::create($comment->get('cid')->value);
    Markup::create($comment->get('created')->value);
    Markup::create($comment->get('created')->getString());
    Markup::create($comment->get('mail')->value);
    Markup::create($node->get('uid')->target_id);
    Markup::create($node->get('uid')->getString());
    Markup::create($node->get('uuid')->value);
    Markup::create($node->get('langcode')->value);
    Markup::create($language->value);
    Markup::create($option->value);
    Markup::create($option->getString());
    Markup::create($password->value);
    Markup::create($password->existing);
    Markup::create((string) (int) $node->get('title')->value);
}

/**
 * @param FieldItemListInterface<StringItem|StringLongItem> $texts
 * @param FieldItemListInterface<StringItem|IntegerItem> $mixed
 * @param FieldItemListInterface<StringItem|ImageItem> $different
 */
function unions(
    StringItem|StringLongItem|null $text,
    StringItem|IntegerItem $unknown,
    FieldItemListInterface $texts,
    FieldItemListInterface $mixed,
    FieldItemListInterface $different,
): void {
    Markup::create($text?->value); // error: TaintedStoredHtml
    Markup::create($text?->getString()); // error: TaintedStoredHtml
    Markup::create($texts->getString()); // error: TaintedStoredHtml
    /** @var array<array{value: string}> $each */
    $each = $texts->getValue();
    Markup::create($each[0]['value']); // error: TaintedStoredHtml

    Markup::create($unknown->value);
    Markup::create($unknown->getString());
    Markup::create($mixed->getString());
    /** @var array{value: string} $values */
    $values = $unknown->getValue();
    Markup::create($values['value']);
    /** @var array<array{value: string, alt: string}> $either */
    $either = $different->getValue();
    Markup::create($either[0]['value']);
    Markup::create($either[0]['alt']);
}

/** @template T */
interface Box
{
    public function getString(): string;
}

/** @param Box<StringItem> $box */
function unknown(Node $node, mixed $item, Box $box): void
{
    Markup::create($box->getString());
    Markup::create($node->get('field_unknown')->value);
    Markup::create($item->value); // error: MixedPropertyFetch
}
