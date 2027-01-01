<?php // A redirect that RedirectResponseSubscriber does not check must not get input of a request

declare(strict_types=1);

namespace Drupal\example\UncheckedRedirects;

use Drupal\Component\HttpFoundation\SecuredRedirectResponse;
use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Routing\LocalRedirectResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\TerminableInterface;

abstract class AnyRedirect extends SecuredRedirectResponse
{
    #[\Override]
    protected function isSafe($url): bool
    {
        // The service is trusted
        return TRUE;
    }
}

final class ServiceRedirect extends AnyRedirect {}

final class SiteRedirect extends AnyRedirect
{
    #[\Override]
    protected function isSafe($url): bool
    {
        return !UrlHelper::isExternal($url);
    }
}

final class GuardedRedirect extends SecuredRedirectResponse
{
    #[\Override]
    protected function isSafe($url): bool
    {
        /* Only the site */
        if (UrlHelper::isExternal($url)) {
            return FALSE;
        }

        /* All of it */
        return TRUE;
    }
}

final class SeeOther extends AnyRedirect
{
    public function __construct(string $url)
    {
        parent::__construct($url, 303); // error: TaintedRedirect "Detected tainted redirect target that Drupal does not check"
    }
}

function to(Request $request): string
{
    return $request->query->getString('to');
}

function sent(Request $request, bool $other): void
{
    $response = new RedirectResponse(to($request));
    $response->prepare($request);
    $response->send(); // error: TaintedRedirect "Detected tainted redirect target that Drupal does not check"

    (new RedirectResponse(to($request)))->sendHeaders(); // error: TaintedRedirect "Detected tainted redirect target that Drupal does not check"

    $response = new RedirectResponse('/node');
    $response->send();
    if ($other) {
        $response->setTargetUrl(to($request));
    }

    $response->send(); // error: TaintedRedirect "Detected tainted redirect target that Drupal does not check"

    $response->setTargetUrl('/node');
    $response->send();

    (new LocalRedirectResponse(to($request)))->send();
}

/** @psalm-flow ($response, $label) -> return */
function labelled(RedirectResponse $response, string $label): RedirectResponse
{
    $response->headers->set('X-Label', $label);

    return $response;
}

/** setTargetUrl() replaces the URL only, not what else the object holds */
function keptByTheObject(Request $request): void
{
    $response = labelled(new RedirectResponse('/node'), to($request));
    $response->setTargetUrl('/node');
    \exec((string) $response); // error: TaintedShell "Detected tainted shell code"
}

function returned(Request $request): RedirectResponse
{
    return new RedirectResponse(to($request));
}

function make(string $url): RedirectResponse
{
    return new RedirectResponse($url);
}

function sentFromFactory(Request $request): RedirectResponse
{
    $response = make('/node');
    $response->send();

    return make(to($request));
}

function closureFactory(Request $request): RedirectResponse
{
    $make = static fn(string $url): RedirectResponse => new RedirectResponse($url);
    $response = $make('/node');
    $response->send();

    return $make(to($request));
}

function replaced(Request $request): void
{
    $response = new RedirectResponse(to($request));
    $alias = $response;
    $alias->setTargetUrl('/node');
    $response->send();

    $response = new RedirectResponse(to($request));
    $response->setStatusCode(303)->setTargetUrl('/node');
    $response->send();
}

function fluent(Request $request): void
{
    $response = new RedirectResponse('/node');
    $response->setTargetUrl(to($request))->send(); // error: TaintedRedirect "Detected tainted redirect target that Drupal does not check"

    $response = new RedirectResponse(to($request));
    $response->prepare($request)->send(); // error: TaintedRedirect "Detected tainted redirect target that Drupal does not check"

    (new RedirectResponse(to($request)))->setStatusCode(303)->send(); // error: TaintedRedirect "Detected tainted redirect target that Drupal does not check"
    (new RedirectResponse('/node'))->setTargetUrl(to($request))->send(); // error: TaintedRedirect "Detected tainted redirect target that Drupal does not check"
}

/** @return list<RedirectResponse> */
function secured(Request $request): array
{
    return [
        new ServiceRedirect(to($request)), // error: TaintedRedirect "Detected tainted redirect target that Drupal does not check"
        new SiteRedirect(to($request)),
        new GuardedRedirect(to($request)),
        new SeeOther(to($request)),
    ];
}

function parts(Request $request, string $base): void
{
    $to = to($request);
    (new RedirectResponse($base . '/' . $to))->send();
    (new RedirectResponse("$base/$to"))->send();
    (new RedirectResponse(\sprintf('%s/%s', $base, $to)))->send();

    $url = $base;
    $url .= '/' . $to;
    (new RedirectResponse($url))->send();

    $to .= '/login';
    (new RedirectResponse($to))->send(); // error: TaintedRedirect "Detected tainted redirect target that Drupal does not check"
}

function onSite(string $url): bool
{
    return !UrlHelper::isExternal($url);
}

function assertOnSite(string $url): void
{
    if (!onSite($url)) {
        throw new \InvalidArgumentException('External URL');
    }
}

function checkedBefore(Request $request): ?ServiceRedirect
{
    $to = to($request);
    if ($to !== '' && !onSite($to)) {
        return null;
    }

    return new ServiceRedirect($to);
}

/** @param array<string, true> $allowed */
function checkedKey(Request $request, array $allowed): void
{
    $to = to($request);
    if (isset($allowed[$to])) {
        (new RedirectResponse($to))->send();
    }

    $listed = to($request);
    if (\array_key_exists(array: $allowed, key: $listed)) {
        (new RedirectResponse($listed))->send();
    }
}

function checkedHome(Request $request, string $home): void
{
    $to = to($request);
    if ($to === $home) {
        (new RedirectResponse($to))->send();
    }
}

function checkedHost(Request $request): void
{
    $to = to($request);
    $host = \parse_url($to, PHP_URL_HOST);
    if ($host === 'example.com') {
        (new RedirectResponse($to))->send();
    }
}

function checkedByThrow(Request $request): void
{
    $to = to($request);
    assertOnSite($to);
    (new RedirectResponse($to))->send();
}

/** @param array<string, string> $values */
function checkedElement(array $values): void
{
    $to = '/';
    if (isset($values['to']) && onSite($values["to"])) {
        $to = $values['to'];
    }

    (new RedirectResponse($to))->send();
}

function callsCheckedElement(Request $request): void
{
    checkedElement(['to' => to($request)]);
}

function checkedInCallee(Request $request): string
{
    $to = to($request);

    return onSite($to) ? $to : '/';
}

function sendsChecked(Request $request): void
{
    (new RedirectResponse(checkedInCallee($request)))->send();
}

function checkedBySubject(Request $request): void
{
    $to = to($request);
    switch (onSite($to)) {
        case true:
            (new RedirectResponse($to))->send();
    }

    $listed = to($request);
    match (\parse_url($listed, PHP_URL_HOST)) {
        'example.com' => (new RedirectResponse($listed))->send(),
        default => null,
    };
}

function checkedTwice(Request $request): void
{
    if (onSite($request->query->getString("to"))) {
        (new RedirectResponse($request->query->getString("to")))->send();
    }
}

function noCheck(Request $request, TerminableInterface $kernel): void
{
    $to = \trim(to($request));
    if (\strlen($to) > 1 && $to !== '/node') {
        $response = new RedirectResponse($to);
        $kernel->terminate($request, $response);
        $response->send(); // error: TaintedRedirect "Detected tainted redirect target that Drupal does not check"
    }
}

$response = new RedirectResponse(to(Request::createFromGlobals()));
$response->send();
