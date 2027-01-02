<?php // With strict types, PHP does not convert markup that is an argument

declare(strict_types=1);

namespace Drupal\example\MarkupArgumentsStrict;

use Drupal\Core\StringTranslation\TranslatableMarkup;

final class Printer
{
    public function show(string $text): string
    {
        return 'a' . $text;
    }

    /** @param string $text */
    public function both(string $text): string
    {
        return 'a' . $text;
    }
}

function native(string $text): string
{
    return 'a' . $text;
}

/** @param string $text */
function nativeAndDocumented(string $text): string
{
    return 'a' . $text;
}

function strict(Printer $printer, TranslatableMarkup $markup): array
{
    return [
        native($markup), // error: InvalidArgument
        \trim($markup), // error: InvalidArgument
        $printer->show($markup), // error: InvalidArgument
        nativeAndDocumented($markup), // error: InvalidArgument
        $printer->both($markup), // error: InvalidArgument
        \sprintf($markup, 'a'), // error: ImplicitToStringCast
        'a' . $markup,
    ];
}
