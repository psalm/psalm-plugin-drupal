<?php // Drupal decides the signature of hooks and callbacks, so their unused parameters are not reported

declare(strict_types=1);

namespace Drupal\example\Attribute {
    use Drupal\Core\Hook\Attribute\Hook;

    #[\Attribute(\Attribute::TARGET_METHOD)]
    final class CronHook extends Hook
    {
    }
}

namespace Drupal\example\Hook {
    use Drupal\Core\Entity\EntityInterface;
    use Drupal\Core\Hook\Attribute\Hook;
    use Drupal\Core\Session\AccountInterface;
    use Drupal\example\Attribute\CronHook;
    use Drupal\user\UserInterface;

    abstract class EntityHooksBase
    {
        #[Hook('entity_insert')]
        public function entityInsert(EntityInterface $entity): void {}
    }

    trait AccountHooks
    {
        #[Hook('user_logout')]
        public function userLogout(AccountInterface $account): void {}

        #[Hook('user_login')]
        protected function userLogin(
            UserInterface $account, // error: PossiblyUnusedParam "Param #1"
        ): void {}

        public function entityLoad(array $entities): void {}

        #[Hook('entity_delete')]
        public function entityDelete(
            EntityInterface $entity, // error: PossiblyUnusedParam "Param #1"
        ): void {}

        #[Hook('entity_update')]
        protected function entityUpdate(EntityInterface $entity): void {}
    }

    #[Hook('entity_load', method: 'load')]
    final class EntityHooks extends EntityHooksBase
    {
        use AccountHooks {
            entityLoad as load;
            entityDelete as protected;
            entityUpdate as public;
        }

        public function __construct(
            AccountInterface $current_user, // error: UnusedParam "Param #1"
        ) {}

        /** All parameters, also those after a used one */
        #[Hook('entity_access')]
        public function entityAccess(EntityInterface $entity, string $operation, AccountInterface $account): string
        {
            return $operation;
        }

        #[CronHook('entity_create')]
        public function entityCreate(EntityInterface $entity): void {}

        public function noHook( // error: PossiblyUnusedMethod "EntityHooks::noHook"
            EntityInterface $entity, // error: UnusedParam "Param #1"
        ): void {}

        #[Hook('entity_predelete')]
        private function entityPredelete(
            EntityInterface $entity, // error: UnusedParam "Param entity"
        ): void {}
    }

    #[Hook('node_presave', method: 'named')]
    #[Hook('node_insert', 'positional')]
    #[Hook('node_update', method: self::TARGET)]
    final class NodeHooks
    {
        private const TARGET = 'constant';

        public function named(EntityInterface $node): void {}

        public function positional(EntityInterface $node): void {}

        public function constant(EntityInterface $node): void {}
    }

    trait ViewHooks
    {
        public function entityView(
            array $build, // error: PossiblyUnusedParam "Param #1"
        ): void {}

        protected function entityViewAlter(array $build): void {}
    }

    abstract class ViewHooksBase
    {
        use ViewHooks {
            entityView as protected;
            entityViewAlter as public;
        }
    }

    #[Hook('entity_view', method: 'entityView')]
    #[Hook('entity_view_alter', method: 'entityViewAlter')]
    final class SubclassHooks extends ViewHooksBase {}

    final class HandlerHooks
    {
        #[Hook('entity_bundle_create', method: 'bundleCreate')]
        public function marker( // error: PossiblyUnusedMethod "HandlerHooks::marker"
            string $entity_type_id, // error: UnusedParam "Param #1"
        ): void {}

        public function bundleCreate(string $entity_type_id, string $bundle): void {}

        /** Core reads the attributes of public methods only */
        #[Hook('user_logout', method: 'handle')]
        protected function hidden(): void {} // error: PossiblyUnusedMethod "HandlerHooks::hidden"

        public function handle( // error: PossiblyUnusedMethod "HandlerHooks::handle"
            AccountInterface $account, // error: UnusedParam "Param #1"
        ): void {}
    }

    #[Hook('user_cancel')]
    final class UserCancelHook
    {
        public function __invoke(array $edit, UserInterface $account, string $method): void {}
    }
}

namespace Drupal\example\Cron {
    use Drupal\Core\Hook\Attribute\Hook;

    /** Core does not discover it here */
    #[Hook('cron')]
    final class MisplacedCronHook // error: UnusedClass "MisplacedCronHook is never used"
    {
        public function __invoke(): void {}
    }
}

namespace Drupal\example\Element {
    use Drupal\Core\Form\FormStateInterface;
    use Drupal\Core\Security\Attribute\TrustedCallback;
    use Symfony\Component\DependencyInjection\ContainerInterface;

    \class_alias(Callbacks::class, 'Drupal\example\Legacy');

    final class Callbacks
    {
        public function __construct(
            string $unused = '', // error: UnusedParam "Param #1"
        ) {}

        public static function create(
            ContainerInterface $container, // error: UnusedParam "Param #1"
        ): self {
            return new self();
        }

        public static function process(array &$element, FormStateInterface $form_state): array
        {
            return $element;
        }

        public static function afterBuild(array $element, FormStateInterface $form_state): array
        {
            return $element;
        }

        #[TrustedCallback]
        public static function preRender(array $element): array
        {
            return [];
        }
    }
}

namespace Drupal\example\EventSubscriber {
    use Drupal\Core\Config\ConfigCrudEvent;
    use Drupal\Core\Config\ConfigEvents;
    use Symfony\Component\EventDispatcher\EventSubscriberInterface;

    final class ConfigSubscriber implements EventSubscriberInterface
    {
        public static function getSubscribedEvents(): array
        {
            return [ConfigEvents::SAVE => 'onSave'];
        }

        public function onSave(
            ConfigCrudEvent $event, // error: UnusedParam "Param #1"
        ): void {}
    }
}

namespace Drupal\example\Controller {
    use Drupal\Core\Session\AccountInterface;
    use Symfony\Component\Routing\Attribute\Route;

    final class AccountController
    {
        #[Route(path: '/account', name: 'example.account')]
        public function view(
            AccountInterface $account, // error: UnusedParam "Param #1"
        ): array {
            return [];
        }
    }
}

namespace Drupal\example\Form {
    use Drupal\Core\Form\FormBase;
    use Drupal\Core\Config\ConfigCrudEvent;
    use Drupal\Core\Form\FormStateInterface;
    use Drupal\example\EventSubscriber\ConfigSubscriber;
    use Symfony\Component\Routing\Attribute\Route;

    #[Route(path: '/callbacks', name: 'example.callbacks')]
    final class CallbackForm extends FormBase
    {
        public function getFormId(): string
        {
            return 'example_callbacks';
        }

        public function buildForm(array $form, FormStateInterface $form_state): array
        {
            $form['#element_validate'] = ['::validateTitle', [$this, 'validateBody']];
            $form['#process'] = [[self::class, 'processTitle'], [static::class, 'processBody']];
            $form['#submit'] = [[get_class($this), 'save']];
            $form['#after_build'] = [['\Drupal\example\Element\Callbacks', 'process']];
            $form['#after_build'][] = ['Drupal\example\Legacy', 'afterBuild'];
            $form['#validate'] = [[$this, '1' => 'validateTags']];
            // With this key it is data, not a callback
            $form['#data'] = [$this, 'label' => 'noCallback'];
            $form['#pre_render'] = [['Drupal\example\Element\Callbacks', 'preRender']];
            (new ConfigSubscriber())->onSave(new ConfigCrudEvent(\Drupal::config('system.site')));
            $form['#element'] = 'Drupal\example\Element\Callbacks';

            return $form;
        }

        public function submitForm(array &$form, FormStateInterface $form_state): void {}

        public function validateTitle(array &$element, FormStateInterface $form_state): void {}

        public function validateBody(array &$element, FormStateInterface $form_state): void {}

        public static function processTitle(array &$element, FormStateInterface $form_state): array
        {
            return $element;
        }

        public static function processBody(array &$element, FormStateInterface $form_state): array
        {
            return $element;
        }

        public static function save(array &$form, FormStateInterface $form_state): void {}

        public function validateTags(array &$form, FormStateInterface $form_state): void {}

        public function noCallback( // error: PossiblyUnusedMethod "CallbackForm::noCallback"
            FormStateInterface $form_state, // error: UnusedParam "Param #1"
        ): void {}
    }
}

namespace {
    use Drupal\Core\Entity\EntityInterface;
    use Drupal\Core\Form\FormStateInterface;
    use Drupal\Core\Session\AccountInterface;

    /**
     * Implements hook_form_alter().
     */
    function example_form_alter(array &$form, FormStateInterface $form_state, string $form_id): void {}

    /** Implements hook_ENTITY_TYPE_presave() for nodes. */
    function example_node_presave(EntityInterface $node): void {}

    function example_user_logout(
        AccountInterface $account, // error: UnusedParam "Param account"
    ): void {}

    /** Helper of the module that implements hook_cron(). */
    function example_cleanup(
        int $limit, // error: UnusedParam "Param limit"
    ): void {}
}
