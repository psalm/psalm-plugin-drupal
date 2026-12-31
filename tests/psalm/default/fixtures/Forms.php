<?php // The values of a form are input, unless the form is for administrators

declare(strict_types=1);

namespace Drupal\example\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormState;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\Markup;
use Symfony\Component\Routing\Attribute\Route;

abstract class VisitorForm extends FormBase
{
    public function submitForm(array &$form, FormStateInterface $form_state): void
    {
        Markup::create((string) $form_state->getValue('name')); // error: TaintedHtml "Detected tainted HTML"
    }

    public function validateForm(array &$form, FormStateInterface $form_state): void
    {
        Markup::create((string) $form_state->getValues()['name']); // error: TaintedHtml "Detected tainted HTML"
        Markup::create((string) $form_state->getUserInput()['name']); // error: TaintedHtml "Detected tainted HTML"
        // error: MixedArrayAccess
        Markup::create((string) $form_state->getValue('names')['first']); // error: TaintedHtml "Detected tainted HTML"
    }
}

abstract class ProfileState extends FormState
{
    /**
     * @return array
     * @psalm-taint-source pii return['email']
     */
    #[\Override]
    public function &getValues()
    {
        return $this->values;
    }
}

/** Input is not the only taint of a value: what the method declares itself stays */
function logEmail(ProfileState $state): void
{
    error_log((string) $state->getValues()['email']); // error: TaintedPii
}

abstract class AdminForm extends FormBase
{
    public function submitForm(array &$form, FormStateInterface $form_state): void
    {
        Markup::create((string) $form_state->getValue('name'));
    }

    /** The items that VisitorForm reads are not input here */
    public function validateForm(array &$form, FormStateInterface $form_state): void
    {
        Markup::create((string) $form_state->getValues()['name']);
        Markup::create((string) $form_state->getUserInput()['name']);
        // error: MixedArrayAccess
        Markup::create((string) $form_state->getValue('names')['first']);
        extract($form_state->getValues());
    }
}

// The permissions are of core's config module, whose directory has a skipped name
abstract class ImportBaseForm extends FormBase
{
    public function submitForm(array &$form, FormStateInterface $form_state): void
    {
        Markup::create((string) $form_state->getValue('name'));
    }
}

abstract class ImportForm extends ImportBaseForm {}

abstract class SettingsForm extends ConfigFormBase
{
    public function submitForm(array &$form, FormStateInterface $form_state): void
    {
        Markup::create((string) $form_state->getValue('name'));
    }
}

/** Only administrators can open the forms that extend it */
abstract class AdminBaseForm extends FormBase
{
    public function submitForm(array &$form, FormStateInterface $form_state): void
    {
        Markup::create((string) $form_state->getValue('name'));
    }
}

abstract class AdminAddForm extends AdminBaseForm {}

abstract class AdminEditForm extends AdminBaseForm {}

/** Administrators open it as it is, but a form that extends it asks for no permission of administrators */
abstract class SharedForm extends FormBase
{
    public function submitForm(array &$form, FormStateInterface $form_state): void
    {
        Markup::create((string) $form_state->getValue('name')); // error: TaintedHtml "Detected tainted HTML"
    }
}

abstract class SharedEditorForm extends SharedForm {}

/** The other form that extends it is GuestForm, which Psalm does not analyze */
abstract class GuestBaseForm extends FormBase
{
    public function submitForm(array &$form, FormStateInterface $form_state): void
    {
        Markup::create((string) $form_state->getValue('name')); // error: TaintedHtml "Detected tainted HTML"
    }
}

abstract class GuestAdminForm extends GuestBaseForm {}

/** The form that extends it also has a route in an attribute, and the plugin does not read who can open that one */
abstract class AttributeBaseForm extends FormBase
{
    public function submitForm(array &$form, FormStateInterface $form_state): void
    {
        Markup::create((string) $form_state->getValue('name')); // error: TaintedHtml "Detected tainted HTML"
    }
}

#[Route(path: '/attribute', name: 'example.attribute_form', requirements: ['_permission' => 'use example'])]
final class AttributeForm extends AttributeBaseForm
{
    public function getFormId(): string
    {
        return 'example_attribute';
    }

    public function buildForm(array $form, FormStateInterface $form_state): array
    {
        return $form;
    }
}

/** Such a route changes nothing for AdminForm, which has its own */
#[Route(path: '/admin/attribute', name: 'example.admin_attribute_form', requirements: ['_permission' => 'administer example'])]
final class AdminAttributeForm extends AdminForm
{
    public function getFormId(): string
    {
        return 'example_admin_attribute';
    }

    public function buildForm(array $form, FormStateInterface $form_state): array
    {
        return $form;
    }
}
