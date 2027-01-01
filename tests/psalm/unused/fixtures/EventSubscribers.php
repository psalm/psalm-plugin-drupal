<?php // Drupal calls the public methods of the event subscribers that a module registers as services

declare(strict_types=1);

namespace Drupal\example\EventSubscriber {
    use Drupal\Core\Config\ConfigCrudEvent;
    use Drupal\Core\Config\ConfigEvents;
    use Psr\Log\LoggerInterface;
    use Symfony\Component\EventDispatcher\EventSubscriberInterface;

    trait ListensToRenames
    {
        /** @return array<string, string> */
        public static function getRenameEvents(): array
        {
            return [ConfigEvents::RENAME => 'onRename'];
        }

        public function onRename(): void {}

        public function forgottenInTrait(): void {} // error: PossiblyUnusedMethod "RenameSubscriber::forgottenInTrait"

        protected function onProtected(): void {} // error: PossiblyUnusedMethod "RenameSubscriber::onProtected"
    }

    final class RenameSubscriber implements EventSubscriberInterface
    {
        use ListensToRenames;

        public static function getSubscribedEvents(): array
        {
            return self::getRenameEvents() + [ConfigEvents::DELETE => 'onProtected'];
        }
    }

    abstract class NameSubscriberBase implements EventSubscriberInterface
    {
        public function onDelete(ConfigCrudEvent $event): void
        {
            echo $event->getConfig()->getName();
        }
    }

    final class NameSubscriber extends NameSubscriberBase
    {
        public static function getSubscribedEvents(): array
        {
            return [ConfigEvents::SAVE => 'onSave', ConfigEvents::DELETE => 'onDelete'];
        }

        public function onSave(ConfigCrudEvent $event): void
        {
            echo $event->getConfig()->getName();
        }

        protected function forgotten(): void // error: PossiblyUnusedMethod "NameSubscriber::forgotten"
        {
        }
    }

    final class UnregisteredSubscriber implements EventSubscriberInterface // error: UnusedClass "UnregisteredSubscriber is never used"
    {
        public static function getSubscribedEvents(): array
        {
            return [ConfigEvents::SAVE => 'onSave'];
        }

        public function __construct(private readonly LoggerInterface $logger) {}

        public function onSave(): void
        {
            $this->logger->info('saved');
        }
    }

    final class NameLogger
    {
        public function onSave(): void // error: PossiblyUnusedMethod "NameLogger::onSave"
        {
        }
    }
}
