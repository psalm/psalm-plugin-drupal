<?php // With the Symfony plugin too, a redirect that Drupal does not check must not get input of a request

declare(strict_types=1);

namespace Drupal\example\UncheckedRedirects;

use Drupal\Component\HttpFoundation\SecuredRedirectResponse;
use Drupal\Component\Utility\UrlHelper;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

final class AnyRedirect extends SecuredRedirectResponse
{
    #[\Override]
    protected function isSafe($url): bool
    {
        return TRUE;
    }
}

function redirects(Request $request): RedirectResponse
{
    $to = $request->query->getString('to');

    new AnyRedirect($to); // error: TaintedRedirect "Detected tainted redirect target that Drupal does not check"
    (new RedirectResponse($to))->send(); // error: TaintedRedirect "Detected tainted redirect target that Drupal does not check"

    $checked = $request->query->getString('checked');
    if (!UrlHelper::isExternal($checked)) {
        (new RedirectResponse($checked))->send();
    }

    return new RedirectResponse($to);
}
