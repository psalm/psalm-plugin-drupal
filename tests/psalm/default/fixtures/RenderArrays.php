<?php // The keys of a render array and the arrays of an entity form have a type, and input in them is still followed

declare(strict_types=1);

namespace RenderArrays;

use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Entity\EntityForm;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\Element;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

use function Psalm\Testing\assertType;

/** A numeric key is an int: ['5' => []] has the child 5 */
function keys(array $recipe): void
{
    assertType('list<array-key>', Element::children($recipe));
    assertType('list<array-key>', Element::children($recipe, true));
    assertType('list<array-key>', Element::getVisibleChildren($recipe));
    assertType('array<int, string>', Element::properties($recipe));
}

/** The type is of the code of core, so an override has its own */
final class RecipeElement extends Element
{
    /** properties() asks this method */
    #[\Override]
    public static function property($key): bool
    {
        return is_int($key);
    }

    #[\Override]
    public static function getVisibleChildren(array $elements)
    {
        $keys = self::children($elements);
        assertType('list<array-key>', $keys);

        return array_filter($keys, is_string(...)); // leaves gaps
    }

    public static function inherited(array $recipe): void
    {
        assertType('list<array-key>', parent::getVisibleChildren($recipe));
        assertType('array', static::children($recipe));
        assertType('array', parent::properties($recipe));
    }
}

function keysOfSubclass(array $recipe): void
{
    assertType('list<array-key>', RecipeElement::children($recipe));
    assertType('array', RecipeElement::getVisibleChildren($recipe));
    assertType('array', RecipeElement::properties($recipe));
}

class RecipeForm extends EntityForm
{
    #[\Override]
    public function form(array $form, FormStateInterface $form_state): array
    {
        $form = parent::form($form, $form_state);
        assertType('array', $form);

        return $form;
    }

    /** Core allows NULL here, so the override does not get the type of its parent */
    #[\Override]
    protected function actionsElement(array $form, FormStateInterface $form_state) // error: MissingReturnType
    {
        $actions = parent::actionsElement($form, $form_state);
        assertType('array', $actions);

        return isset($form['#preview']) ? null : $actions;
    }
}

final class SoupForm extends RecipeForm
{
    #[\Override]
    protected function actionsElement(array $form, FormStateInterface $form_state): array
    {
        // This runs the override above, not the code of core
        assertType('mixed', parent::actionsElement($form, $form_state));

        return [];
    }
}

final class ArticleForm extends ContentEntityForm
{
    #[\Override]
    public function form(array $form, FormStateInterface $form_state): array
    {
        assertType('array', parent::actionsElement($form, $form_state));
        // A subclass can override the method
        assertType('mixed', $this->actionsElement($form, $form_state));
        assertType('mixed', static::actionsElement($form, $form_state));

        $form = parent::form($form, $form_state);
        assertType('array', $form);

        return $form;
    }
}

/** children() gets the array by reference and sorts it: the values stay input */
function sorted(Request $request): Response
{
    $recipe = ['#title' => (string) $request->query->get('title'), 'bake' => ['#weight' => 2], 'mix' => ['#weight' => 1]];
    Element::children($recipe, true);
    assertType('array', $recipe);

    return new Response((string) $recipe['#title']); // error: TaintedHtml "Detected tainted HTML"
}

function eachChild(Request $request): Response
{
    $recipe = ['step' => ['#title' => (string) $request->query->get('title')]];
    $html = '';
    foreach (Element::children($recipe) as $key) {
        // error: MixedArrayAccess
        $html .= (string) $recipe[$key]['#title'];
    }

    return new Response($html); // error: TaintedHtml "Detected tainted HTML"
}

/** The input of the calls above does not reach the array of this one */
function withoutInput(): Response
{
    $recipe = ['#title' => 'Soup', 'bake' => ['#weight' => 2], 'mix' => ['#weight' => 1]];
    Element::children($recipe, true);

    return new Response((string) $recipe['#title']);
}
