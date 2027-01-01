<?php // The methods of a #[Hook] have the types of the declarations

declare(strict_types=1);

namespace Drupal\example\Attribute {
    use Drupal\Core\Hook\Attribute\Hook;

    #[\Attribute(\Attribute::TARGET_METHOD)]
    final class NamedHook extends Hook
    {
    }

    #[\Attribute(\Attribute::TARGET_METHOD)]
    final class DeleteHook extends Hook
    {
        public function __construct(string $label)
        {
            parent::__construct('entity_delete', module: $label);
        }
    }
}

namespace Drupal\example\Hook {
    use Drupal\Core\Hook\Attribute\Hook;
    use Drupal\example\Attribute\DeleteHook;
    use Drupal\example\Attribute\NamedHook;

    use function Psalm\Testing\assertType;

    final class ExampleHooks
    {
        private const NAME = 'entity_create';

        #[Hook('entity_insert')]
        #[Hook('entity_update')]
        public function changed($entity)
        {
            assertType('\Drupal\Core\Entity\EntityInterface', $entity);
        }

        #[Hook('entity_view_mode_alter')]
        #[Hook('form_alter')]
        public function both(&$a, $b)
        {
            assertType('array|string', $a);
            assertType('\Drupal\Core\Entity\EntityInterface|\Drupal\Core\Form\FormStateInterface', $b);
        }

        /** The second hook has no second parameter */
        #[Hook('entity_bundle_create')]
        #[Hook('cache_flush')]
        public function either($a) // error: MissingParamType
        {
        }

        /** Nothing declares the second hook */
        #[Hook('entity_insert')]
        #[Hook('nope')]
        public function partly($entity) // error: MissingParamType, MissingReturnType
        {
        }

        #[Hook('help')]
        public function help($route_name)
        {
            return ['#markup' => $route_name];
        }

        #[Hook(hook: self::NAME)]
        public function constant($entity)
        {
            assertType('\Drupal\Core\Entity\EntityInterface', $entity);
        }

        #[Hook('form_node_form_alter')]
        public function placeholder(&$form)
        {
            assertType('array', $form);
        }

        #[NamedHook('entity_insert')]
        public function subclass($entity)
        {
            assertType('\Drupal\Core\Entity\EntityInterface', $entity);
        }

        /** The first argument is not the name of the hook */
        #[DeleteHook('form_alter')]
        public function unknownArgument($entity) // error: MissingParamType, MissingReturnType
        {
        }

        #[Hook('entity_insert')]
        public function declared(\Drupal\node\NodeInterface $entity, $other = null): void // error: MissingParamType
        {
            assertType('\Drupal\node\NodeInterface', $entity);
        }

        /** Drupal reads the attributes of public methods only */
        #[Hook('entity_insert')]
        private function hidden($entity) // error: MissingParamType, MissingReturnType
        {
        }

        /** Implements hook_entity_insert(), says the docblock of a method, which is no proof. */
        public function documented($entity) // error: MissingParamType, MissingReturnType
        {
        }
    }

    #[Hook('entity_delete')]
    #[Hook('entity_predelete', 'run')]
    #[Hook('form_alter', method: 'RUN')]
    final class InvokedHook
    {
        public function __invoke($entity)
        {
            assertType('\Drupal\Core\Entity\EntityInterface', $entity);
        }

        public function run($a)
        {
            assertType('array|\Drupal\Core\Entity\EntityInterface', $a);
        }
    }

    /** The two attributes name the same method */
    #[Hook('entity_insert')]
    #[Hook('form_alter', method: '__invoke')]
    final class InvokedTwiceHook
    {
        public function __invoke(&$a)
        {
            assertType('array|\Drupal\Core\Entity\EntityInterface', $a);
        }
    }

    /** Each class that uses the trait shares the method, and its parents can declare other types */
    trait InsertHooks
    {
        #[Hook('entity_insert')]
        public function insert($entity) // error: MissingParamType, MissingReturnType
        {
        }
    }

    final class TraitHooks
    {
        use InsertHooks;
    }

    interface Inserter
    {
        /**
         * @param \Drupal\node\NodeInterface $entity
         */
        public function insertNode($entity): void;
    }

    /** The interface declares the types */
    final class InterfaceHooks implements Inserter
    {
        #[Hook('entity_insert')]
        public function insertNode($entity): void
        {
            assertType('\Drupal\node\NodeInterface', $entity);
        }
    }

    abstract class DocumentedBase
    {
        /**
         * @return array<string, string>
         */
        abstract public function info($route_name); // error: MissingParamType
    }

    /** The parent declares a type of the result, but none of the parameter */
    final class DocumentedHooks extends DocumentedBase
    {
        #[Hook('help')]
        public function info($route_name) // error: InvalidReturnType
        {
            assertType('string', $route_name);

            return ['a' => 1]; // error: InvalidReturnStatement
        }
    }

    interface Counter
    {
        /**
         * @return int
         */
        public function count();
    }

    final class CounterHooks implements Counter
    {
        #[Hook('help')]
        public function count() // error: InvalidReturnType
        {
            return 'text'; // error: InvalidReturnStatement
        }
    }

    interface Themer
    {
        /**
         * @param array $existing
         */
        public function theme($existing); // error: MissingReturnType
    }

    /** The interface documents only the parameter */
    final class ThemerHooks implements Themer
    {
        #[Hook('theme')]
        public function theme($existing) // error: InvalidReturnType
        {
            return 5; // error: InvalidReturnStatement
        }
    }

    abstract class FallibleBase
    {
        /**
         * @return array<string, string>|false
         */
        abstract public function read();
    }

    final class FallibleHooks extends FallibleBase
    {
        #[Hook('theme')]
        public function read()
        {
            return random_int(0, 1) === 1 ? ['a' => 'b'] : false;
        }
    }

    function callFallible(FallibleHooks $hooks): string
    {
        $value = $hooks->read();

        return $value === false ? '' : implode('', $value);
    }

    abstract class SharedHooks
    {
        /** As with a trait, other classes can inherit the method */
        public function shared($entity) // error: MissingParamType, MissingReturnType
        {
        }
    }

    #[Hook('entity_insert', 'shared')]
    final class InheritingHooks extends SharedHooks
    {
    }

    class BaseHooks
    {
        /** A subclass has its own types, which would no longer fit */
        #[Hook('entity_insert')]
        public function insert($entity) // error: MissingParamType, MissingReturnType
        {
        }
    }

    final class ChildHooks extends BaseHooks
    {
        public function insert($entity): int // error: MissingParamType
        {
            return 1;
        }
    }
}
