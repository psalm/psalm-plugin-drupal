<?php // Values of configuration have the types that config/schema/*.yml gives them

declare(strict_types=1);

namespace Config;

use Drupal\Core\Config\Config;
use Drupal\Core\Config\ConfigFactory;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\ConfigFormBaseTrait;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;

use function Psalm\Testing\assertType;

function core(): void
{
    assertType('null|string', \Drupal::config('system.site')->get('name'));
    assertType('null|string', \Drupal::config('system.site')->get('page.front'));
    assertType('null|string', \Drupal::config('system.site')->get('page.403'));
    assertType('int', \Drupal::config('system.cron')->get('threshold.requirements_warning'));
    assertType('bool', \Drupal::config('node.type.article')->get('display_submitted'));
}

function objects(ConfigFactoryInterface $factory, ConfigFactory $class): void
{
    assertType("ImmutableConfig<'system.site'>", \Drupal::config('system.site'));
    assertType("ImmutableConfig<'system.site'>", $factory->get('system.site'));
    assertType("Config<'system.site'>", $factory->getEditable('system.site'));
    assertType("ImmutableConfig<'system.site'>", $class->get('system.site'));
    assertType("Config<'system.site'>", $class->getEditable('system.site'));

    assertType('null|string', $factory->getEditable('system.site')->set('a', 1)->clear('b')->save()->get('name'));
}

final class Controller extends ControllerBase
{
    public function page(): void
    {
        assertType("Config<'system.site'>", $this->config('system.site'));
    }
}

abstract class Form extends FormBase
{
    public function submitForm(array &$form, FormStateInterface $form_state): void
    {
        assertType("ImmutableConfig<'system.site'>", $this->config('system.site'));
    }
}

abstract class FormWithTrait extends FormBase
{
    use ConfigFormBaseTrait;

    public function submitForm(array &$form, FormStateInterface $form_state): void
    {
        assertType("Config<'system.site'>|ImmutableConfig<'system.site'>", $this->config('system.site'));
    }
}

abstract class SettingsForm extends ConfigFormBase
{
    public function submitForm(array &$form, FormStateInterface $form_state): void
    {
        assertType("Config<'system.site'>|ImmutableConfig<'system.site'>", $this->config('system.site'));
        assertType('null|string', $this->config('system.site')->get('name'));
    }
}

function schema(): void
{
    $config = \Drupal::config('example.settings');
    assertType('null|string', $config->get('label'));
    assertType('null|string', $config->get('uri'));
    assertType('null|string', $config->get('mail'));
    assertType('int|null', $config->get('weight'));
    assertType('int|null', $config->get('time'));
    assertType('float|null', $config->get('ratio'));

    // A type adds to the type that it extends, at every level
    assertType('null|string', $config->get('inherited'));
    assertType('int|null', $config->get('changed'));
    assertType('int|null', $config->get('nested.kept'));
    assertType('bool|null', $config->get('nested.changed'));
    assertType('null|string', $config->get('replaced.own'));
    assertType('mixed', $config->get('replaced.foreign'));

    assertType('array<string>|null', $config->get('names'));
    assertType('null|string', $config->get('names.3'));
    assertType('array<null|string>|null', $config->get('maybe'));
    assertType('int|null', $config->get('rows.first.size'));

    // It contains itself
    assertType('array<array<array<array<array<array>>>>>|null', $config->get('tree'));

    // The keys of a mapping are not known to be there, and get('nested.kept') says more
    assertType('array<array-key, mixed>|null', $config->get('nested'));
    assertType('array<array-key, mixed>', $config->get());
    assertType('array<array-key, mixed>', $config->get('0'));

    assertType('null|string', \Drupal::config('example.item.a')->get('one'));
    assertType('null|string', \Drupal::config('example.item.a.b')->get('two'));
    assertType('null|string', \Drupal::config('example.item.a.b.c')->get('one'));
    assertType('null|string', \Drupal::config('example.item.special')->get('special'));
    assertType('mixed', \Drupal::config('example.item.special')->get('one'));
    assertType('int|null', $config->get('menu.level'));
}

/** Only these schemas tell which values are always there */
function strict(): void
{
    $config = \Drupal::config('example.strict');
    assertType('string', $config->get('text'));
    assertType('int', $config->get('nested.size'));
    assertType('array<string>', $config->get('names'));

    assertType('null|string', $config->get('optional'));
    assertType('null|string', $config->get('nullable'));
    assertType('null|string', $config->get('old'));
    assertType('int|null', $config->get('optional_nested.size'));
    assertType('null|string', $config->get('names.0'));
}

/** Psalm's own answer stays */
function unknown(string $string): void
{
    $config = \Drupal::config('example.settings');
    assertType('mixed', $config->get('ignored'));
    assertType('mixed', $config->get('nowhere'));
    assertType('mixed', $config->get('dynamic'));
    assertType('mixed', $config->get('nope'));
    assertType('mixed', $config->get('label.nope'));
    assertType('mixed', $config->get('no_wildcard'));
    assertType('mixed', $config->get($string));
    assertType('mixed', \Drupal::config($string)->get('name'));
    assertType('mixed', \Drupal::config('example.nope')->get('name'));
    assertType('mixed', \Drupal::config('example.itself')->get('name'));
    assertType('mixed', \Drupal::config('example.scalar')->get());
    assertType('mixed', \Drupal::config('example.narrowed')->get('nested.kept'));

    // Two modules disagree, and a site can have either
    assertType('mixed', \Drupal::config('example.twice')->get('key'));
}

/** Null is in the types, but Psalm does not ask for a check */
function quiet(): string
{
    $config = \Drupal::config('example.settings');
    foreach ($config->get('maybe') as $name) {
        echo \strtolower($name);
    }

    echo $config->get('ratio') * 2.0;
    if ($config->get('uri') === null) {
        return '';
    }

    return $config->get('label');
}

/** A schema counts as a docblock, so what it makes redundant is no error of PHP */
function redundant(ConfigFactoryInterface $factory): void
{
    $label = $factory->get('example.settings')->get('label');
    if ($label === null || !\is_string($label)) { // error: DocblockTypeContradiction
        return;
    }

    $strict = $factory->get('example.strict');
    if ($strict->get('text') === null) { // error: DocblockTypeContradiction
        return;
    }

    echo (string) $strict->get('text'); // error: RedundantCastGivenDocblockType
    if ($factory->getEditable('example.strict')) { // error: RedundantConditionGivenDocblockType
        echo $label;
    }
}
