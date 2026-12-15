<?php

namespace Staudenmeir\LaravelCte\Tests;

use Illuminate\Database\Connectors\MySqlConnector;
use Illuminate\Support\Facades\DB;
use Orchestra\Testbench\TestCase;
use Staudenmeir\LaravelCte\DatabaseServiceProvider;
use Staudenmeir\LaravelCte\Query\Builder;
use Staudenmeir\LaravelCte\Query\Grammars\MySqlGrammar;

class TiDBTest extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [DatabaseServiceProvider::class];
    }

    public function testTiDBUsesMySqlConnectorUnlessOneIsRegistered(): void
    {
        $factory = $this->app['db.factory'];
        $config = ['driver' => 'tidb'];
        $this->assertInstanceOf(MySqlConnector::class, $factory->createConnector($config));

        $connector = new MySqlConnector();
        $this->app->instance('db.connector.tidb', $connector);
        (new DatabaseServiceProvider($this->app))->register();

        $this->assertSame($connector, $this->app['db.factory']->createConnector($config));
    }

    public function testRecursiveQueryPreservesPrefixAndBindings(): void
    {
        $db = DB::build(['driver' => 'tidb', 'database' => 'test', 'prefix' => 'app_']);
        $tree = $db->table('tree')
            ->withRecursiveExpression('tree', $db->table('users')->where('id', 7))
            ->where('id', '>', 2);

        $this->assertSame('tidb', $db->getDriverName());
        $this->assertInstanceOf(MySqlGrammar::class, $tree->getGrammar());
        $this->assertSame(
            'with recursive `app_tree` as (select * from `app_users` where `id` = ?) select * from `app_tree` where `id` > ?',
            $tree->toSql()
        );
        $this->assertSame([7, 2], $tree->getBindings());
    }

    public function testNativeGrammarUsesCTEBuilderAndRespectsCustomGrammar(): void
    {
        $db = DB::build(['driver' => 'tidb', 'database' => 'test']);
        $builder = new Builder($db, $db->getQueryGrammar());
        $this->assertInstanceOf(MySqlGrammar::class, $builder->getGrammar());

        $custom = new class ($db) extends MySqlGrammar {};
        $this->assertSame($custom, (new Builder($db, $custom))->getGrammar());
    }

    public function testUpdateBindsExpressionsBeforeJoinAndSet(): void
    {
        $db = DB::build(['driver' => 'tidb', 'database' => 'test']);
        $log = $db->pretend(function () use ($db) {
            $db->table('posts')
                ->withExpression('u', $db->table('users')->where('followers', '>', 10))
                ->joinWhere('u', 'u.id', '=', 2)
                ->where('posts.id', 12)
                ->update(['views' => 3]);
        });

        $this->assertSame([10, 2, 3, 12], $log[0]['bindings']);
    }
}
