<?php // Properties that Drupal sets after the constructor have a value, others are still reported

declare(strict_types=1);

namespace Properties;

use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\Entity\ConfigEntityBase;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\PluginBase;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationManager;
use Drupal\Core\Template\Attribute;
use Symfony\Component\DependencyInjection\ContainerInterface;

/** ControllerBase sets its services when a method asks for them */
final class PlainController extends ControllerBase
{
}

final class TranslatedService
{
    use StringTranslationTrait;

    public function __construct(protected RendererInterface $renderer)
    {
    }
}

/** create() sets one property, and nothing sets the other */
final class FactoryController extends ControllerBase
{
    protected RendererInterface $renderer;
    protected RendererInterface $forgotten; // error: MissingConstructor "Properties\FactoryController has an uninitialized property Properties\FactoryController::$forgotten, but no constructor"

    public static function create(ContainerInterface $container): static
    {
        $instance = parent::create($container);
        $instance->renderer = $container->get('renderer');

        return $instance;
    }
}

final class BuiltForm extends FormBase
{
    protected string $step;
    protected string $forgotten; // error: MissingConstructor "Properties\BuiltForm has an uninitialized property Properties\BuiltForm::$forgotten, but no constructor"

    public function getFormId(): string
    {
        return 'built';
    }

    public function buildForm(array $form, FormStateInterface $form_state): array
    {
        $this->start();

        return $form;
    }

    public function submitForm(array &$form, FormStateInterface $form_state): void
    {
    }

    private function start(): void
    {
        $this->step = 'first';
    }
}

/** A stub of JsonResponse does not hide its constructor either */
final class AjaxWithoutConstructor extends AjaxResponse
{
    protected \DateTime $submission; // error: PropertyNotSetInConstructor "Property Properties\AjaxWithoutConstructor::$submission is not defined in constructor"
}

final class AjaxWithParent extends AjaxResponse
{
    protected string $step;

    public function __construct()
    {
        parent::__construct();
        $this->step = 'first';
    }
}

/** The constructor of the base class sets the properties, but nothing calls it */
final class WithoutParent extends PluginBase // error: PropertyNotSetInConstructor "Property Properties\WithoutParent::$configuration is not defined in constructor of Properties\WithoutParent or in any methods called in the constructor", PropertyNotSetInConstructor "Property Properties\WithoutParent::$pluginDefinition is not defined in constructor of Properties\WithoutParent or in any methods called in the constructor", PropertyNotSetInConstructor "Property Properties\WithoutParent::$pluginId is not defined in constructor of Properties\WithoutParent or in any methods called in the constructor"
{
    public function __construct(protected ConfigFactoryInterface $factory)
    {
    }
}

/** The same, and a stub of the base class does not hide its constructor */
final class TranslationsWithoutParent extends TranslationManager // error: PropertyNotSetInConstructor "Property Properties\TranslationsWithoutParent::$defaultLangcode is not defined in constructor of Properties\TranslationsWithoutParent or in any methods called in the constructor"
{
    public function __construct()
    {
    }
}

abstract class SettingsForm extends ConfigFormBase
{
}

final class PlainConfigEntity extends ConfigEntityBase
{
    protected string $id = '';
}

/** The constructor of ConfigEntityBase sets $entityTypeId too, so a class that does not call it is still reported */
final class ConfigEntityWithoutParent extends ConfigEntityBase // error: PropertyNotSetInConstructor "Property Properties\ConfigEntityWithoutParent::$entityTypeId is not defined in constructor of Properties\ConfigEntityWithoutParent or in any methods called in the constructor"
{
    public function __construct()
    {
    }
}

final class ConfigEntityWithParent extends ConfigEntityBase
{
    protected string $step;
    protected string $forgotten; // error: PropertyNotSetInConstructor "Property Properties\ConfigEntityWithParent::$forgotten is not defined in constructor of Properties\ConfigEntityWithParent or in any methods called in the constructor"

    public function __construct(array $values, string $entity_type)
    {
        parent::__construct($values, $entity_type);
        $this->step = 'first';
    }
}

/** A stub of Attribute does not hide its constructor either */
final class AttributeWithoutConstructor extends Attribute
{
    protected string $forgotten; // error: PropertyNotSetInConstructor "Property Properties\AttributeWithoutConstructor::$forgotten is not defined in constructor"
}
