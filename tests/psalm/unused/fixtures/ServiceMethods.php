<?php // The container and core call the methods that the definition of a service or its tags name

declare(strict_types=1);

namespace Drupal\example\ServiceMethods;

final class Wired
{
    public function setByList(): void {}

    public function setByName(): void {}

    /** Only the parent of the service names it */
    public function setInherited(): void {}

    /** A child does not inherit the tags of its parent */
    public function access(): void {} // error: PossiblyUnusedMethod "Wired::access"

    public function forgotten(): void {} // error: PossiblyUnusedMethod "Wired::forgotten"
}

final class Configurator
{
    public function configure(): void {}

    /** The alias with the name of StaticConfigurator points at this class, but without an `@` it is no service */
    public function configureStatic(): void {} // error: PossiblyUnusedMethod "Configurator::configureStatic"
}

final class StaticConfigurator
{
    public static function configureStatic(): void {}

    public static function forgotten(): void {} // error: PossiblyUnusedMethod "StaticConfigurator::forgotten"
}

final class Access
{
    public function access(): void {}

    public function check(): void {} // error: PossiblyUnusedMethod "Access::check"
}

final class NamedAccess
{
    public function access(): void {} // error: PossiblyUnusedMethod "NamedAccess::access"

    /** The last tag wins */
    public function replaced(): void {} // error: PossiblyUnusedMethod "NamedAccess::replaced"

    public function check(): void {}
}

/** Its tag is in `_defaults` */
final class DefaultAccess
{
    public function access(): void {}

    public function check(): void {} // error: PossiblyUnusedMethod "DefaultAccess::check"
}

final class Collector
{
    public function addItem(): void {}

    public function addHandler(): void {}

    /** The constructor gets the IDs, and nothing calls a method */
    public function addId(): void {} // error: PossiblyUnusedMethod "Collector::addId"
}
