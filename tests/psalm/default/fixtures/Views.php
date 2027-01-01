<?php // The value of a filter and the argument of a path must not reach the SQL of a view

declare(strict_types=1);

namespace Drupal\example\Views;

use Drupal\Core\Render\Markup;
use Drupal\views\Plugin\views\argument\ArgumentPluginBase;
use Drupal\views\Plugin\views\filter\BooleanOperator;
use Drupal\views\Plugin\views\filter\FilterPluginBase;
use Drupal\views\Plugin\views\filter\InOperator;
use Drupal\views\Plugin\views\filter\NumericFilter;
use Drupal\views\Plugin\views\query\QueryPluginBase;
use Drupal\views\Plugin\views\query\Sql;
use Drupal\views\ViewExecutable;

final class Distance extends FilterPluginBase
{
    public function query(): void
    {
        /** @var Sql $query */
        $query = $this->query;

        $query->addWhereExpression('0', 'distance < ' . (string) $this->value); // error: TaintedSql "Detected tainted SQL"
        $query->addHavingExpression('0', 'distance < ' . (string) $this->value); // error: TaintedSql "Detected tainted SQL"

        $query->addWhereExpression('0', 'distance < :max', [':max' => $this->value]);
        $query->addWhereExpression('0', 'distance < ' . (int) $this->value);
        // Form API only accepts the operators of the filter
        $query->addWhereExpression('0', "distance $this->operator 1");
        // The stub keeps the other methods
        $query->ensureTable('node');
        // The value is input for SQL only
        Markup::create((string) $this->value);
    }

    public function withoutType(): void
    {
        // error: UndefinedMethod
        $this->query->addWhereExpression('0', 'distance < ' . (string) $this->value); // error: TaintedSql "Detected tainted SQL"
        // error: UndefinedMethod
        $this->query->addHavingExpression('0', 'distance < ' . (string) $this->value); // error: TaintedSql "Detected tainted SQL"
        // error: UndefinedMethod
        $this->query->addWhereExpression('0', 'distance < :max', [':max' => $this->value]);

        $name = quoted(\Drupal::request()->query->getString('name'));
        // error: UndefinedMethod
        $this->query->addWhereExpression('0', "name = $name"); // error: TaintedSql "Detected tainted SQL outside of quotes"
    }

    /** The query of another backend is no Sql, so the check is not redundant */
    public function checked(): void
    {
        if ($this->query instanceof Sql) {
            $this->query->addWhereExpression('0', 'distance < ' . (string) $this->value); // error: TaintedSql "Detected tainted SQL"
        }
    }
}

/** The constructor in the stub keeps the properties that the real one sets */
final class Between extends NumericFilter
{
    /** @var array{min: string, max: string} */
    public $value = ['min' => '', 'max' => ''];

    public function sql(Sql $query): void
    {
        $query->addWhereExpression('0', 'distance > ' . $this->value['min']); // error: TaintedSql "Detected tainted SQL"
    }
}

/** The constructor in the stub does not hide an unset property of a subclass */
final class Backend extends Sql
{
    protected string $forgotten; // error: PropertyNotSetInConstructor "Backend::$forgotten"
}

/** The visitor chooses from a list */
final class Choice extends InOperator
{
    protected string $forgotten; // error: PropertyNotSetInConstructor "Choice::$forgotten"

    public function sql(Sql $query): void
    {
        $query->addWhereExpression('0', 'type = ' . (string) $this->value);
    }
}

final class Flag extends BooleanOperator
{
    public function sql(Sql $query): void
    {
        $query->addWhereExpression('0', 'flag = ' . (string) $this->value);
    }
}

final class Name extends ArgumentPluginBase
{
    public function sql(Sql $query): void
    {
        $query->addWhereExpression('0', "name = '" . (string) $this->argument . "'"); // error: TaintedSql "Detected tainted SQL"

        $id = $this->argument;
        if (is_numeric($id)) {
            $query->addWhereExpression('0', "id = $id");
        }
    }
}

/** @psalm-taint-escape sql_in_quotes */
function quoted(string $value): string
{
    return addslashes($value);
}

function example_views_query_alter(ViewExecutable $_view, QueryPluginBase $query): void
{
    $name = \Drupal::request()->query->getString('name');
    // error: UndefinedMethod
    $query->addWhereExpression(snippet: "name = '$name'", group: '0'); // error: TaintedSql "Detected tainted SQL"
}
