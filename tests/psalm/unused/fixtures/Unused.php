<?php // Drupal calls what YAML, a namespace or an attribute names, and nothing else

declare(strict_types=1);

namespace Drupal\example\Controller {
    use Drupal\example\Routing\AdminRoute;
    use Drupal\example\Shared\ReportActions;
    use Symfony\Component\Console\Attribute\AsCommand;
    use Symfony\Component\Routing\Attribute\Route;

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

    final class AttributeController
    {
        #[Route(path: '/attribute', name: 'example.attribute')]
        public function page(): string
        {
            return '';
        }

        #[AdminRoute(path: '/attribute/admin', name: 'example.attribute.admin')]
        public function adminPage(): void
        {
        }

        public function noRoute(): void // error: PossiblyUnusedMethod "AttributeController::noRoute"
        {
        }
    }

    #[Route('/reports')]
    final class ReportController
    {
        use ReportActions {
            download as export;
        }

        public function noRoute(): void // error: PossiblyUnusedMethod "ReportController::noRoute"
        {
        }
    }

    abstract class ReportServiceBase
    {
        public function inherited(): void
        {
        }

        public function forgottenInherited(): void // error: PossiblyUnusedMethod
        {
        }
    }

    final class ReportServiceController extends ReportServiceBase
    {
        public function build(): void
        {
        }

        public function title(): void
        {
        }

        public function access(): void
        {
        }

        /** @return array<never, never> */
        public function routes(): array
        {
            return [];
        }

        public function singleColon(): void
        {
        }

        public function forgotten(): void // error: PossiblyUnusedMethod
        {
        }
    }

    final class ForgottenController // error: UnusedClass "ForgottenController is never used"
    {
    }

    #[AsCommand(name: 'example:misplaced')]
    final class MisplacedCommand // error: UnusedClass "MisplacedCommand is never used"
    {
    }
}

namespace Acme\Report {
    /** No info.yml has this namespace, only a route names the method */
    final class Report
    {
        public function build(): void
        {
        }
    }
}

namespace Drupal\example\Shared {
    use Symfony\Component\Routing\Attribute\Route;

    trait ReportActions
    {
        #[Route(path: '/list', name: 'example.reports')]
        public function list(): void
        {
        }

        #[Route(path: '/download', name: 'example.reports.download')]
        public function download(): void
        {
        }

        public function forgotten(): void // error: PossiblyUnusedMethod "ReportController::forgotten"
        {
        }
    }
}

namespace Drupal\example\Form {
    use Drupal\Core\Form\FormBase;
    use Drupal\Core\Form\FormStateInterface;
    use Symfony\Component\Routing\Attribute\Route;

    #[Route(path: '/settings', name: 'example.settings')]
    final class SettingsForm extends FormBase
    {
        public function getFormId(): string
        {
            return 'example_settings';
        }

        public function buildForm(array $form, FormStateInterface $form_state): array
        {
            return $form;
        }

        public function submitForm(array &$form, FormStateInterface $form_state): void
        {
        }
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

    #[Hook('help', method: 'help')]
    #[Hook('theme', 'theme')]
    #[Hook('cron', method: self::TARGET)]
    final class ClassHooks
    {
        private const TARGET = 'cron';

        public function cron(): void
        {
        }

        public function help(): void
        {
        }

        public function theme(): void
        {
        }

        public function noHook(): void // error: PossiblyUnusedMethod "ClassHooks::noHook"
        {
        }
    }
}

namespace Drupal\example\Command {
    use Symfony\Component\Console\Attribute\AsCommand;

    #[AsCommand(name: 'example:run')]
    final class RunCommand
    {
        public function __invoke(): int
        {
            return 0;
        }
    }

    final class ForgottenCommand // error: UnusedClass "ForgottenCommand is never used"
    {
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
