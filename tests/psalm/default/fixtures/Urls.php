<?php // A URL is a string, unless the metadata is asked for

declare(strict_types=1);

namespace Drupal\example\Urls;

use Drupal\Core\Render\MetadataBubblingUrlGenerator;
use Drupal\Core\Routing\UrlGenerator;
use Drupal\Core\Routing\UrlGeneratorInterface;
use Drupal\Core\Url;
use Drupal\Core\Utility\UnroutedUrlAssembler;
use Drupal\Core\Utility\UnroutedUrlAssemblerInterface;
use Drupal\node\NodeInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;

use function Psalm\Testing\assertType;

function url(Url $url, bool $collect): void
{
    assertType('string', $url->toString());
    assertType('string', $url->toString(FALSE));
    assertType('\Drupal\Core\GeneratedUrl', $url->toString(TRUE));
    assertType('\Drupal\Core\GeneratedUrl|string', $url->toString($collect));
}

function redirect(NodeInterface $node): RedirectResponse
{
    return new RedirectResponse($node->toUrl()->toString());
}

function generator(UrlGeneratorInterface $generator, bool $collect): void
{
    assertType('string', $generator->generateFromRoute('entity.node.canonical'));
    assertType('string', $generator->generateFromRoute('entity.node.canonical', [], [], FALSE));
    assertType('\Drupal\Core\GeneratedUrl', $generator->generateFromRoute('entity.node.canonical', [], [], TRUE));
    assertType('\Drupal\Core\GeneratedUrl', $generator->generateFromRoute('entity.node.canonical', collect_bubbleable_metadata: TRUE));
    assertType('\Drupal\Core\GeneratedUrl|string', $generator->generateFromRoute('entity.node.canonical', [], [], $collect));
}

function assembler(UnroutedUrlAssemblerInterface $assembler, bool $collect): void
{
    assertType('string', $assembler->assemble('base:node'));
    assertType('string', $assembler->assemble('base:node', [], FALSE));
    assertType('\Drupal\Core\GeneratedUrl', $assembler->assemble('base:node', [], TRUE));
    assertType('\Drupal\Core\GeneratedUrl|string', $assembler->assemble('base:node', [], $collect));
}

/** The classes of core inherit the types of their interfaces */
function implementations(UrlGenerator $generator, MetadataBubblingUrlGenerator $bubbling, UnroutedUrlAssembler $assembler): void
{
    assertType('string', $generator->generateFromRoute('entity.node.canonical'));
    assertType('\Drupal\Core\GeneratedUrl', $generator->generateFromRoute('entity.node.canonical', [], [], TRUE));
    assertType('string', $bubbling->generateFromRoute('entity.node.canonical'));
    assertType('\Drupal\Core\GeneratedUrl', $bubbling->generateFromRoute('entity.node.canonical', [], [], TRUE));
    assertType('string', $assembler->assemble('base:node'));
    assertType('\Drupal\Core\GeneratedUrl', $assembler->assemble('base:node', [], TRUE));
}
