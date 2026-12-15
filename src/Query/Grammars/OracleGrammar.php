<?php

namespace Staudenmeir\LaravelCte\Query\Grammars;

use Staudenmeir\LaravelCte\Query\Grammars\Traits\CompilesOracleExpressions;
use Yajra\Oci8\Oci8Connection;
use Yajra\Oci8\Query\Grammars\OracleGrammar as Base;

class OracleGrammar extends Base implements ExpressionGrammar
{
    use CompilesOracleExpressions;

    public function __construct(Oci8Connection $connection)
    {
        parent::__construct($connection);

        $this->registerExpressionComponents();
    }
}
