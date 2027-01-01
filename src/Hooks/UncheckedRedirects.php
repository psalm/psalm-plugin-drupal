<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Scalar;
use PhpParser\NodeFinder;
use Psalm\Codebase;
use Psalm\CodeLocation;
use Psalm\Internal\MethodIdentifier;
use Psalm\Issue\TaintedRedirect;
use Psalm\Plugin\EventHandler\AfterExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\AfterMethodCallAnalysisInterface;
use Psalm\Plugin\EventHandler\BeforeAddIssueInterface;
use Psalm\Plugin\EventHandler\Event\AfterExpressionAnalysisEvent;
use Psalm\Plugin\EventHandler\Event\AfterMethodCallAnalysisEvent;
use Psalm\Plugin\EventHandler\Event\BeforeAddIssueEvent;
use Psalm\StatementsSource;
use Psalm\Type;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\TaintKind;
use Psalm\Type\Union;

/**
 * The redirects that RedirectResponseSubscriber of core does not check: a response that the code sends itself, and a
 * SecuredRedirectResponse whose isSafe() only returns true.
 *
 * Psalm takes no condition as an escape, so beforeAddIssue() looks at the trace of the issue: it is no open redirect if
 * a condition or a call that throws checks the value on its way, or if the value is not the start of the URL.
 */
final class UncheckedRedirects implements
    AfterExpressionAnalysisInterface,
    AfterMethodCallAnalysisInterface,
    BeforeAddIssueInterface
{
    private const SECURED = 'Drupal\Component\HttpFoundation\SecuredRedirectResponse';
    private const CONSTRUCTOR = 'symfony\component\httpfoundation\redirectresponse::__construct';
    private const SET_URL = 'symfony\component\httpfoundation\redirectresponse::settargeturl';
    private const SEND = [
        'symfony\component\httpfoundation\response::send' => true,
        'symfony\component\httpfoundation\response::sendheaders' => true,
    ];
    /** A method that these classes declare returns the response it is called on */
    private const FLUENT = '~^symfony\\\\component\\\\httpfoundation\\\\(?:redirect)?response::~i';

    private const MESSAGE = 'Detected tainted redirect target that Drupal does not check';
    /** The label of the URL of a response, which the object carries to send() */
    private const URL = 'URL of the redirect';

    /** The parameters of functions that put the value somewhere in a text */
    private const INSIDE = '/^(?:sprintf#(?:[3-9]|\d\d)|vsprintf#2|implode#\d|str_replace#2|strtr#[23])$/';

    /** Functions that tell nothing about where a URL leads to */
    private const NO_CHECK = '/^(?:count|is_(?:array|null|scalar|string)|[lr]?trim|(?:mb_)?strlen)$/';

    /** The name of a function or method that checks what it gets */
    private const CHECK_NAME = '/assert|check|ensure|guard|valid|verif/i';

    #[\Override]
    public static function afterExpressionAnalysis(AfterExpressionAnalysisEvent $event): ?bool
    {
        $new = $event->getExpr();
        $source = $event->getStatementsSource();
        $codebase = $event->getCodebase();
        if (!$new instanceof New_ || !$codebase->tracksTaintFlow($source)) {
            return null;
        }

        $types = $source->getNodeTypeProvider();
        $type = $types->getType($new);
        $object = $type?->isSingleAtomic() === true ? $type->getSingleAtomic() : null;
        if ($type === null
            || !$object instanceof TNamedObject
            || !$codebase->classlike_storage_provider->has($object->value)
            // The arguments of another constructor can mean something else
            || \strtolower((string) $codebase->getDeclaringMethodId($object->value . '::__construct')) !== self::CONSTRUCTOR
        ) {
            return null;
        }

        if (!$codebase->classExtends($object->value, self::SECURED)) {
            $types->setType($new, self::carryUrl($codebase, $source, $type, $new));
        } elseif (self::isOpen($codebase, $object->value)) {
            self::addSink($codebase, $source, $new, self::carryUrl($codebase, $source, $type, $new));
        }

        return null;
    }

    #[\Override]
    public static function afterMethodCallAnalysis(AfterMethodCallAnalysisEvent $event): void
    {
        $call = $event->getExpr();
        $source = $event->getStatementsSource();
        $codebase = $event->getCodebase();
        $method = \strtolower($event->getDeclaringMethodId());
        if (!$codebase->tracksTaintFlow($source) || $call->isFirstClassCallable()) {
            return;
        }

        $context = $event->getContext();
        if ($call instanceof Expr\StaticCall) {
            // The constructor of the class itself, which calls that of its parent
            if ($method === self::CONSTRUCTOR && $context->self !== null && self::isOpen($codebase, $context->self)) {
                self::addSink($codebase, $source, $call, self::carryUrl($codebase, $source, Type::getMixed(), $call));
            }

            return;
        }

        if ($method !== self::SET_URL && !isset(self::SEND[$method])) {
            return;
        }

        [$class] = \explode('::', $event->getMethodId());
        $object = $call->var;
        while ($object instanceof Expr\MethodCall && $object->name instanceof Node\Identifier
            && \preg_match(self::FLUENT, (string) $codebase->getDeclaringMethodId($class . '::' . $object->name->name)) === 1
        ) {
            $object = $object->var;
        }

        // A property can get another URL in another method
        $id = $object instanceof Expr\Variable && \is_string($object->name) ? '$' . $object->name : null;
        $types = $source->getNodeTypeProvider();
        $type = $object instanceof New_ ? $types->getType($object) : $context->vars_in_scope[$id ?? ''] ?? null;
        if ($type === null) {
            return;
        }

        if ($method !== self::SET_URL) {
            if (!$codebase->classExtends($class, self::SECURED)) {
                self::addSink($codebase, $source, $call, $type);
            }
        } elseif ($id !== null) {
            $context->vars_in_scope[$id] = self::carryUrl($codebase, $source, $type, $call);
        } else {
            $types->setType($object, self::carryUrl($codebase, $source, $type, $call));
        }
    }

    #[\Override]
    public static function beforeAddIssue(BeforeAddIssueEvent $event): ?bool
    {
        $issue = $event->getIssue();
        if (!$issue instanceof TaintedRedirect || $issue->message !== self::MESSAGE) {
            return null;
        }

        $codebase = $event->getCodebase();
        $files = [];
        /** @var array<string, array{Node, string, array<string, true>, array<string, true>}> $functions */
        $functions = [];
        $last = null;
        $url = null;
        foreach ($issue->journey as ['location' => $location, 'label' => $label]) {
            if (\preg_match(self::INSIDE, $label) === 1) {
                return false;
            }

            if ($location === null || !$codebase->config->isInProjectDirs($location->file_path)) {
                continue;
            }

            $path = $location->file_path;
            [$file, $statements] = $files[$path] ??= [$codebase->getFileContents($path), $codebase->getStatementsForFile($path)];
            [$start, $end] = $location->getSelectionBounds();
            $function = self::getFunction($statements, $start);
            // Code outside a function is not checked for conditions
            if ($function === null) {
                return false;
            }

            $key = $path . ':' . $function->getStartFilePos();
            // The object comes from another function, which can give other callers another URL
            if ($url !== null && $key !== $last) {
                return false;
            }

            $last = $key;
            // What follows is the object, not its URL
            if ($url === null) {
                $functions[$key] ??= [$function, $file, [], []];
                $functions[$key][2][\strtr(\substr($file, $start, $end - $start), '"', "'")] = true;
                // The location of `$values['key']` is that of `$values`
                $functions[$key][2][\strtr($label, '"', "'")] = true;
                $functions[$key][3][$start . ':' . $end] = true;
                $url = $label === self::URL ? [$function, $end] : null;
            }
        }

        // Not the URL of a response, but something else that Psalm takes for an origin of the object, or a URL that
        // setTargetUrl() replaces before the send, on the object or on an alias of it
        if ($url === null || self::isReplaced($url[0], $url[1], $issue->code_location->getSelectionBounds()[1])) {
            return false;
        }

        foreach ($functions as [$function, $file, $values, $spans]) {
            if (self::isChecked($function, $values, $file) || self::isInside($function, $values, $spans, $file)) {
                return false;
            }
        }

        return null;
    }

    /** Whether the function calls setTargetUrl() after the URL and before the end of the sink */
    private static function isReplaced(FunctionLike $function, int $url, int $sink): bool
    {
        return (new NodeFinder())->findFirst($function, static fn(Node $node): bool
            => ($node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall)
                && $node->name instanceof Node\Identifier && $node->name->toLowerString() === 'settargeturl'
                && $node->name->getStartFilePos() >= $url && $node->getEndFilePos() < $sink) !== null;
    }

    /**
     * The innermost function, method, closure or arrow function around the position
     *
     * @param array<Node\Stmt> $statements
     */
    private static function getFunction(array $statements, int $position): ?FunctionLike
    {
        $around = \array_filter(
            (new NodeFinder())->findInstanceOf($statements, FunctionLike::class),
            static fn(FunctionLike $node): bool
                => $node->getStartFilePos() <= $position && $position <= $node->getEndFilePos(),
        );

        return \array_pop($around);
    }

    /**
     * Whether a condition in the function gives one of the values to a call or compares it with another value, or a
     * call that checks gets one
     *
     * @param array<string, true> $values
     */
    private static function isChecked(Node $function, array $values, string $file): bool
    {
        $finder = new NodeFinder();
        $conditions = $calls = [];
        foreach ($finder->findInstanceOf($function, Node::class) as $node) {
            // Nothing reads the result of the call, so it throws for a bad value: `$this->assertLocal($url);`
            $call = $node instanceof Node\Stmt\Expression ? $node->expr : null;
            if (($call instanceof Expr\FuncCall || $call instanceof Expr\MethodCall
                || $call instanceof Expr\NullsafeMethodCall || $call instanceof Expr\StaticCall)
                && \preg_match(self::CHECK_NAME, self::getText($call->name, $file)) === 1
            ) {
                $calls[] = $call;
            }

            $conditions[] = match (true) {
                $node instanceof Node\Stmt\If_,
                $node instanceof Node\Stmt\ElseIf_,
                $node instanceof Node\Stmt\While_,
                $node instanceof Node\Stmt\Do_,
                $node instanceof Node\Stmt\Switch_,
                $node instanceof Expr\Match_,
                $node instanceof Expr\Ternary => [$node->cond],
                $node instanceof Node\Stmt\Case_ => $node->cond === null ? [] : [$node->cond],
                $node instanceof Node\MatchArm => $node->conds ?? [],
                $node instanceof Expr\BinaryOp
                    && \in_array($node->getOperatorSigil(), ['&&', '||', 'and', 'or'], true) => [$node->left, $node->right],
                default => [],
            };
        }

        $conditions = \array_merge(...$conditions);
        // The result of a check in a variable. What the value becomes is no result of a check.
        $names = [];
        foreach ($finder->findInstanceOf($conditions, Expr\Variable::class) as $variable) {
            $names[self::getText($variable, $file)] = true;
        }

        foreach ($finder->findInstanceOf($function, Expr\Assign::class) as $assign) {
            $name = self::getText($assign->var, $file);
            if (isset($names[$name]) && !isset($values[$name])) {
                $conditions[] = $assign->expr;
            }
        }

        foreach ($finder->findInstanceOf([...$conditions, ...$calls], Expr::class) as $node) {
            foreach (self::getChecked($node) as $checked) {
                if (isset($values[self::getText(self::unwrap($checked), $file)])) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return list<Expr> what the expression checks */
    private static function getChecked(Node $node): array
    {
        if ($node instanceof Expr\ArrayDimFetch) {
            return $node->dim === null ? [] : [$node->dim]; // isset($allowed[$url])
        }

        if ($node instanceof Expr\BinaryOp) {
            // Psalm knows what a comparison with a literal tells
            return \in_array($node->getOperatorSigil(), ['==', '===', '!=', '!=='], true)
                && !$node->left instanceof Scalar && !$node->left instanceof Expr\ConstFetch
                && !$node->right instanceof Scalar && !$node->right instanceof Expr\ConstFetch
                ? [$node->left, $node->right]
                : [];
        }

        if (!$node instanceof CallLike || $node->isFirstClassCallable()) {
            return [];
        }

        $name = $node instanceof Expr\FuncCall && $node->name instanceof Node\Name ? $node->name->toLowerString() : '';
        if ($name === 'array_key_exists') {
            $key = $node->getArg('key', 0);

            return $key === null ? [] : [$key->value];
        }

        $arguments = \array_map(static fn(Node\Arg $argument): Expr => $argument->value, \array_values($node->getArgs()));
        if ($node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall) {
            $arguments[] = $node->var; // $url->isExternal()
        }

        return \preg_match(self::NO_CHECK, $name) === 1 ? [] : $arguments;
    }

    /**
     * Whether the value comes after another one in the URL, such as `$base_url . '/login?to=' . $value`. Psalm only
     * knows this for a literal start.
     *
     * @param array<string, true> $values
     * @param array<string, true> $spans the start and end of each step of the value
     */
    private static function isInside(Node $function, array $values, array $spans, string $file): bool
    {
        $joins = (new NodeFinder())->find($function, static fn(Node $node): bool
            => ($node instanceof Concat || $node instanceof Scalar\InterpolatedString || $node instanceof Expr\AssignOp\Concat)
                && isset($spans[$node->getStartFilePos() . ':' . ($node->getEndFilePos() + 1)]));
        foreach ($joins as $start) {
            if ($start instanceof Expr\AssignOp\Concat && $start->expr instanceof Scalar\String_) {
                continue;
            }

            while ($start instanceof Concat || $start instanceof Scalar\InterpolatedString) {
                $start = $start instanceof Concat ? $start->left : $start->parts[0];
            }

            // `.=` adds to what the variable had before
            if ($start instanceof Expr\AssignOp\Concat
                || ($start instanceof Expr
                    && !$start instanceof Scalar
                    && !isset($values[self::getText(self::unwrap($start), $file)]))
            ) {
                return true;
            }
        }

        return false;
    }

    /** The value in `(string) $url` and `trim($url)` */
    private static function unwrap(Expr $value): Expr
    {
        return match (true) {
            $value instanceof Expr\Cast => self::unwrap($value->expr),
            $value instanceof Expr\FuncCall && !$value->isFirstClassCallable() && $value->getArgs() !== []
                => self::unwrap($value->getArgs()[0]->value),
            default => $value,
        };
    }

    private static function getText(Node $node, string $file): string
    {
        $text = \substr($file, $node->getStartFilePos(), $node->getEndFilePos() + 1 - $node->getStartFilePos());

        return \strtr($text, '"', "'");
    }

    /**
     * The type of the object after the call gives it its URL: one more node, which carries the URL as a redirect target.
     * What the object had stays, also the URL before setTargetUrl(), which beforeAddIssue() looks at.
     */
    private static function carryUrl(Codebase $codebase, StatementsSource $source, Union $type, CallLike $call): Union
    {
        $nodes = $type->parent_nodes;
        $url = $call->getArg('url', 0)?->value;
        $parents = $url === null ? [] : ($source->getNodeTypeProvider()->getType($url)->parent_nodes ?? []);
        if ($url !== null && $parents !== []) {
            $node = $codebase->getTaintNode($source, self::URL, new CodeLocation($source, $url));
            foreach ($parents as $parent) {
                $codebase->addTaintPath($source, $parent, $node, '=', 0, ~TaintKind::INPUT_REDIRECT);
            }

            $nodes[$node->id] = $node;
        }

        return $type->setParentNodes($nodes);
    }

    private static function addSink(Codebase $codebase, StatementsSource $source, Expr $at, Union $type): void
    {
        $sink = $type->parent_nodes === [] ? null : $codebase->addTaintSink(
            'drupal:unchecked-redirect',
            new CodeLocation($source, $at),
            TaintKind::INPUT_REDIRECT,
            self::MESSAGE,
        );
        if ($sink !== null) {
            foreach ($type->parent_nodes as $parent) {
                $codebase->addTaintPath($source, $parent, $sink);
            }
        }
    }

    /** Whether the class is a SecuredRedirectResponse that takes any URL for a safe one */
    private static function isOpen(Codebase $codebase, string $class): bool
    {
        $id = $codebase->classExtends($class, self::SECURED)
            ? $codebase->methods->getDeclaringMethodId(new MethodIdentifier($class, 'issafe'))
            : null;
        $location = $id === null ? null : $codebase->methods->getStorage($id)->stmt_location;
        if ($location === null) {
            return false;
        }

        $method = self::getFunction($codebase->getStatementsForFile($location->file_path), $location->raw_file_start);
        $body = \array_values(\array_filter(
            $method?->getStmts() ?? [],
            static fn(Node\Stmt $statement): bool => !$statement instanceof Node\Stmt\Nop,
        ));

        return \count($body) === 1
            && $body[0] instanceof Node\Stmt\Return_
            && $body[0]->expr instanceof Expr\ConstFetch
            && $body[0]->expr->name->toLowerString() === 'true';
    }
}
