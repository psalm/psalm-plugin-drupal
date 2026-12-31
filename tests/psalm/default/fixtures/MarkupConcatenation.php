<?php // Markup may be joined with strings, other objects and other places that expect a string are reported

// No strict_types, as in most Drupal modules

namespace Drupal\example\MarkupConcatenation;

use Drupal\Component\Render\MarkupInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\HttpFoundation\Request;

final class RawMarkup implements MarkupInterface
{
    public function __construct(private string $text)
    {
    }

    public function __toString(): string
    {
        return $this->text;
    }

    public function jsonSerialize(): string
    {
        return $this->text;
    }
}

final class Labels
{
    use StringTranslationTrait;

    private string $label = '';

    public function join(string $name, MarkupInterface $markup, string|TranslatableMarkup $text): string
    {
        $label = $this->t('Name') . ': ' . $name . $markup . $text;
        $label .= $this->t('End');
        foreach ([1, 2] as $_) {
            $label = $label . $markup;
        }

        return $label;
    }

    public function nullable(?TranslatableMarkup $markup): string
    {
        return 'a' . $markup; // error: PossiblyNullOperand
    }

    public function others(\Exception $other, \Exception|TranslatableMarkup $either): string
    {
        return 'a'
            . $other // error: ImplicitToStringCast
            . $either; // error: ImplicitToStringCast
    }

    public function argument(): string
    {
        return 'a' . \trim($this->t('Name')); // error: ImplicitToStringCast
    }

    public function returned(): string // error: ImplicitToStringCast
    {
        return $this->t('Name');
    }

    public function assigned(): void
    {
        $this->label = $this->t('Name'); // error: ImplicitToStringCast
    }
}

/** @psalm-pure */
function pure(MarkupInterface $markup): string
{
    return 'a' . $markup; // error: ImpureMethodCall
}

function taints(Connection $database, Request $request): void
{
    $markup = new RawMarkup($request->query->getString('name'));
    $database->query('SELECT ' . $markup); // error: TaintedSql "Detected tainted SQL"
    $query = 'SELECT ';
    $query .= $markup;
    $database->query($query); // error: TaintedSql "Detected tainted SQL"
}

/**
 * @template T of MarkupInterface|\SimpleXMLElement
 * @param T&\Countable $x
 */
function intersectedUnionBound($x): string
{
    return 'a' . $x; // error: ImplicitToStringCast
}

/**
 * @template T of string|MarkupInterface
 * @param T $x
 */
function stringOrMarkupBound($x): string
{
    return 'a' . $x;
}

/**
 * @template T of MarkupInterface|\Exception
 * @param T $x
 */
function markupOrOtherBound($x): string
{
    return 'a' . $x; // error: ImplicitToStringCast
}

/**
 * @template T of \Countable
 * @param T&MarkupInterface $x
 */
function intersectedMarkup($x): string
{
    return 'a' . $x;
}

/**
 * @template T of string
 * @param T|TranslatableMarkup $x
 */
function stringTemplateOrMarkup($x): string
{
    return 'a' . $x;
}
