<?php // Constructors of the services in ../autowired.services.yml

declare(strict_types=1);

namespace Drupal\autowired;

use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AsTagDecorator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

interface OldAlias {}
interface Old {}
interface Fresh {}
interface Decorated {}
interface Named {}
interface Template {}
interface Gone {}
interface Wrapped {}
interface Renamed {}
interface Excluded {}
interface Storage {}
interface Attributed {}
interface Tagged {}
final class Both implements OldAlias, Old, Fresh, Decorated, Named, Template, Gone, Wrapped, Renamed, Excluded, Storage, Attributed, Tagged {}
final class Decorator implements Decorated, Wrapped, Renamed {}
#[AsDecorator('autowired.attributed')]
final class AttributeDecorator implements Attributed {}
#[AsTagDecorator(tag: 'autowired.decoratable')]
final class TagDecorator implements Tagged {}

final class Cart
{
    public function __construct(
        public OldAlias $alias, // error: DeprecatedService "Autowiring passes the service "Drupal\autowired\OldAlias" here. The "Drupal\autowired\OldAlias" alias is deprecated."
        public Old $old, // error: DeprecatedService "Autowiring passes the service "Drupal\autowired\Old" here. The "autowired.old" service is deprecated."
        public ?Old $nullable, // error: DeprecatedService
        public Fresh $fresh,
        public Decorated $decorated,
        public Wrapped $wrapped,
        public Renamed $renamed, // error: DeprecatedService "The "Drupal\autowired\Renamed" alias is deprecated."
        public Named $named,
        public Template $template,
        public Gone $gone,
        public Storage $storage,
        public Attributed $attributed,
        public Tagged $tagged,
        #[Autowire(service: 'autowired.new')] public Old $attribute,
        public Old|Fresh $union,
        public ?Old $optional = null, // error: DeprecatedService
        public ?Excluded $excluded = null,
    ) {}
}

abstract class Base
{
    public function __construct(public Old $old) {} // error: DeprecatedService
}
final class Child extends Base {}

/** @psalm-suppress DeprecatedService */
final class SuppressedClass
{
    public function __construct(public Old $old) {}
}
final class SuppressedConstructor
{
    /** @psalm-suppress DeprecatedService */
    public function __construct(public Old $old) {}
}
final class SuppressedParameter
{
    public function __construct(
        /** @psalm-suppress DeprecatedService */
        public Old $old,
    ) {}
}

final class Assigned
{
    /** @psalm-suppress DeprecatedService */
    public Old $old;

    // The suppression of the property is not one of the parameter
    public function __construct(Old $old) // error: DeprecatedService
    {
        $this->old = $old;
    }
}

final class Explicit
{
    public function __construct(
        public Old $position,
        public Old $name,
        public OldAlias $type,
        public Old $autowired, // error: DeprecatedService
    ) {}
}

final class Silent
{
    public function __construct(public Old $old) {}

    public static function create(): self
    {
        return new self(new Both());
    }
}
// The container puts the inner kernel first, so that `arguments` move to the next parameter
final class Middleware
{
    public function __construct(public object $kernel, public Old $old) {}
}
// A placeholder in a key of `arguments` can stand for the parameter
final class Slotted
{
    public function __construct(public Old $slot) {}
}
final class NoService
{
    public function __construct(public Old $old) {}
}

// Drupal's AutowireTrait reads #[Autowire] too, so no service is needed
final class ByAttribute
{
    private const ID = 'autowired';

    public function __construct(
        #[Autowire(service: 'autowired.old')] public Old $byName, // error: DeprecatedService "#[Autowire] names the service "autowired.old" here. The "autowired.old" service is deprecated."
        #[Autowire(null, 'autowired.old')] public Old $byPosition, // error: DeprecatedService
        #[Autowire(service: Old::class)] public Old $alias, // error: DeprecatedService "#[Autowire] names the service "Drupal\autowired\Old" here. The "autowired.old" service is deprecated."
        #[Autowire(service: 'autowired.new')] public Old $ordinary,
        #[Autowire(service: 'autowired.unknown')] public Old $unknown,
        #[Autowire(param: 'autowired.old')] public string $parameter,
        #[Autowire(expression: 'service("autowired.old")')] public Old $expression,
        #[Autowire(service: self::ID . '.old')] public Old $notLiteral,
        /** @psalm-suppress DeprecatedService */
        #[Autowire(service: 'autowired.old')] public Old $suppressed,
    ) {}
}
trait NamedInTrait
{
    public function __construct(#[Autowire(service: 'autowired.old')] public Old $old) {} // error: DeprecatedService
}
final class UsesTrait
{
    use NamedInTrait;
}
// The only service of the class that uses the trait passes a replacement
trait ReplacedInTrait
{
    public function __construct(#[Autowire(service: 'autowired.old')] public Old $old) {}
}
final class UsesReplaced
{
    use ReplacedInTrait;
}
// `arguments` of a parent or of a middleware do not land where they are written
final class ChildNamed
{
    public function __construct(#[Autowire(service: 'autowired.old')] public Old $old) {}
}
final class StackedNamed
{
    public function __construct(public object $kernel, #[Autowire(service: 'autowired.old')] public Old $old) {}
}
final class DeprecatedNamed
{
    public function __construct(#[Autowire(service: 'autowired.old')] public Old $old) {}
}
