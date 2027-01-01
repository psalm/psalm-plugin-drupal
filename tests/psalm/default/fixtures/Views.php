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

    /** As real filters check an item of the mixed value: is_numeric() alone does not narrow it */
    public function checkedItem(Sql $query): void
    {
        if (!empty($this->value['min']) && is_numeric($this->value['min'])) {
            // error: InvalidOperand
            $query->addWhereExpression('0', 'distance > ' . $this->value['min']);
        }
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

/** is_numeric() makes the checked item safe, and no other */
final class Checked extends FilterPluginBase
{
    /** @var array<string, mixed> */
    public $value = [];

    public function sql(Sql $query): void
    {
        if (is_numeric($this->value['min'])) {
            $snippet = 'distance > ';
            // error: InvalidOperand
            $snippet .= $this->value['min'];
            $query->addWhereExpression('0', $snippet);
        }

        if (is_numeric($this->value['min'])) {
            // error: MixedOperand
            $query->addWhereExpression('0', 'distance < ' . $this->value['max']); // error: TaintedSql "Detected tainted SQL"
        }

        // error: MixedOperand
        $query->addWhereExpression('0', 'distance > ' . $this->value['min']); // error: TaintedSql "Detected tainted SQL"

        if (is_string($this->value['min'])) {
            $query->addWhereExpression('0', 'distance > ' . $this->value['min']); // error: TaintedSql "Detected tainted SQL"
        }

        $value = $this->value;
        if (is_numeric($value['min'])) {
            // error: InvalidOperand
            $query->addWhereExpression('0', 'distance > ' . $value['min']);
        }
    }

    /** @var array<string, string> */
    private array $argument = [];

    /** A property of this name holds the argument only in a handler of arguments */
    public function otherProperty(Sql $query): void
    {
        $this->argument['min'] = \Drupal::request()->query->getString('min');
        if (is_numeric($this->argument['min'])) {
            $query->addWhereExpression('0', 'distance > ' . $this->argument['min']); // error: TaintedSql "Detected tainted SQL"
        }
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

        if (is_numeric($this->argument)) {
            $query->addWhereExpression('0', 'id = ' . $this->argument);
        }
    }
}

/** The query of a backend that is no SQL database */
abstract class RemoteQuery extends QueryPluginBase
{
}

/** A handler of that backend: its value does not reach the SQL of a view */
class RemoteFilter extends FilterPluginBase
{
    /** @var RemoteQuery */
    // Reported for the subclass too
    // error: NonInvariantDocblockPropertyType
    // error: NonInvariantDocblockPropertyType
    public $query;

    public function load(): void
    {
        \Drupal::database()->query('SELECT ' . (string) $this->value);
    }
}

final class RemoteChildFilter extends RemoteFilter
{
    public function count(): void
    {
        \Drupal::database()->query('SELECT COUNT(*) FROM node WHERE nid = ' . (string) $this->value);
    }
}

final class RemoteName extends ArgumentPluginBase
{
    /** @var RemoteQuery|null */
    // error: NonInvariantDocblockPropertyType
    public $query;

    public function load(): void
    {
        \Drupal::database()->query('SELECT ' . (string) $this->argument);
    }
}

/** Only the SQL taint goes: a source that the handler declares itself stays */
final class RemoteLabel extends ArgumentPluginBase
{
    /** @var RemoteQuery */
    // error: NonInvariantDocblockPropertyType
    public $query;

    /**
     * @var string|null
     *
     * @psalm-taint-source html
     */
    public $argument = null;

    public function load(): void
    {
        Markup::create((string) $this->argument); // error: TaintedHtml "Detected tainted HTML"
    }
}

final class LocalName extends ArgumentPluginBase
{
    /** @var Sql */
    // error: NonInvariantDocblockPropertyType
    public $query;

    public function load(): void
    {
        \Drupal::database()->query('SELECT ' . (string) $this->argument); // error: TaintedSql "Detected tainted SQL"
    }
}

/** An interface may be the SQL query */
final class UnknownBackend extends FilterPluginBase
{
    /** @var \Drupal\views\Plugin\views\ViewsPluginInterface */
    // error: NonInvariantDocblockPropertyType
    public $query;

    public function load(): void
    {
        \Drupal::database()->query('SELECT ' . (string) $this->value); // error: TaintedSql "Detected tainted SQL"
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
