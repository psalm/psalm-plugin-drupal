<?php // Code that names Config without the name of an object has no new issue

declare(strict_types=1);

namespace ConfigDeclared;

use Drupal\Core\Config\Config;
use Drupal\Core\Config\ConfigBase;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Form\FormBase;

use function Psalm\Testing\assertType;

/** @api */
class Extended extends Config
{
    /** @return $this */
    public function touch(): static
    {
        return $this->set('touched', true);
    }
}

/**
 * @api
 * @template T
 */
class Generic extends ImmutableConfig
{
    /** @param T $value */
    public function put(mixed $value): void
    {
        echo \serialize($value);
    }
}

/** @api */
class Derived extends ConfigBase {}

/** @api */
final class Holder
{
    private Config $native;

    /** @var \Drupal\Core\Config\ImmutableConfig */
    protected $documented;

    /** @var array<string, Config> */
    private array $all;

    /** @var ImmutableConfig<'system.site'> the name can also be in a docblock */
    private ImmutableConfig $site;

    public function __construct(ConfigFactoryInterface $factory)
    {
        $this->native = $factory->getEditable('system.site');
        $this->documented = $factory->get('system.site');
        $this->all = ['site' => $factory->getEditable('system.site'), 'cron' => $factory->getEditable('system.cron')];
        $this->site = $factory->get('system.site');
    }

    public function read(): void
    {
        assertType('mixed', $this->native->get('name'));
        assertType('mixed', $this->documented->get('name'));
        assertType('null|string', $this->site->get('name'));
        foreach ($this->all as $config) {
            assertType('Config', $config);
        }
    }
}

/** @api */
abstract class OwnForm extends FormBase
{
    /** @return \Drupal\Core\Config\ImmutableConfig */
    protected function config($name)
    {
        return parent::config($name);
    }
}

/**
 * What PHPUnit returns
 *
 * @template T of object
 * @param class-string<T> $class
 * @return T&\Countable
 */
function createMock(string $class): object
{
    throw new \LogicException($class);
}

function take(Config $config, ?ImmutableConfig $immutable = null): Config
{
    return $config instanceof ImmutableConfig ? $config : $immutable ?? $config;
}

/** @param Config<non-empty-string> $config */
function takeNamed(Config $config): void
{
    take($config);
}

/**
 * @param Generic<'system.site'> $generic
 * @param ImmutableConfig<non-falsy-string> $named
 */
function pass(ConfigFactoryInterface $factory, Extended $extended, Generic $generic, ImmutableConfig $named): void
{
    take($factory->getEditable('system.site'), $factory->get('system.site'));
    take($extended->touch(), createMock(ImmutableConfig::class));
    takeNamed($named);
    assertType('mixed', $generic->get('name'));

    $config = $factory->get('system.site');
    if (\rand(0, 1) === 1) {
        $config = $factory->get('system.cron');
    }

    assertType('mixed', $config->get('name'));
}
