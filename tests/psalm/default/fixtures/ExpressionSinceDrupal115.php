<?php // Since Drupal 11.5, the text of an Expression is put into a query as it is

declare(strict_types=1);

// psalm-tester: requires class Drupal\Core\Database\Query\UpsertUpdateExpression

namespace Drupal\example\ExpressionSinceDrupal115;

use Drupal\Core\Database\Query\UpsertUpdateExpression;
use Symfony\Component\HttpFoundation\Request;

function upsert(Request $request): void
{
    $name = $request->query->getString('name');
    new UpsertUpdateExpression("hits + $name"); // error: TaintedSql "Detected tainted SQL"
    new UpsertUpdateExpression('hits + :hits', [':hits' => $name]);
}

function properties(UpsertUpdateExpression $expression): void
{
    $text = $expression->expression;
    /** @psalm-check-type-exact $text = string */;
    $arguments = $expression->arguments;
    /** @psalm-check-type-exact $arguments = array<string, bool|float|int|string> */;
}

/** The stub keeps the properties that the constructor sets */
final class CountHit extends UpsertUpdateExpression
{
    public function __construct()
    {
        parent::__construct('hits + 1');
    }
}
