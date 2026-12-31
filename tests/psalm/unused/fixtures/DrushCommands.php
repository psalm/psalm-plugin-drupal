<?php // Drush calls the methods with a command or a hook, by attribute or annotation

declare(strict_types=1);

// Drush is no dependency of the plugin
namespace Drush\Attributes {
    /** @api */
    #[\Attribute(\Attribute::TARGET_METHOD)]
    class Command
    {
        public function __construct(public string $name) {}
    }

    /** @api */
    #[\Attribute(\Attribute::TARGET_METHOD)]
    final class Hook
    {
        public function __construct(public string $type, public ?string $target = null) {}
    }

    /** @api */
    #[\Attribute(\Attribute::TARGET_METHOD)]
    final class Help
    {
        public function __construct(public string $description) {}
    }
}

namespace Drupal\example\Shared {
    trait ReportCommands
    {
        /** @command shop:trait */
        public function fromTrait(): void {}

        /** @command shop:promoted */
        protected function promoted(): void {}

        /** @command shop:demoted */
        public function demoted(): void {} // error: PossiblyUnusedMethod "ReportBase::demoted"
    }

    // Outside of where Drush looks, so that only the class of the commands counts them
    abstract class ReportBase
    {
        use ReportCommands {
            promoted as public;
            demoted as protected;
        }
    }
}

namespace Drupal\example\Drush\Commands {
    use Drupal\example\Shared\ReportBase;
    use Drush\Attributes as CLI;

    /** @api */
    #[\Attribute(\Attribute::TARGET_METHOD)]
    final class ShopCommand extends CLI\Command {}

    final class ShopCommands extends ReportBase
    {
        // Drush reads the return value
        #[CLI\Command(name: 'shop:cleanup')]
        public function cleanup(): int
        {
            return 0;
        }

        #[ShopCommand(name: 'shop:subclass')]
        public function subclass(): void {}

        #[CLI\Hook(type: 'validate')]
        public function validateCleanup(): void {}

        /**
         * Reports.
         *
         * @command shop:report
         */
        public function report(): void {}

        /** @hook validate shop:report */
        public function validateReport(): void {}

        /** @command shop:line */
        public function oneLine(): void {}

        public function untagged(): void {} // error: PossiblyUnusedMethod "ShopCommands::untagged"

        /** Not the @command shop:prose */
        public function prose(): void {} // error: PossiblyUnusedMethod "ShopCommands::prose"

        // @command shop:comment
        public function lineComment(): void {} // error: PossiblyUnusedMethod "ShopCommands::lineComment"

        /** No command */
        /* @command shop:block */
        public function commentAfterDocblock(): void {} // error: PossiblyUnusedMethod "ShopCommands::commentAfterDocblock"

        /** @command shop:ignored */
        #[CLI\Help(description: 'Drush reads no annotation next to an attribute')]
        public function annotationAndAttribute(): void {} // error: PossiblyUnusedMethod "ShopCommands::annotationAndAttribute"

        #[CLI\Help(description: 'No command')]
        public function help(): void {} // error: PossiblyUnusedMethod "ShopCommands::help"

        #[CLI\Command(name: 'shop:protected')]
        protected function notPublic(): void {} // error: PossiblyUnusedMethod "ShopCommands::notPublic"

        /** @command shop:static */
        public static function isStatic(): void {} // error: PossiblyUnusedMethod "ShopCommands::isStatic"
    }
}

namespace Drupal\example\Commands {
    final class LegacyCommands
    {
        /** @command shop:legacy */
        public function legacy(): void {}
    }
}

namespace Drupal\example\Drush\Hooks {
    use Drush\Attributes as CLI;

    final class ShopHooks
    {
        #[CLI\Hook(type: 'validate', target: 'shop:cleanup')]
        public function validate(): void {}
    }
}

namespace Drupal\example\Drush {
    final class TopCommands
    {
        /** @command shop:top */
        public function top(): void {}
    }
}

// Drush does not search every directory of Drush
namespace Drupal\example\Drush\Internal {
    final class Helper
    {
        /** @command shop:internal */
        public function internal(): void {} // error: PossiblyUnusedMethod "Helper::internal"
    }
}

// Drush does not look for commands here
namespace Drupal\example\Plugin {
    final class NoCommands
    {
        /** @command shop:elsewhere */
        public function elsewhere(): void {} // error: PossiblyUnusedMethod "NoCommands::elsewhere"
    }
}

// A command does not make a class used that nothing finds
namespace Drupal\example\Unregistered {
    final class LostCommands // error: UnusedClass "LostCommands is never used"
    {
        /** @command shop:lost */
        public function lost(): void {}
    }
}
