<?php // Translated text keeps the input of its text, and core escapes the input of its placeholders for HTML only

declare(strict_types=1);

namespace Drupal\example\TranslatedText;

use Drupal\Component\Render\FormattableMarkup;
use Drupal\Core\Database\Connection;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\PluralTranslatableMarkup;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\StringTranslation\TranslationInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

abstract class Translating
{
    use StringTranslationTrait;
}

trait Queries
{
    public function query(Connection $database): void
    {
        $database->query('SELECT ' . $this->t('@x', ['@x' => $this->input()]));
    }

    abstract protected function input(): string;
}

/** A class of core has the trait, so Psalm does not analyze the trait for this class */
final class NameForm extends FormBase
{
    public function getFormId(): string
    {
        return 'name';
    }

    public function buildForm(array $form, FormStateInterface $form_state): array
    {
        new Response((string) $this->t($this->getRequest()->query->getString('name'))); // error: TaintedHtml "Detected tainted HTML"
        new Response((string) $this->t('Name'));

        return $form;
    }

    public function submitForm(array &$form, FormStateInterface $form_state): void
    {
    }
}

/** Another class with the same t() gets the input */
final class CleanTexts
{
    use StringTranslationTrait;

    public function clean(Connection $database): void
    {
        new Response((string) $this->t('Name'));
        $database->query('SELECT ' . $this->formatPlural(2, '1 item', '@count items'));
    }
}

/** The method of the trait with the t() of core and no input */
final class CleanQueries extends Translating
{
    use Queries;

    protected function input(): string
    {
        return 'x';
    }
}

/** The same method with a t() of its own, which prints none of the input */
final class FixedQueries
{
    use Queries;

    public function __construct(private Request $request)
    {
    }

    protected function input(): string
    {
        return $this->request->query->getString('name');
    }

    /** @param array<string, string> $args */
    protected function t(string $text, array $args): TranslatableMarkup
    {
        return new TranslatableMarkup('fixed');
    }
}

/** A method of the project with the name of one of core */
final class Fixed
{
    /** @param array<string, string> $args */
    public function translate(string $text, array $args): TranslatableMarkup
    {
        return new TranslatableMarkup('fixed');
    }
}

/** A service that the translation service is injected into */
final class Service
{
    public function __construct(private TranslationInterface $translation, private Connection $database, private Request $request)
    {
    }

    public function translated(): void
    {
        $name = $this->request->query->getString('name');
        new Response((string) $this->translation->translate($name)); // error: TaintedHtml "Detected tainted HTML"
        new Response((string) $this->translation->formatPlural(2, '1 item', $name)); // error: TaintedHtml "Detected tainted HTML"
        $this->database->query('SELECT ' . $this->translation->translate('@name', ['@name' => $name])); // error: TaintedSql "Detected tainted SQL"
        $this->database->query('SELECT ' . $this->translation->formatPlural(2, '1 @name', '@name items', ['@name' => $name])); // error: TaintedSql "Detected tainted SQL"
        $this->database->query('SELECT ' . $this->translation->translate('Name'));
        $this->database->query('SELECT ' . $this->translation->formatPlural(2, '1 item', '@count items'));
    }
}

final class Texts extends Translating
{
    public function __construct(private Connection $database, private Request $request)
    {
    }

    public function text(): void
    {
        $name = $this->request->query->getString('name');
        new Response((string) $this->t($name)); // error: TaintedHtml "Detected tainted HTML"
        new Response(t($name)->render()); // error: TaintedHtml "Detected tainted HTML"
        new Response((string) new TranslatableMarkup($name)); // error: TaintedHtml "Detected tainted HTML"
        new Response((string) $this->formatPlural(2, '1 item', $name)); // error: TaintedHtml "Detected tainted HTML"
        new Response((new PluralTranslatableMarkup(2, '1 item', $name))->render()); // error: TaintedHtml "Detected tainted HTML"
        $this->database->query('SELECT ' . $this->t($name)); // error: TaintedSql "Detected tainted SQL"
        $this->database->query('SELECT ' . \Drupal::translation()->translate($name)); // error: TaintedSql "Detected tainted SQL"
        $markup = new FormattableMarkup($name, []); // error: TaintedHtml "Detected tainted HTML"
        new Response((string) $markup);
    }

    public function placeholders(string $text): void
    {
        $name = $this->request->query->getString('name');
        $arguments = ['@name' => $name, '%name' => $name, ':name' => $name];
        $this->database->query('SELECT ' . $this->t('@name %name :name', $arguments)); // error: TaintedSql "Detected tainted SQL"
        $this->database->query('SELECT ' . t('@name', args: ['@name' => $name])); // error: TaintedSql "Detected tainted SQL"
        $this->database->query('SELECT ' . \Drupal::translation()->translate('@name', $arguments)); // error: TaintedSql "Detected tainted SQL"
        $this->database->query('SELECT ' . new FormattableMarkup('%name', ['%name' => $name])); // error: TaintedSql "Detected tainted SQL"
        $this->database->query('SELECT ' . new FormattableMarkup('@id @identifier', ['@id' => $name, '@identifier' => '1'])); // error: TaintedSql "Detected tainted SQL"
        // A key that core discards, or may not have, does not hide another
        $this->database->query('SELECT ' . new FormattableMarkup('x@name', ['@name' => $name, 'x@name' => '1'])); // error: TaintedSql "Detected tainted SQL"
        $optional = ['@user' => $name];
        if ($text === '') {
            $optional['@user:'] = 'Anonymous:';
        }
        $this->database->query('SELECT ' . new FormattableMarkup('@user: hello', $optional)); // error: TaintedSql "Detected tainted SQL"
        $this->database->query('SELECT ' . $this->formatPlural(2, '1 item', '@name items', $arguments)); // error: TaintedSql "Detected tainted SQL"
        $this->database->query('SELECT ' . (new PluralTranslatableMarkup(2, 'a :name', 'b', $arguments))->render()); // error: TaintedSql "Detected tainted SQL"
        $this->database->query('SELECT ' . PluralTranslatableMarkup::createFromTranslatedString(2, '@name', $arguments)); // error: TaintedSql "Detected tainted SQL"
        $this->database->query('SELECT ' . $this->t($text, $arguments)); // error: TaintedSql "Detected tainted SQL"
        new Response((string) $this->t('@name %name :name', $arguments));
        new Response((string) new TranslatableMarkup('@name %name :name', $arguments));
        echo '<a href="' . $this->t(':name', [':name' => $name]) . '">';
    }

    /** Core prints markup as it is, but not in a URL */
    public function markup(): void
    {
        $text = $this->t($this->request->query->getString('text'));
        new Response((string) $this->t('@text', ['@text' => $text])); // error: TaintedHtml "Detected tainted HTML"
        new Response((string) $this->t(':text', [':text' => $text]));
        new Response((string) $this->t('%name', ['%name' => $text])); // error: TaintedHtml "Detected tainted HTML"
        new Response((string) $this->t('%name', ['%name' => $this->request->query->getString('text')]));
    }

    /** Core does not print these, or what it does with them is not known */
    public function notPrinted(string $key, Fixed $fixed): void
    {
        $name = $this->request->query->getString('name');
        $this->database->query('SELECT ' . $this->t('name @id', ['name' => $name, '@id' => 1]));
        $this->database->query('SELECT ' . $this->t('@name', [$key => $name]));
        $this->database->query('SELECT ' . new TranslatableMarkup('@name', $this->request->query->all()));
        $arguments = ['@id' => 1];
        $arguments[$key] = $name;
        $this->database->query('SELECT ' . $this->t('@id', $arguments));
        // The options are not placeholders
        $this->database->query('SELECT ' . t('@name', [], ['@name' => $name]));
        $this->database->query('SELECT ' . new TranslatableMarkup('@name', options: ['@name' => $name]));
        // The text has no such placeholder
        $this->database->query('SELECT ' . $this->t('1', ['@name' => $name]));
        $this->database->query('SELECT ' . new FormattableMarkup('1', ['@name' => $name]));
        $this->database->query('SELECT ' . t('Name', ['' => $name]));
        $this->database->query('SELECT ' . $this->formatPlural(2, 'one', 'many', ['@name' => $name]));
        // The longer key is replaced first, and nothing is replaced twice
        $this->database->query('SELECT ' . new FormattableMarkup('@identifier', ['@id' => $name, '@identifier' => '1']));
        $this->database->query('SELECT ' . $fixed->translate('@name', ['@name' => $name]));
        if (\extension_loaded('optional')) {
            new \Optional\Client();
        }
    }

    /** The input of another text */
    public function clean(): void
    {
        $text = $this->t('Name');
        $this->database->query('SELECT ' . $text);
        $this->database->query('SELECT ' . $text->render());
        $this->database->query('SELECT ' . t('Name'));
        $this->database->query('SELECT ' . new TranslatableMarkup('Name'));
        $this->database->query('SELECT ' . new FormattableMarkup('Name', []));
        $this->database->query('SELECT ' . $this->formatPlural(2, '1 item', '@count items'));
    }
}
