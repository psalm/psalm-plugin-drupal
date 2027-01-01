<?php // The event dispatcher calls the public methods of an event subscriber of core

declare(strict_types=1);

namespace Drupal\Core\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;

final class GuestSubscriber implements EventSubscriberInterface
{
    /** @return array<string, string> */
    #[\Override]
    public static function getSubscribedEvents(): array
    {
        return ['guest' => 'onGuest'];
    }

    public function onGuest(): void
    {
    }
}

final class GuestLogger
{
    public function onGuest(): void // error: PossiblyUnusedMethod "GuestLogger::onGuest"
    {
    }
}
