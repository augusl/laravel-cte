<?php

namespace Staudenmeir\LaravelCte\Query\Traits;

use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Grammars\Grammar;
use Illuminate\Database\Query\Processors\Processor;
use RuntimeException;
use Staudenmeir\LaravelCte\Query\Grammars\FirebirdGrammar;
use Staudenmeir\LaravelCte\Query\Grammars\MariaDbGrammar;
use Staudenmeir\LaravelCte\Query\Grammars\MySqlGrammar;
use Staudenmeir\LaravelCte\Query\Grammars\OracleGrammar;
use Staudenmeir\LaravelCte\Query\Grammars\PostgresGrammar;
use Staudenmeir\LaravelCte\Query\Grammars\SingleStoreGrammar;
use Staudenmeir\LaravelCte\Query\Grammars\SQLiteGrammar;
use Staudenmeir\LaravelCte\Query\Grammars\SqlServerGrammar;
use Yajra\Oci8\Oci8Connection;

trait BuildsExpressionQueries
{
    /**
     * The Laravel native query grammars.
     *
     * @var list<class-string<\Illuminate\Database\Query\Grammars\Grammar>>
     */
    public const NATIVE_GRAMMARS = [
        \Illuminate\Database\Query\Grammars\MySqlGrammar::class,
        \Illuminate\Database\Query\Grammars\MariaDbGrammar::class,
        \Illuminate\Database\Query\Grammars\PostgresGrammar::class,
        \Illuminate\Database\Query\Grammars\SQLiteGrammar::class,
        \Illuminate\Database\Query\Grammars\SqlServerGrammar::class,
    ];

    /**
     * The common table expressions.
     *
     * @var list<array{name: string, query: string, columns: list<string|\Illuminate\Database\Query\Expression<*>>|null,
     *       recursive: bool, materialized: bool|null,
     *       cycle: array{columns: list<string>, markColumn: string, pathColumn: string}|null}>
     */
    public $expressions = [];

    /**
     * The common table expressions for union queries.
     *
     * @var list<array{name: string, query: string, columns: list<string|\Illuminate\Database\Query\Expression<*>>|null,
     *        recursive: bool, materialized: bool|null,
     *        cycle: array{columns: list<string>, markColumn: string, pathColumn: string}|null}>
     */
    public $unionExpressions = [];

    /**
     * The recursion limit.
     *
     * @var int|null
     */
    public $recursionLimit;

    /**
     * The recursion limit for union queries.
     *
     * @var int|null
     */
    public $unionRecursionLimit;

    /**
     * Create a new query builder instance.
     *
     * @param \Illuminate\Database\Connection $connection
     * @param \Illuminate\Database\Query\Grammars\Grammar|null $grammar
     * @param \Illuminate\Database\Query\Processors\Processor|null $processor
     * @return void
     */
    public function __construct(Connection $connection, ?Grammar $grammar = null, ?Processor $processor = null)
    {
        // Override the provided grammar if it is null or a native grammar
        if (is_null($grammar) || in_array($grammar::class, self::NATIVE_GRAMMARS)) {
            $grammar = $this->getQueryGrammar($connection);
        }

        $processor = $processor ?: $connection->getPostProcessor();

        parent::__construct($connection, $grammar, $processor);

        $this->bindings = ['unionExpressions' => [], 'expressions' => []] + $this->bindings;
    }

    /**
     * Get the query grammar.
     *
     * @param \Illuminate\Database\Connection $connection
     * @return \Illuminate\Database\Query\Grammars\Grammar
     */
    protected function getQueryGrammar(Connection $connection)
    {
        $driver = $connection->getDriverName();

        return match ($driver) {
            'mysql', 'tidb' => new MySqlGrammar($connection),
            'mariadb' => new MariaDbGrammar($connection),
            'pgsql' => new PostgresGrammar($connection),
            'sqlite' => new SQLiteGrammar($connection),
            'sqlsrv' => new SqlServerGrammar($connection),
            'oracle' => $connection instanceof Oci8Connection
                ? new OracleGrammar($connection)
                : throw new RuntimeException('Oracle requires an Oci8Connection.'),
            'singlestore' => new SingleStoreGrammar(
                connection: $connection,
                ignoreOrderByInDeletes: $connection->getConfig('ignore_order_by_in_deletes'),
                ignoreOrderByInUpdates: $connection->getConfig('ignore_order_by_in_updates')
            ),
            'firebird' => new FirebirdGrammar($connection),
            default => throw new RuntimeException('This database is not supported.'), // @codeCoverageIgnore
        };
    }

    /**
     * Add a common table expression to the query.
     *
     * @param string $name
     * @param string|\Closure|\Illuminate\Database\Query\Builder $query
     * @param list<string|\Illuminate\Database\Query\Expression<*>>|null $columns
     * @param bool $recursive
     * @param bool|null $materialized
     * @param array{columns: list<string>, markColumn: string, pathColumn: string}|null $cycle
     * @return $this
     */
    public function withExpression($name, $query, ?array $columns = null, $recursive = false, $materialized = null, ?array $cycle = null)
    {
        /** @var string $query */
        /** @var list<mixed> $bindings */
        [$query, $bindings] = $this->createSub($query);

        $expression = compact('name', 'query', 'columns', 'recursive', 'materialized', 'cycle');

        // Outer UNION expressions are compiled before the first member's expressions.
        if ($this->unions) {
            $this->unionExpressions[] = $expression;
            $type = 'unionExpressions';
        } else {
            $this->expressions[] = $expression;
            $type = 'expressions';
        }

        /** @var array{unionExpressions: list<mixed>, expressions: list<mixed>} $current */
        $current = $this->bindings;
        $this->bindings[$type] = array_merge($current[$type], array_map($this->castBinding(...), $bindings));

        return $this;
    }

    /**
     * Add a recursive common table expression to the query.
     *
     * @param string $name
     * @param string|\Closure|\Illuminate\Database\Query\Builder $query
     * @param list<string|\Illuminate\Database\Query\Expression<*>>|null $columns
     * @param array{columns: list<string>, markColumn: string, pathColumn: string}|null $cycle
     * @return $this
     */
    public function withRecursiveExpression($name, $query, $columns = null, ?array $cycle = null)
    {
        return $this->withExpression($name, $query, $columns, true, null, $cycle);
    }

    /**
     * Add a recursive common table expression with cycle detection to the query.
     *
     * @param string $name
     * @param string|\Closure|\Illuminate\Database\Query\Builder $query
     * @param list<string>|string $cycleColumns
     * @param string $markColumn
     * @param string $pathColumn
     * @param list<string|\Illuminate\Database\Query\Expression<*>>|null $columns
     * @return $this
     */
    public function withRecursiveExpressionAndCycleDetection($name, $query, $cycleColumns, $markColumn = 'is_cycle', $pathColumn = 'path', $columns = null)
    {
        $cycleColumns = (array) $cycleColumns;

        $cycle = [
            'columns' => $cycleColumns
        ] + compact('markColumn', 'pathColumn');

        return $this->withRecursiveExpression($name, $query, $columns, $cycle);
    }

    /**
     * Add a materialized common table expression to the query.
     *
     * @param string $name
     * @param string|\Closure|\Illuminate\Database\Query\Builder $query
     * @param list<string|\Illuminate\Database\Query\Expression<*>>|null $columns
     * @return $this
     */
    public function withMaterializedExpression($name, $query, $columns = null)
    {
        return $this->withExpression($name, $query, $columns, false, true);
    }

    /**
     * Add a non-materialized common table expression to the query.
     *
     * @param string $name
     * @param string|\Closure|\Illuminate\Database\Query\Builder $query
     * @param list<string|\Illuminate\Database\Query\Expression<*>>|null $columns
     * @return $this
     */
    public function withNonMaterializedExpression($name, $query, $columns = null)
    {
        return $this->withExpression($name, $query, $columns, false, false);
    }

    /**
     * Set the recursion limit of the query.
     *
     * @param int $value
     * @return $this
     */
    public function recursionLimit($value)
    {
        $this->{$this->unions ? 'unionRecursionLimit' : 'recursionLimit'} = $value;

        return $this;
    }

    /** @param list<string|\Illuminate\Database\Query\Expression<*>> $columns */
    public function insertUsing(array $columns, $query)
    {
        return $this->insertUsingExpressions($columns, $query, false);
    }

    /** @param list<string|\Illuminate\Database\Query\Expression<*>> $columns */
    public function insertOrIgnoreUsing(array $columns, $query)
    {
        return $this->insertUsingExpressions($columns, $query, true);
    }

    /**
     * @param list<string|\Illuminate\Database\Query\Expression<*>> $columns
     * @param string|\Closure|\Illuminate\Database\Eloquent\Builder<*>|\Illuminate\Database\Query\Builder $query
     */
    private function insertUsingExpressions(array $columns, $query, bool $ignore): int
    {
        $this->applyBeforeQueryCallbacks();

        /** @var string $sql */
        /** @var list<mixed> $bindings */
        [$sql, $bindings] = $this->createSub($query);

        /** @var array{expressions: list<mixed>} $target */
        $target = $this->bindings;

        return $this->connection->affectingStatement(
            $ignore
                ? $this->grammar->compileInsertOrIgnoreUsing($this, $columns, $sql)
                : $this->grammar->compileInsertUsing($this, $columns, $sql),
            $this->cleanBindings(array_merge($target['expressions'], $bindings))
        );
    }

    /** @param array<string, mixed> $values */
    public function update(array $values)
    {
        // Early Laravel 12 versions only recognize base builders as update subqueries.
        foreach ($values as $column => $value) {
            if ($value instanceof Relation) {
                $value = $value->getQuery();
            }

            if ($value instanceof EloquentBuilder) {
                $values[$column] = $value->toBase();
            }
        }

        return parent::update($values);
    }

    /**
     * Update records in a PostgreSQL database using the update from syntax.
     *
     * @param array<string, mixed> $values
     * @return int
     */
    public function updateFrom(array $values)
    {
        $this->applyBeforeQueryCallbacks();

        /** @var \Illuminate\Database\Query\Grammars\PostgresGrammar $grammar */
        $grammar = $this->grammar;

        $sql = $grammar->compileUpdateFrom($this, $values);

        return $this->connection->update($sql, $this->cleanBindings(
            $grammar->prepareBindingsForUpdateFrom($this->bindings, $values)
        ));
    }
}
