<?php // A constraint in a schema file names a method with `callback`

declare(strict_types=1);

namespace Drupal\example\SchemaCallbacks;

final class Size
{
    public static function validate(): void {}

    public static function validateColor(): void {}

    /** @return list<string> */
    public static function getUnits(): array
    {
        return ['MB'];
    }

    public static function forgotten(): void {} // error: PossiblyUnusedMethod "Size::forgotten"
}

final class Mentioned // error: UnusedClass "Mentioned is never used"
{
    public static function validate(): void {}
}
