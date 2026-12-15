<?php

namespace Staudenmeir\LaravelCte\Query\Grammars\Traits;

trait WrapsMySqlUnions
{
    /** @inheritDoc */
    protected function wrapUnion($sql)
    {
        // Keep a member's WITH local to its derived table on MySQL and MariaDB.
        if (str_starts_with($sql, 'with ')) {
            $sql = 'select * from ('.$sql.') as '.$this->wrapTable('cte_union');
        }

        return parent::wrapUnion($sql);
    }
}
