<?php

namespace Staudenmeir\LaravelCte\Query\Grammars\Traits;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Str;
use Staudenmeir\LaravelCte\Query\Builder as CteBuilder;

trait CompilesSQLiteExpressions
{
    use CompilesExpressions {
        compileDelete as compileDeleteTrait;
    }

    /**
     * Compile a single union statement.
     *
     * @param array{query: \Illuminate\Database\Query\Builder|\Illuminate\Database\Eloquent\Builder<*>, all: bool} $union
     * @return string
     */
    protected function compileUnion(array $union)
    {
        $backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 10);

        $builderClasses = [CteBuilder::class, 'Staudenmeir\EloquentEagerLimitXLaravelCte\Query\Builder'];

        for ($i = 6; $i <= 9; $i++) {
            if (isset($backtrace[$i]['class']) && in_array($backtrace[$i]['class'], $builderClasses)
                && $backtrace[$i]['function'] === 'withExpression') {
                $conjunction = $union['all'] ? ' union all ' : ' union ';

                return $conjunction.$union['query']->toSql();
            }
        }

        return parent::compileUnion($union);
    }

    /**
     * @param list<string|\Illuminate\Database\Query\Expression<*>> $columns
     * @return string
     */
    public function compileInsertOrIgnoreUsing(Builder $query, array $columns, string $sql)
    {
        // Apply OR IGNORE before a CTE identifier or literal can match the INSERT keyword.
        $insert = parent::compileInsertUsing($query, $columns, $sql);

        return $this->compileInsertWithExpressions($query, Str::replaceStart('insert ', 'insert or ignore ', $insert));
    }

    /** @inheritDoc */
    public function compileDelete(Builder $query)
    {
        if ($query->joins || isset($query->limit)) {
            return parent::compileDelete($query);
        }

        return $this->compileDeleteTrait($query);
    }
}
