<?php // The container calls the method that the factory of a service names

declare(strict_types=1);

namespace Drupal\example\ServiceFactories;

final class Maker
{
    public function fromList(): \stdClass
    {
        return new \stdClass();
    }

    public function fromString(): \stdClass
    {
        return new \stdClass();
    }

    /** An alias with the name of StaticMaker points at this class, but a factory names a service only with an `@` */
    public function fromClass(): \stdClass // error: PossiblyUnusedMethod "Maker::fromClass"
    {
        return new \stdClass();
    }

    public function forgotten(): void // error: PossiblyUnusedMethod "Maker::forgotten"
    {
    }
}

final class StaticMaker
{
    public static function fromClass(): \stdClass
    {
        return new \stdClass();
    }

    public static function forgotten(): void // error: PossiblyUnusedMethod "StaticMaker::forgotten"
    {
    }
}
