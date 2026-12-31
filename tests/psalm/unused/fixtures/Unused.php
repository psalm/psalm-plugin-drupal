<?php // Drupal calls what YAML, a namespace or a #[Hook] names, and nothing else

declare(strict_types=1);

namespace Drupal\example\Controller {
    final class HelloController
    {
        public function hello(string $name): string
        {
            return $name;
        }

        public function admin(string $name): string
        {
            return $name;
        }

        /** @see \Drupal\example\Controller\HelloController::forgotten() does not use it */
        public function forgotten(): void // error: PossiblyUnusedMethod "HelloController::forgotten"
        {
        }
    }

    final class ForgottenController // error: UnusedClass "ForgottenController is never used"
    {
    }
}

namespace Drupal\example\Hook {
    use Drupal\Core\Hook\Attribute\Hook;

    final class ExampleHooks
    {
        #[Hook('cron')]
        public function cron(): void
        {
        }

        public function noHook(): void // error: PossiblyUnusedMethod "Cannot find any calls to method Drupal\example\Hook\ExampleHooks::noHook"
        {
        }
    }
}

namespace Drupal\example\Element {
    use Drupal\Core\Render\Element\ElementInterface;

    abstract class Example implements ElementInterface
    {
        /** @return array<string, mixed> */
        public function getInfo(): array
        {
            return ['#process' => [[self::class, 'process']], '#pre_render' => [[$this, 'preRender']]];
        }

        public static function process(): void
        {
        }

        public function preRender(): void
        {
        }

        public static function forgotten(): void // error: PossiblyUnusedMethod "Cannot find any calls to method Drupal\example\Element\Example::forgotten"
        {
        }
    }
}
