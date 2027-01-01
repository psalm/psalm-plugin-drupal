<?php // With the Symfony plugin too, only a trusted redirect must not get input of a request

declare(strict_types=1);

namespace Drupal\example\Redirects;

use Drupal\Core\Routing\LocalRedirectResponse;
use Drupal\Core\Routing\TrustedRedirectResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

final class Login extends RedirectResponse
{
    public function __construct(string $url)
    {
        parent::__construct($url);
    }
}

/** @psalm-taint-source system_secret */
function secret(): string
{
    return 'secret';
}

function redirects(Request $request, TrustedRedirectResponse $response): void
{
    $to = $request->query->getString('to');

    new RedirectResponse($to);
    new RedirectResponse('/node?page=' . $to);
    new LocalRedirectResponse($to);
    new Login($to);

    // The stub of the suite puts this sink on the URL, as a project can
    new RedirectResponse(secret()); // error: TaintedSystemSecret "Detected tainted system secret leaking"

    new TrustedRedirectResponse($to); // error: TaintedRedirect "Detected tainted redirect target"
    $response->setTrustedTargetUrl($to); // error: TaintedRedirect "Detected tainted redirect target"

    // Only the Symfony plugin reports this, so the line proves that it is loaded
    new RedirectResponse('/node', 302, ['X-To' => $to]); // error: TaintedHeader "Detected tainted header"
}
