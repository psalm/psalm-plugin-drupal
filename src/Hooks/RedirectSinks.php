<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use Psalm\Plugin\EventHandler\AfterCodebasePopulatedInterface;
use Psalm\Plugin\EventHandler\Event\AfterCodebasePopulatedEvent;
use Psalm\Type\TaintKind;

/**
 * Takes away the three sinks that the Symfony plugin of Psalm puts on the URL of a RedirectResponse, redirect,
 * url_component and url_path: the redirect subscriber of core checks it. A stub cannot do it, because Psalm adds up the
 * sinks of all stubs. Other sinks of the URL stay, and so does the sink of $headers.
 */
final class RedirectSinks implements AfterCodebasePopulatedInterface
{
    /** A string, as composer.json does not require symfony/http-foundation */
    private const REDIRECT = 'Symfony\Component\HttpFoundation\RedirectResponse';

    #[\Override]
    public static function afterCodebasePopulated(AfterCodebasePopulatedEvent $event): void
    {
        $classes = $event->getCodebase()->classlike_storage_provider;
        if (!$classes->has(self::REDIRECT)) {
            return;
        }

        $url = $classes->get(self::REDIRECT)->methods['__construct']->params[0] ?? null;
        if ($url !== null) {
            $url->sinks &= ~(TaintKind::INPUT_REDIRECT | TaintKind::INPUT_URL_COMPONENT | TaintKind::INPUT_URL_PATH);
        }
    }
}
