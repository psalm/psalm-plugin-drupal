<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use Psalm\Codebase;
use Psalm\Internal\Analyzer\ClassLikeAnalyzer;
use Psalm\Issue\UnusedParam;
use Psalm\Plugin\EventHandler\AfterClassLikeAnalysisInterface;
use Psalm\Plugin\EventHandler\BeforeAddIssueInterface;
use Psalm\Plugin\EventHandler\Event\AfterClassLikeAnalysisEvent;
use Psalm\Plugin\EventHandler\Event\BeforeAddIssueEvent;

/**
 * Drupal decides the signature of hooks and callbacks, so a parameter that they do not use has to stay: of the methods
 * of a #[Hook], of the callbacks that CallbackReferences finds and of a function that documents itself as a hook.
 */
final class RequiredParameters implements AfterClassLikeAnalysisInterface, BeforeAddIssueInterface
{
    #[\Override]
    public static function afterStatementAnalysis(AfterClassLikeAnalysisEvent $event): ?bool
    {
        // Not after the population: the uses must come back when a warm cache analyzes the file again
        $codebase = $event->getCodebase();
        $storage = $event->getClasslikeStorage();
        $file = $event->getStatementsSource()->getFilePath();
        foreach (UsedByDrupal::getHookMethods($codebase, $storage) as $method) {
            self::record($codebase, $storage->name, $method ?: '__invoke', \strtolower($storage->name), $file);
        }

        return null;
    }

    /**
     * Counts all parameters of a public method as used.
     *
     * @param string $referencing the method, class or file that makes Drupal call it
     */
    public static function record(
        Codebase $codebase,
        string $class,
        string $method,
        string $referencing,
        string $file,
    ): void {
        $class = $codebase->classlikes->getUnAliasedName($class);
        if (!$codebase->classlike_storage_provider->has($class)) {
            return;
        }

        $class_storage = $codebase->classlike_storage_provider->get($class);
        $name = \strtolower($method);
        $method_id = $class_storage->declaring_method_ids[$name] ?? null;
        $appearing_id = $class_storage->appearing_method_ids[$name] ?? null;
        if ($method_id === null || $appearing_id === null || $name === '__construct') {
            return;
        }

        $storage = $codebase->classlike_storage_provider->get($method_id->fq_class_name)
            ->methods[$method_id->method_name] ?? null;
        if ($storage === null) {
            return;
        }

        // A trait adaptation changes the visibility in the class that uses the trait, which can be a parent
        $appearing_storage = $codebase->classlike_storage_provider->get($appearing_id->fq_class_name);
        $visibility = $appearing_storage->trait_visibility_map[$appearing_id->method_name] ?? $storage->visibility;
        if ($visibility !== ClassLikeAnalyzer::VISIBILITY_PUBLIC) {
            return;
        }

        $id = \strtolower((string) $method_id);
        foreach ($storage->params as $offset => $_) {
            // @todo-by https://github.com/vimeo/psalm/issues/19040 use the public API
            $codebase->file_reference_provider->addMethodParamUse($id, $offset, $referencing, $file);
        }
    }

    /** A function has no list of used parameters, so the issue is dropped */
    #[\Override]
    public static function beforeAddIssue(BeforeAddIssueEvent $event): ?bool
    {
        $issue = $event->getIssue();
        $files = $event->getCodebase()->file_storage_provider;
        if (!$issue instanceof UnusedParam || !$files->has($issue->code_location->file_path)) {
            return null;
        }

        foreach ($files->get($issue->code_location->file_path)->functions as $function) {
            // Not a prefix of the name: it proves nothing without the list of hooks
            if (\preg_match('/^\s*Implements hook_\w+\(\)/', $function->description ?? '') !== 1) {
                continue;
            }

            foreach ($function->params as $parameter) {
                if ($parameter->location?->raw_file_start === $issue->code_location->raw_file_start) {
                    return false;
                }
            }
        }

        return null;
    }
}
