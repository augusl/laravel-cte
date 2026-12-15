<?php

namespace Staudenmeir\LaravelCte\Query\Grammars;

use Illuminate\Database\Query\Grammars\MySqlGrammar as Base;
use Staudenmeir\LaravelCte\Query\Grammars\Traits\CompilesMySqlExpressions;

class MySqlGrammar extends Base implements ExpressionGrammar
{
    use CompilesMySqlExpressions;

    /** @inheritDoc */
    protected function wrapUnion($sql)
    {
        // Isolate a member's WITH so MySQL keeps the outer CTE visible to the other members.
        if (str_starts_with($sql, 'with ')) {
            $sql = 'select * from ('.$sql.') as '.$this->wrapTable('cte_union');
        }

        return parent::wrapUnion($sql);
    }
}
