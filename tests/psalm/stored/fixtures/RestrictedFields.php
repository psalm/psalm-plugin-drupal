<?php // A field whose definition allows no free text is no input

declare(strict_types=1);

namespace Drupal\example\RestrictedFields;

use Drupal\comment\CommentInterface;
use Drupal\Core\Render\Markup;
use Drupal\example\Entity\Shelf;
use Drupal\file\FileInterface;
use Drupal\menu_link_content\MenuLinkContentInterface;
use Drupal\user\Entity\User;
use Drupal\workspaces\WorkspaceInterface;

function restricted(
    User $user,
    FileInterface $file,
    CommentInterface $comment,
    MenuLinkContentInterface $link,
    Shelf $shelf,
    WorkspaceInterface $workspace,
): void {
    Markup::create($user->get('timezone')->value);
    Markup::create($user->timezone->value);
    Markup::create($user->get('timezone')->getString());
    /** @var array<array{value: string}> $zones */
    $zones = $user->get('timezone')->getValue();
    Markup::create($zones[0]['value']);
    Markup::create($user->get('name')->value);
    Markup::create($user->name->getString());
    Markup::create($file->get('filemime')->value);
    Markup::create($comment->get('entity_type')->value);
    Markup::create($comment->get('field_name')->value);
    Markup::create($link->get('bundle')->value);
    Markup::create($shelf->get('color')->value);
    Markup::create($workspace->get('id')->value);
}

function free(FileInterface $file, CommentInterface $comment, Shelf $shelf, WorkspaceInterface $workspace): void
{
    Markup::create($file->get('filename')->value); // error: TaintedStoredHtml
    Markup::create($comment->get('subject')->value); // error: TaintedStoredHtml
    Markup::create($shelf->get('title')->value); // error: TaintedStoredHtml
    Markup::create($shelf->title->getString()); // error: TaintedStoredHtml
    Markup::create($workspace->get('label')->value); // error: TaintedStoredHtml
}

function one_property(Shelf $shelf): void
{
    Markup::create($shelf->get('shop')->title);
    Markup::create($shelf->get('shop')->uri); // error: TaintedStoredHtml
    /** @var array<array{title: string, uri: string}> $shops */
    $shops = $shelf->get('shop')->getValue();
    Markup::create($shops[0]['title']);
    Markup::create($shops[0]['uri']); // error: TaintedStoredHtml
}

/** setPropertyConstraints() replaces the earlier constraints of that property, and nothing else */
function replaced_constraints(Shelf $shelf): void
{
    Markup::create($shelf->get('replaced')->title); // error: TaintedStoredHtml
    Markup::create($shelf->get('added_after')->title);
    Markup::create($shelf->get('other_replaced')->title);
    Markup::create($shelf->get('other_replaced')->uri); // error: TaintedStoredHtml
    Markup::create($shelf->get('whole_field')->value);
    // The plugin does not know that the text is free after these, so the earlier constraints still count
    Markup::create($shelf->get('replaced_by_constant')->title);
    Markup::create($shelf->get('replaced_by_spread')->title);
    Markup::create($shelf->get('constant_last')->title);
    Markup::create($shelf->get('constant_name_last')->title);
    Markup::create($shelf->get('other_case_last')->title);
    Markup::create($shelf->get('variable_method_last')->title);
    Markup::create($shelf->get('item_replaced_last')->title);
    Markup::create($shelf->get('replaced_by_choice')->title);
    Markup::create($shelf->get('replaced_by_normalizer')->title);
    Markup::create($shelf->get('replaced_by_any_text')->title); // error: TaintedStoredHtml
    Markup::create($shelf->get('emptied')->title); // error: TaintedStoredHtml
    Markup::create($shelf->get('item_shared')->title);
    Markup::create($shelf->get('own_setter')->title);
    Markup::create($shelf->get('constant_first')->title); // error: TaintedStoredHtml
}
