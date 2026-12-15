<?php

namespace Staudenmeir\LaravelCte\Query\Grammars;

use Illuminate\Database\Connection;
use SingleStore\Laravel\Query\SingleStoreQueryGrammar;
use Staudenmeir\LaravelCte\Query\Grammars\Traits\CompilesMySqlExpressions;

class SingleStoreGrammar extends SingleStoreQueryGrammar implements ExpressionGrammar
{
    use CompilesMySqlExpressions;

    public function __construct(Connection $connection, mixed $ignoreOrderByInDeletes, mixed $ignoreOrderByInUpdates)
    {
        parent::__construct($connection, $ignoreOrderByInDeletes, $ignoreOrderByInUpdates);

        $this->registerExpressionComponents();
    }
}
