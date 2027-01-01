<?php // The class resolver of Drupal takes `'name:method'`, where the name is a service or a class

declare(strict_types=1);

namespace Acme\Cart {
    /** Only the callback makes the container create it: the text of the YAML file counts classes of Drupal only */
    final class Badge
    {
        public function __construct() {}

        public function render(): array
        {
            return [];
        }
    }
}

namespace Drupal\example\LazyBuilder {
    use Drupal\Core\Hook\Attribute\Hook;

    interface CartBuilderInterface {}

    final class CartBuilder implements CartBuilderInterface
    {
        public function renderCart(string $id): array
        {
            return [];
        }

        public function renderSummary(): array
        {
            return [];
        }

        /** Named on the interface, which is an alias of the service */
        public function renderTotals(): void {}

        /** Only a name with a leading backslash names it, which is not the ID of the alias */
        public function renderBadge(): void {} // error: PossiblyUnusedMethod "CartBuilder::renderBadge"

        /** Only an unknown service names it */
        public function forgotten(): void {} // error: PossiblyUnusedMethod "CartBuilder::forgotten"
    }

    final class MenuBuilder
    {
        public static function create(): self
        {
            return new self();
        }

        public function renderMenu(): array
        {
            return [];
        }
    }

    /** Only a misspelled method names it */
    final class TypoBuilder {} // error: UnusedClass "TypoBuilder is never used"

    abstract class CartHooksBase
    {
        /** `static::class` is not a literal here */
        protected function baseLinks(): array
        {
            return ['#lazy_builder' => [static::class . ':fromStatic', []]];
        }

        public function fromStatic(): void {}
    }

    final class CartHooks extends CartHooksBase
    {
        #[Hook('page_bottom')]
        public function pageBottom(): array
        {
            return [
                ['#lazy_builder' => ['example.cart:renderCart', []]],
                ['#lazy_builder' => ['acme.badge:render', []]],
                ['#lazy_builder' => ['example.cart_alias:renderSummary', []]],
                ['#lazy_builder' => ['example.unknown:forgotten', []]],
                ['#lazy_builder' => ['Drupal\example\LazyBuilder\MenuBuilder:renderMenu', []]],
                ['#lazy_builder' => [CartBuilderInterface::class . ':renderTotals', []]],
                ['#lazy_builder' => ['Drupal\example\LazyBuilder\TypoBuilder:rendr', []]],
                ['#lazy_builder' => ['\Drupal\example\LazyBuilder\CartBuilderInterface' . ':renderBadge', []]],
                $this->baseLinks(),
                ['#lazy_builder' => [get_class($this) . ':fromGetClass', []]],
                // An object is not the name of its class
                ['#lazy_builder' => [$this . ':fromObject', []]], // error: ImplicitToStringCast
            ];
        }

        public function fromGetClass(): void {}

        public function fromObject(): void {} // error: PossiblyUnusedMethod "CartHooks::fromObject"

        public function __toString(): string
        {
            return '';
        }
    }
}
