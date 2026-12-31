<?php // The values of a form are input, unless the form is for administrators

declare(strict_types=1);

namespace Drupal\example\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\Markup;

abstract class VisitorForm extends FormBase
{
    public function submitForm(array &$form, FormStateInterface $form_state): void
    {
        Markup::create((string) $form_state->getValue('name')); // error: TaintedHtml "Detected tainted HTML"
    }
}

abstract class AdminForm extends FormBase
{
    public function submitForm(array &$form, FormStateInterface $form_state): void
    {
        Markup::create((string) $form_state->getValue('name'));
    }
}

// The permissions are of core's config module, whose directory has a skipped name
abstract class ImportForm extends FormBase
{
    public function submitForm(array &$form, FormStateInterface $form_state): void
    {
        Markup::create((string) $form_state->getValue('name'));
    }
}

abstract class SettingsForm extends ConfigFormBase
{
    public function submitForm(array &$form, FormStateInterface $form_state): void
    {
        Markup::create((string) $form_state->getValue('name'));
    }
}
