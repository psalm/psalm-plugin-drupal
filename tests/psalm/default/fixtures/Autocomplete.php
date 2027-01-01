<?php // The autocomplete of core prints the label of a match as HTML

declare(strict_types=1);

namespace Drupal\example\Autocomplete;

use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\Xss;
use Drupal\Core\Cache\CacheableJsonResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

final class MatchController
{
    public function inline(Request $request): JsonResponse // error: TaintedHtml "Detected tainted HTML"
    {
        $text = $request->query->getString('q');

        return new JsonResponse([['value' => $text, 'label' => "Create <em>$text</em>"]]);
    }

    public function loop(string $name): CacheableJsonResponse // error: TaintedHtml "Detected tainted HTML"
    {
        $matches = [];
        foreach ([1, 2] as $id) {
            $matches[] = ['value' => $id, 'label' => $name . $id];
        }

        $response = new CacheableJsonResponse();
        $response->setData($matches);

        return $response;
    }

    public function keyed(string $name): JsonResponse // error: TaintedHtml "Detected tainted HTML"
    {
        $matches = [['label' => ''], ['label' => '']];
        // The loop that stays silent must escape
        foreach ($matches as $id => $match) {
            $matches[$id]['label'] = $name . $match['label'];
        }

        return new JsonResponse($matches);
    }

    public function helper(Request $request): JsonResponse // error: TaintedHtml "Detected tainted HTML"
    {
        return new JsonResponse($this->find($request->query->getString('q')));
    }

    public function silent(Request $request): JsonResponse
    {
        $text = $request->query->getString('q');
        // The response as text is what is sent, which no browser shows
        echo new JsonResponse([$text]);

        // Not on $text: a match would narrow it to the literal of the arm, which has no taint
        return match ($request->query->getString('case')) {
            'escaped' => new JsonResponse([['value' => $text, 'label' => Html::escape($text)]]),
            'object' => new JsonResponse($this->item($text)),
            'message' => new JsonResponse("No $text", 404),
            'sparse' => new JsonResponse([5 => ['label' => $text]]),
            'mixed' => new JsonResponse($request->query->all()['q']),
            'int' => new JsonResponse([['label' => (int) $text]]),
            'specialized' => $this->specialized(Html::escape($text)),
            default => new JsonResponse([['value' => $text, 'label' => 'x', 'name' => $text]]),
        };
    }

    // setData() replaces what the response had, in the variable and in what it returns
    public function replaced(Request $request): JsonResponse
    {
        $response = $this->respond($request->query->getString('q'));
        $returned = $response->setData([]);

        return $request->query->has('q') ? $response : $returned;
    }

    // Psalm keeps the taints of the labels that these loops replace
    public function byReference(Request $request): JsonResponse
    {
        $matches = $this->find($request->query->getString('q'));
        // The branch that is skipped gives the array the taints it had before
        if ($matches) {
            $matches = \array_values($matches);
            $matches = \array_slice($matches, 0, 10);
            foreach ($matches as &$match) {
                $match['label'] = Html::escape($match['label']);
            }
            unset($match);
        }

        return new JsonResponse($matches);
    }

    public function byKey(Request $request): JsonResponse
    {
        $matches = $this->find($request->query->getString('q'));
        foreach ($matches as $key => $match) {
            $matches[$key]['label'] = Xss::filter($match['label']);
        }

        // An escaped value adds nothing to escape
        $matches[] = ['label' => Html::escape($request->query->getString('more'))];

        return new JsonResponse(\array_values($matches));
    }

    // The loop escapes what the array has then, not a later match
    public function appended(Request $request): JsonResponse // error: TaintedHtml "Detected tainted HTML"
    {
        $text = $request->query->getString('q');
        $matches = $this->find($text);
        foreach ($matches as &$match) {
            $match['label'] = Html::escape($match['label']);
        }

        $matches[] = ['label' => $text];

        return new JsonResponse($matches);
    }

    public function unnamed(Request $request): JsonResponse
    {
        $response = new JsonResponse($this->find($request->query->getString('q')));
        // The object is no HTML, also as JSON
        echo \json_encode($response);

        return $response;
    }

    /** @return array<array-key, string> an object, which the type does not tell */
    private function item(string $text): array
    {
        return ['label' => $text];
    }

    private function respond(string $text): JsonResponse
    {
        return new JsonResponse($this->find($text));
    }

    /** @psalm-taint-specialize */
    private function specialized(string $label): JsonResponse
    {
        return new JsonResponse([['label' => $label]]);
    }

    /** @return array<int, array{label: string}> */
    private function find(string $text): array
    {
        return [['label' => $text]];
    }
}

/**
 * @param array<string, array<string, mixed>> $form
 * @return array<string, array<string, mixed>>
 */
function form(array $form): array
{
    $form['inline'] = ['#type' => 'textfield', '#autocomplete_route_name' => 'example.autocomplete.inline'];
    // Two forms name one route, and it is one issue
    $form['again'] = ['#type' => 'textfield', '#autocomplete_route_name' => 'example.autocomplete.inline'];
    $form['loop']['#autocomplete_route_name'] = 'example.autocomplete.loop';
    $form['keyed']['#autocomplete_route_name'] = 'example.autocomplete.keyed';
    $form['helper']['#autocomplete_route_name'] = 'example.autocomplete.helper';
    $form['silent']['#autocomplete_route_name'] = 'example.autocomplete.silent';
    $form['by_reference']['#autocomplete_route_name'] = 'example.autocomplete.by_reference';
    $form['by_key']['#autocomplete_route_name'] = 'example.autocomplete.by_key';
    $form['replaced']['#autocomplete_route_name'] = 'example.autocomplete.replaced';
    $form['appended']['#autocomplete_route_name'] = 'example.autocomplete.appended';
    // Only a literal name links a controller
    $route = 'example.autocomplete.unnamed';
    $form['unnamed']['#autocomplete_route_name'] = $route;

    return $form;
}
