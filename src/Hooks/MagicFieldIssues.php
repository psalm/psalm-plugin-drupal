<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use Psalm\Issue\NoInterfaceProperties;
use Psalm\Issue\UndefinedMagicPropertyAssignment;
use Psalm\Plugin\EventHandler\BeforeAddIssueInterface;
use Psalm\Plugin\EventHandler\Event\BeforeAddIssueEvent;

/**
 * Entities, lists of field items and field items take any property in __get() and __set().
 *
 * EntityFieldTypes gives the types, but Psalm does not ask a plugin whether an interface has a property, and it crashes
 * if a plugin says so of a property that is written to.
 *
 * @todo-by https://github.com/vimeo/psalm/pull/19042 remove this class once a Psalm release has it and https://github.com/vimeo/psalm/pull/19036, and require that release in composer.json
 * Before that, the existence provider must cover each `@property` of an interface, such as
 * FieldItemListInterface::$value, which isMagic() leaves out. Else the filtering of these stays.
 */
final class MagicFieldIssues implements BeforeAddIssueInterface
{
    #[\Override]
    public static function beforeAddIssue(BeforeAddIssueEvent $event): ?bool
    {
        $issue = $event->getIssue();
        $class = match (true) {
            $issue instanceof NoInterfaceProperties => $issue->fq_classlike_name,
            $issue instanceof UndefinedMagicPropertyAssignment => \explode('::$', $issue->property_id)[0],
            default => null,
        };

        return $class !== null && EntityFieldTypes::hasMagicFields($class) ? false : null;
    }
}
