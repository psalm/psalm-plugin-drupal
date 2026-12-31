<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\New_;
use Psalm\Codebase;
use Psalm\CodeLocation;
use Psalm\Plugin\EventHandler\AfterCodebasePopulatedInterface;
use Psalm\Plugin\EventHandler\AfterEveryFunctionCallAnalysisInterface;
use Psalm\Plugin\EventHandler\AfterExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\AfterMethodCallAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterCodebasePopulatedEvent;
use Psalm\Plugin\EventHandler\Event\AfterEveryFunctionCallAnalysisEvent;
use Psalm\Plugin\EventHandler\Event\AfterExpressionAnalysisEvent;
use Psalm\Plugin\EventHandler\Event\AfterMethodCallAnalysisEvent;
use Psalm\StatementsSource;
use Psalm\Type\Atomic\TKeyedArray;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\TaintKind;
use Psalm\Type\Union;

/**
 * The arguments that replace the placeholders of a text, which FormattableMarkup escapes by the first character of
 * their key. A stub can only escape all the keys of an array or none, so the text is in stubs and the arguments here.
 * The text of StringTranslationTrait is here too, see afterCodebasePopulated().
 */
final class PlaceholderTaints implements
    AfterCodebasePopulatedInterface,
    AfterEveryFunctionCallAnalysisInterface,
    AfterExpressionAnalysisInterface,
    AfterMethodCallAnalysisInterface
{
    /** Attribute of a call with the declaring id of what it calls, which only the events of calls know */
    private const CALLED = 'drupalPlaceholders';

    /** Core declares it there since 11.5, where the `@count` of the caller wins over that of the plural */
    private const PLURAL_ARGUMENTS = 'Drupal\Core\StringTranslation\PluralTranslatableMarkup::getarguments';

    private const TRAIT = 'Drupal\Core\StringTranslation\StringTranslationTrait';

    /** Position of the replacements, position and name of each text, whether `@count` is that of a plural */
    private const TRANSLATE = [1, [0 => 'string'], false];
    private const FORMAT_PLURAL = [3, [1 => 'singular', 2 => 'plural'], true];

    private const ENTRY_POINTS = [
        't' => self::TRANSLATE,
        'Drupal\Component\Render\FormattableMarkup::__construct' => self::TRANSLATE,
        'Drupal\Core\StringTranslation\TranslatableMarkup::__construct' => self::TRANSLATE,
        'Drupal\Core\StringTranslation\StringTranslationTrait::t' => self::TRANSLATE,
        'Drupal\Core\StringTranslation\TranslationInterface::translate' => self::TRANSLATE,
        'Drupal\Core\StringTranslation\TranslationManager::translate' => self::TRANSLATE,
        'Drupal\Core\StringTranslation\PluralTranslatableMarkup::__construct' => self::FORMAT_PLURAL,
        'Drupal\Core\StringTranslation\StringTranslationTrait::formatplural' => self::FORMAT_PLURAL,
        'Drupal\Core\StringTranslation\TranslationInterface::formatplural' => self::FORMAT_PLURAL,
        'Drupal\Core\StringTranslation\TranslationManager::formatplural' => self::FORMAT_PLURAL,
        'Drupal\Core\StringTranslation\PluralTranslatableMarkup::createfromtranslatedstring'
            => [2, [1 => 'translated_string'], true],
    ];

    // @todo-by https://github.com/vimeo/psalm/issues/17706 move the text of the trait to a stub, if that takes no more memory
    /**
     * What the body of a method returns is what every call of it returns, so a clean text would hold the input of the
     * others. That is why the body of the trait returns no input, and afterExpressionAnalysis() gives each call its own
     * text. A stub of the trait is no option: Psalm would analyze its empty bodies in place of those of core, and not
     * see that they read the translation service of the class. `@psalm-taint-specialize` adds several nodes for each
     * call, also those without input, which took 13 % more memory on a large module.
     */
    #[\Override]
    public static function afterCodebasePopulated(AfterCodebasePopulatedEvent $event): void
    {
        $classes = $event->getCodebase()->classlike_storage_provider;
        $methods = $classes->has(self::TRAIT) ? $classes->get(self::TRAIT)->methods : [];
        foreach (['t', 'formatplural'] as $name) {
            if (isset($methods[$name])) {
                $methods[$name]->removed_taints = TaintKind::ALL;
            }
        }
    }

    #[\Override]
    public static function afterEveryFunctionCallAnalysis(AfterEveryFunctionCallAnalysisEvent $event): void
    {
        self::remember($event->getExpr(), $event->getFunctionId());
    }

    #[\Override]
    public static function afterMethodCallAnalysis(AfterMethodCallAnalysisEvent $event): void
    {
        self::remember($event->getExpr(), $event->getDeclaringMethodId());
    }

    /** The taints of a static call replace those of its type after its event, so this comes after the call */
    #[\Override]
    public static function afterExpressionAnalysis(AfterExpressionAnalysisEvent $event): ?bool
    {
        $call = $event->getExpr();
        /** @var key-of<self::ENTRY_POINTS>|null $called */
        $called = $call->getAttribute(self::CALLED);
        if ($called !== null) {
            // Psalm analyzes a method of a trait on the same nodes for each class that uses it
            $call->setAttribute(self::CALLED, null);
        }

        if (!$call instanceof CallLike
            || ($called === null && !$call instanceof New_)
            || $call->isFirstClassCallable()
        ) {
            return null;
        }

        $codebase = $event->getCodebase();
        $source = $event->getStatementsSource();
        if (!$codebase->tracksTaintFlow($source)) {
            return null;
        }

        $types = $source->getNodeTypeProvider();
        $type = $types->getType($call);
        /** @var key-of<self::ENTRY_POINTS>|null $called */
        $called = $call instanceof New_ && $type !== null ? self::getConstructor($codebase, $type) : $called;
        if ($called === null || $type === null) {
            return null;
        }

        [$position, $texts, $plural] = self::ENTRY_POINTS[$called];
        if (\str_starts_with($called, self::TRAIT)) {
            foreach ($texts as $text_position => $name) {
                $text = self::getArgument($call->getArgs(), $text_position, $name);
                $text_type = $text === null ? null : $types->getType($text->value);
                $type = $type->addParentNodes($text_type->parent_nodes ?? []);
            }

            $types->setType($call, $type);
        }

        $argument = self::getArgument($call->getArgs(), $position, 'args', 'arguments');
        $arguments = $argument === null ? null : $types->getType($argument->value);
        if ($arguments === null || $arguments->parent_nodes === []) {
            return null;
        }

        $text = self::getLiteralText($source, $call->getArgs(), $texts);
        $nodes = [];
        foreach ($arguments->getAtomicTypes() as $array) {
            // A value under an unknown key may be the one of any known key
            $values = $array instanceof TKeyedArray && $array->fallback_params === null ? $array->properties : [];
            $taints = [];
            $definite = [];
            foreach ($values as $key => $value) {
                $key = (string) $key;
                $escaped = self::getEscapedTaints($codebase, $key, $value);
                if ($escaped !== null) {
                    $taints[$key] = $escaped;
                    if (!$value->possibly_undefined) {
                        $definite[$key] = "\0$key\0";
                    }
                }
            }

            foreach ($taints as $key => $escaped) {
                // As strtr() of core replaces them: the longest key at each place, and nothing twice. Only a key that
                // core surely has can hide another
                if (($text !== null
                        && !\str_contains(\strtr($text, [$key => "\0$key\0"] + $definite), "\0$key\0"))
                    || ($plural && $key === '@count'
                        && (string) $codebase->getDeclaringMethodId(self::PLURAL_ARGUMENTS) !== self::PLURAL_ARGUMENTS)
                ) {
                    continue;
                }

                // Two nodes have one path, so each key has a node of its own
                $node = $codebase->getTaintNode($source, "placeholder $key", new CodeLocation($source, $call));
                foreach ($arguments->parent_nodes as $parent) {
                    $codebase->addTaintPath($source, $parent, $node, "arrayvalue-fetch-'$key'", 0, $escaped);
                }

                $nodes[$node->id] = $node;
            }
        }

        if ($nodes !== []) {
            $types->setType($call, $type->addParentNodes($nodes));
        }

        return null;
    }

    private static function remember(Expr $call, string $called): void
    {
        if (isset(self::ENTRY_POINTS[$called])) {
            $call->setAttribute(self::CALLED, $called);
        }
    }

    /** The constructor of the new object, if it is an entry point */
    private static function getConstructor(Codebase $codebase, Union $type): ?string
    {
        foreach ($type->getAtomicTypes() as $object) {
            // The lookup throws for a class that is not loaded, such as one of an optional extension
            if ($object instanceof TNamedObject && $codebase->classlike_storage_provider->has($object->value)) {
                $constructor = (string) $codebase->getDeclaringMethodId($object->value . '::__construct');
                if (isset(self::ENTRY_POINTS[$constructor])) {
                    return $constructor;
                }
            }
        }

        return null;
    }

    /** @param array<Arg> $arguments */
    private static function getArgument(array $arguments, int $position, string ...$names): ?Arg
    {
        foreach ($arguments as $index => $argument) {
            if (!$argument->unpack
                && ($argument->name === null ? $index === $position : \in_array($argument->name->name, $names, true))
            ) {
                return $argument;
            }
        }

        return null;
    }

    /**
     * All that the texts can be, null if one of them is not literal
     *
     * @param array<Arg> $arguments
     * @param array<int, string> $texts
     */
    private static function getLiteralText(StatementsSource $source, array $arguments, array $texts): ?string
    {
        $literals = [];
        foreach ($texts as $position => $name) {
            $argument = self::getArgument($arguments, $position, $name);
            $type = $argument === null ? null : $source->getNodeTypeProvider()->getType($argument->value);
            if ($type === null || !$type->allStringLiterals()) {
                return null;
            }

            foreach ($type->getLiteralStrings() as $literal) {
                $literals[] = $literal->value;
            }
        }

        // No key has this byte, so no key is found across two texts
        return \implode("\0", $literals);
    }

    /** What core escapes in the value, null if it discards the value */
    private static function getEscapedTaints(Codebase $codebase, string $key, Union $value): ?int
    {
        $escaped = TaintKind::INPUT_HTML | TaintKind::INPUT_HAS_QUOTES;

        return match ($key[0] ?? '') {
            '@', '%' => $value->hasObjectType() && $codebase->isTypeContainedByType(
                $value,
                new Union([new TNamedObject('Drupal\Component\Render\MarkupInterface')]),
            ) ? 0 : $escaped,
            ':' => $escaped | TaintKind::INPUT_URL_SCHEME,
            default => null,
        };
    }
}
