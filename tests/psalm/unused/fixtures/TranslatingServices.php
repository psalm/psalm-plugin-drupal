<?php // The t() of core reads the translation service that a class gives to the property of the trait

declare(strict_types=1);

namespace Drupal\example\TranslatingServices;

use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\StringTranslation\TranslationInterface;

final class Greeting
{
    use StringTranslationTrait;

    /** @var TranslationInterface */
    protected $stringTranslation;
    protected ?TranslationInterface $forgotten = null; // error: PossiblyUnusedProperty "Greeting::$forgotten"

    public function __construct(TranslationInterface $translation)
    {
        $this->stringTranslation = $translation;
        $this->forgotten = $translation;
    }

    public function greet(): TranslatableMarkup
    {
        return $this->t('Hello');
    }
}

echo (new Greeting(\Drupal::translation()))->greet()->render();
