<?php // A getter of a core entity is input if it returns text that a person wrote

declare(strict_types=1);

namespace Drupal\example\Getters;

use Drupal\comment\CommentInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\RevisionLogInterface;
use Drupal\Core\Field\Plugin\Field\FieldType\StringItem;
use Drupal\Core\Render\Markup;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\file\FileInterface;
use Drupal\media\MediaInterface;
use Drupal\menu_link_content\MenuLinkContentInterface;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\path_alias\PathAliasInterface;
use Drupal\taxonomy\TermInterface;
use Drupal\user\UserInterface;

function text(
    CommentInterface $comment,
    FileInterface $file,
    MediaInterface $media,
    MenuLinkContentInterface $link,
    NodeInterface $node,
    PathAliasInterface $alias,
    RevisionLogInterface $revision,
    TermInterface $term,
    AccountInterface $account,
    UserInterface $user,
    ContentEntityInterface $entity,
): void {
    Markup::create($alias->getAlias()); // error: TaintedStoredHtml
    Markup::create($comment->getAuthorName()); // error: TaintedStoredHtml
    Markup::create($comment->getHomepage()); // error: TaintedStoredHtml
    Markup::create($comment->getSubject()); // error: TaintedStoredHtml
    Markup::create($file->getFilename()); // error: TaintedStoredHtml
    Markup::create($file->getFileUri()); // error: TaintedStoredHtml
    Markup::create($link->getDescription()); // error: TaintedStoredHtml
    Markup::create($link->getTitle()); // error: TaintedStoredHtml
    Markup::create($media->getName()); // error: TaintedStoredHtml
    Markup::create($node->getTitle()); // error: TaintedStoredHtml
    Markup::create($revision->getRevisionLogMessage()); // error: TaintedStoredHtml
    Markup::create($term->getDescription()); // error: TaintedStoredHtml
    Markup::create($term->getName()); // error: TaintedStoredHtml
    Markup::create($account->getDisplayName()); // error: TaintedStoredHtml
    Markup::create($user->label()); // error: TaintedStoredHtml
    Markup::create($entity->label()); // error: TaintedStoredHtml
    Markup::create($node->getOwner()->label()); // error: TaintedStoredHtml
}

function no_text(
    AccountInterface $account,
    FileInterface $file,
    NodeInterface $node,
    NodeType $type,
    EntityInterface $entity,
    Connection $database,
): void {
    Markup::create($account->getAccountName());
    Markup::create($account->getEmail());
    Markup::create($file->getMimeType());
    Markup::create($file->getSize());
    Markup::create($node->getCreatedTime());
    Markup::create($type->label());
    Markup::create(\Drupal::config('system.site')->get('name'));
    Markup::create($entity->label());
    Markup::create($database->query('SELECT title FROM {node_field_data}')?->fetchField());
}

interface Translated extends ContentEntityInterface
{
    /** @return TranslatableMarkup */
    #[\Override]
    public function label();
}

function receivers(
    NodeInterface|TermInterface $content,
    NodeInterface|NodeType $unknown,
    ?NodeInterface $nullable,
    AnonymousUserSession $anonymous,
): void {
    Markup::create($content->label()); // error: TaintedStoredHtml
    Markup::create($nullable?->label()); // error: TaintedStoredHtml
    Markup::create($unknown->label());
    Markup::create($anonymous->getDisplayName());
}

/**
 * @param array<NodeInterface> $nodes
 * @param array<StringItem> $items
 */
function possibly_false(array $nodes, array $items): void
{
    Markup::create(reset($nodes)->label()); // error: TaintedStoredHtml, PossiblyFalseReference
    Markup::create(reset($items)->getString()); // error: TaintedStoredHtml, PossiblyFalseReference
}

/**
 * @template T of NodeInterface
 * @param T $node
 */
function template(NodeInterface $node): void
{
    Markup::create($node->label()); // error: TaintedStoredHtml
}

function markup_only(Translated $translated): void
{
    Markup::create($translated->label());
}
