<?php // Markup may be an argument with the native type string, which makes PHP convert it

// No strict_types, as in most Drupal modules

namespace Drupal\example\MarkupArguments;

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

class Printer
{
    protected string $text = '';

    public function __construct(string $text = '')
    {
        $this->text = $text;
    }

    public function show(string $text): string
    {
        return $this->text . $text;
    }

    /** @param string $text */
    public function documented($text): string
    {
        return $this->text . $text;
    }

    /** @param string $text */
    public function both(string $text): string
    {
        return $this->text . $text;
    }

    public static function make(string $text): string
    {
        return 'a' . $text;
    }
}

final class DocumentedPrinter
{
    /** @param string $text */
    public function show($text): string
    {
        return 'a' . $text;
    }
}

/** @method string show(string $text) */
final class MagicPrinter
{
    public function __call(string $name, array $arguments): string
    {
        return $this->show($name . \count($arguments));
    }

    private function show(string $text): string
    {
        return 'a' . $text;
    }
}

/** @mixin DocumentedPrinter */
final class MixedInPrinter
{
    public function __call(string $name, array $arguments): string
    {
        return $this->show($name . \count($arguments));
    }

    private function show(string $text): string
    {
        return 'a' . $text;
    }
}

/** @method string show(string $text) */
final class TaggedPrinter extends Printer
{
}

/** @method static string make(string $text) */
final class MagicMaker
{
    public static function __callStatic(string $name, array $arguments): string
    {
        return self::make($name . \count($arguments));
    }

    private static function make(string $text): string
    {
        return 'a' . $text;
    }
}

class PrivatePrinter
{
    public function run(PublicPrinter $printer, MarkupInterface $markup): string
    {
        return $printer->show($markup); // error: ImplicitToStringCast
    }

    /** @param string $text */
    private function show($text): string
    {
        return 'a' . $text;
    }
}

final class PublicPrinter extends PrivatePrinter
{
    public function show(string $text): string
    {
        return 'a' . $text;
    }
}

class Maker
{
    protected static function make(string $text): string
    {
        return 'a' . $text;
    }
}

final class SpecialMaker extends Maker
{
    public function run(MarkupInterface $markup): string
    {
        return AliasedMaker::make($markup);
    }
}

final class Invokable
{
    public function __invoke(string $text): string
    {
        return 'a' . $text;
    }
}

final class DocumentedInvokable
{
    /** @param string $text */
    public function __invoke($text): string
    {
        return 'a' . $text;
    }
}

final class Builder
{
    public function add(string $text): self
    {
        return $text === '' ? new self() : $this;
    }
}

trait Prints
{
    public function ownAndInherited(MarkupInterface $markup): string
    {
        return $this->show($markup) . self::make($markup) . parent::make($markup);
    }
}

final class Labels extends Printer
{
    use Prints;
    use StringTranslationTrait;

    /** @var string */
    private $label = '';

    public function phpFunctions(string|TranslatableMarkup $either): array
    {
        return [
            \trim($this->t('Name')),
            mb_strtolower($this->t('Name')),
            \trim($either),
            'a' . \trim($this->t('Name') . 'b') . \trim(\trim($this->t('Name'))),
            new \InvalidArgumentException($this->t('Name')),
        ];
    }

    public function methods(Printer $printer, ?Printer $nullable): array
    {
        return [
            $printer->show($this->t('Name')),
            $nullable?->show($this->t('Name')),
            $this->show($this->t('Name')),
            Printer::make($this->t('Name')),
            self::make($this->t('Name')),
            parent::make($this->t('Name')),
            new Printer($this->t('Name')),
            new self($this->t('Name')),
            $printer->both($this->t('Name')),
        ];
    }

    public function chain(?Builder $builder): ?Builder
    {
        return $builder?->add($this->t('Name'))->add($this->t('End'));
    }

    public function functions(): array
    {
        return [
            native($this->t('Name')),
            nullableNative($this->t('Name')),
            twoNatives(second: $this->t('Name'), first: 'a'),
            variadic('a', $this->t('Name'), $this->t('End')),
            variadic('a', name: $this->t('Name')),
            nativeAndDocumented($this->t('Name')),
        ];
    }

    public function loop(Printer $printer): string
    {
        $label = '';
        foreach ([1, 2] as $_) {
            $label = $printer->show($this->t('Name')) . $label;
        }

        return $label;
    }

    public function docblockTypes(Printer $printer): array
    {
        return [
            documented($this->t('Name')), // error: ImplicitToStringCast
            $printer->documented($this->t('Name')), // error: ImplicitToStringCast
            twoParameters('a', $this->t('Name')), // error: ImplicitToStringCast
            strtolower($this->t('Name')), // error: ImplicitToStringCast
        ];
    }

    public function otherNativeTypes(): array
    {
        return [
            \ctype_digit($this->t('Name')), // error: ImplicitToStringCast
            \implode($this->t('Name'), ['a', 'b']), // error: ImplicitToStringCast
            stringOrStringable($this->t('Name')), // error: ImplicitToStringCast
        ];
    }

    public function otherObjects(\Exception $other, \Exception|TranslatableMarkup $either): array
    {
        return [
            \trim($other), // error: ImplicitToStringCast
            \trim($either), // error: ImplicitToStringCast
        ];
    }

    public function receivers(Printer|DocumentedPrinter $either, Printer&\Countable $counted): array
    {
        return [
            $either->show($this->t('Name')), // error: ImplicitToStringCast, ImplicitToStringCast
            $counted->show($this->t('Name')), // error: ImplicitToStringCast
        ];
    }

    public function magic(MagicPrinter $magic, MixedInPrinter $mixed_in, TaggedPrinter $tagged): array
    {
        return [
            $magic->show($this->t('Name')), // error: ImplicitToStringCast
            $mixed_in->show($this->t('Name')), // error: ImplicitToStringCast
            $tagged->show($this->t('Name')), // error: ImplicitToStringCast
            MagicMaker::make($this->t('Name')), // error: ImplicitToStringCast
        ];
    }

    public function dynamic(): string
    {
        $print = static fn(string $text): string => 'a' . $text;

        return $print($this->t('Name')); // error: ImplicitToStringCast
    }

    public function dynamicNames(bool $flag): array
    {
        $function = $flag
            ? 'Drupal\example\MarkupArguments\native'
            : 'Drupal\example\MarkupArguments\documented';
        $object = $flag ? new Invokable() : new DocumentedInvokable();

        return [
            $function($this->t('Name')), // error: ImplicitToStringCast
            $object($this->t('Name')), // error: ImplicitToStringCast, ImplicitToStringCast
        ];
    }

    public function lateStatic(MarkupInterface $markup): array
    {
        return [
            static::make($markup), // error: ImplicitToStringCast
            new static($markup), // error: ImplicitToStringCast
        ];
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

function native(string $text): string
{
    return 'a' . $text;
}

function nullableNative(?string $text): string
{
    return 'a' . ($text ?? '');
}

/** @param string $second */
function twoParameters(string $first, $second): string
{
    return $first . $second;
}

/** @param string $first */
function twoNatives($first, string $second): string
{
    return $first . $second;
}

function variadic(string $first, string ...$others): string
{
    return $first . \implode($others);
}

/** @param string $text */
function nativeAndDocumented(string $text): string
{
    return 'a' . $text;
}

/** @param string $text */
function documented($text): string
{
    return 'a' . $text;
}

/** @param string $text */
function strtolower($text): string
{
    return 'a' . $text;
}

/** @param string $text */
function stringOrStringable(string|\Stringable $text): string
{
    return 'a' . $text;
}

function find(Connection $database, string $query): void
{
    $database->query($query); // error: TaintedSql "Detected tainted SQL"
}

final class Finder
{
    public function find(Connection $database, string $query): void
    {
        $database->query($query); // error: TaintedSql "Detected tainted SQL"
    }
}

function taints(Connection $database, Request $request): void
{
    $markup = new RawMarkup($request->query->getString('name'));
    find($database, $markup);
    (new Finder())->find($database, $markup);
    $database->query(\trim($markup)); // error: TaintedSql "Detected tainted SQL"
}

// Psalm checks no call of the alias if class_alias() is outside a function of this file
function declareAlias(): void
{
    \class_alias(Maker::class, 'Drupal\example\MarkupArguments\AliasedMaker');
}
