<?php

namespace Staudenmeir\LaravelCte\Query\Grammars;

use Illuminate\Database\Query\Grammars\MySqlGrammar as Base;
use Staudenmeir\LaravelCte\Query\Grammars\Traits\CompilesMySqlExpressions;
use Staudenmeir\LaravelCte\Query\Grammars\Traits\WrapsMySqlUnions;

class MySqlGrammar extends Base implements ExpressionGrammar
{
    use CompilesMySqlExpressions;
    use WrapsMySqlUnions;
}
