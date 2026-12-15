<?php

namespace Staudenmeir\LaravelCte\Tests;

use PHPUnit\Framework\TestCase;
use Staudenmeir\LaravelCte\Query\OracleBuilder;
use Yajra\Oci8\Oci8Connection;

class OracleGrammarTest extends TestCase
{
    public function testOuterUnionCompilesExpressionsOnce(): void
    {
        $connection = new Oci8Connection(fn () => throw new \LogicException('Compilation only'), 'test', '', [
            'driver' => 'oracle',
        ]);
        $query = (new OracleBuilder($connection))->from('u')->where('id', 1)
            ->unionAll($connection->table('u')->where('id', 3))
            ->withExpression('u', $connection->table('users')->where('followers', '>', 5));

        $this->assertStringStartsWith('with "U" as (', $query->toSql());
        $this->assertSame(3, substr_count($query->toSql(), '?'));
        $this->assertSame([5, 1, 3], $query->getBindings());
    }
}
