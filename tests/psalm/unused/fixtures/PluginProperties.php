<?php // Drupal reads the properties of plugin attributes, plugin annotations and constraints by name

declare(strict_types=1);

namespace Drupal\example\Attribute {
    use Drupal\Component\Plugin\Attribute\Plugin;

    #[\Attribute(\Attribute::TARGET_CLASS)]
    final class Flavor extends Plugin
    {
        public static int $count = 0; // error: PossiblyUnusedProperty "Flavor::$count"

        public function __construct(
            public readonly string $id,
            public readonly ?string $label = null,
            protected readonly array $keys = [],
            private readonly ?string $secret = null, // error: UnusedProperty "Flavor::$secret"
        ) {}
    }

    #[\Attribute(\Attribute::TARGET_CLASS)]
    final class NoPlugin
    {
        public ?string $label = null; // error: PossiblyUnusedProperty "NoPlugin::$label"
    }

    #[\Attribute(\Attribute::TARGET_CLASS)]
    final class Forgotten extends Plugin // error: UnusedClass "Forgotten is never used"
    {
        public ?string $label = null;
    }
}

namespace Drupal\example\Annotation {
    use Drupal\Component\Annotation\Plugin;

    final class Taste extends Plugin
    {
        public string $label = '';
        private ?string $secret = null; // error: UnusedProperty "Taste::$secret"
        protected ?string $note = null; // error: PossiblyUnusedProperty "Taste::$note"
    }
}

namespace Drupal\example\Plugin\Flavor {
    use Drupal\example\Annotation\Taste;
    use Drupal\example\Attribute\Flavor;
    use Drupal\example\Attribute\NoPlugin;

    #[Flavor('vanilla')]
    #[NoPlugin]
    final class Vanilla
    {
        public const ANNOTATION = Taste::class;
    }
}

namespace Drupal\example\Plugin\Validation\Constraint {
    use Symfony\Component\Validator\Constraint;

    final class SweetConstraint extends Constraint
    {
        public string $message = 'Not sweet';
    }
}
