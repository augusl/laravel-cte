# Laravel CTE

[![Latest Stable Version](https://poser.pugx.org/augusl/laravel-cte/v/stable)](https://packagist.org/packages/augusl/laravel-cte)
[![License](https://poser.pugx.org/augusl/laravel-cte/license)](LICENSE)

This fork of [staudenmeir/laravel-cte](https://github.com/staudenmeir/laravel-cte) adds TiDB support
to common table expressions (CTEs) in the Laravel query builder and Eloquent.
It keeps the original PHP namespace and service provider.

## Installation

For Laravel 13, run

    composer require "augusl/laravel-cte:~1.13.1"

This package replaces `staudenmeir/laravel-cte` at the same version. Remove any direct
requirement for the original package before installing this fork. Both use the same PHP classes.

## Versions

| Laravel | PHP | Composer constraint | Branch |
|:--------|:----|:--------------------|:-------|
| 13.x | ^8.3 | `~1.13.1` | `laravel-13` |
| 12.x | ^8.2 | `~1.12.8` | `laravel-12` |
| 11.x | ^8.2 | `1.12.6` | `main` |

The earlier `v1.12.5` also targets Laravel 12. The intervening `v1.12.6` targets Laravel 11.

## Compatibility

- TiDB with `pdo_mysql`
- MySQL 8.0+
- MariaDB 10.2+
- PostgreSQL 9.4+
- SQLite 3.8.3+
- SQL Server 2008+
- Oracle with `yajra/laravel-oci8`
- SingleStore with `singlestoredb/singlestoredb-laravel` 2.x
- Firebird with `harrygulliford/laravel-firebird` 4.x

### TiDB

Use the MySQL connection settings for your TiDB cluster, with `driver` set to `tidb`
and the port set to your SQL port (usually `4000`). Choose a collation supported by your cluster,
such as `utf8mb4_bin` for TiDB 6.5. The package uses Laravel's MySQL
connector by default and preserves registered TiDB connectors and connection resolvers.

If a custom resolver returns its own connection without CTE support, use the
`Staudenmeir\LaravelCte\Eloquent\QueriesExpressions` trait on your models or create a
`Staudenmeir\LaravelCte\Query\Builder` with that connection.

## Usage

- [SELECT Queries](#select-queries)
    - [Recursive Expressions](#recursive-expressions)
    - [Materialized Expressions](#materialized-expressions)
    - [Custom Columns](#custom-columns)
    - [Cycle Detection](#cycle-detection)
- [INSERT/UPDATE/DELETE Queries](#insertupdatedelete-queries)
- [Eloquent](#eloquent)
    - [Recursive Relationships](#recursive-relationships)
- [Lumen](#lumen)

### SELECT Queries

Use `withExpression()` and provide a query builder instance, an SQL string or a closure:

```php
$posts = DB::table('p')
    ->select('p.*', 'u.name')
    ->withExpression('p', DB::table('posts'))
    ->withExpression('u', function ($query) {
        $query->from('users');
    })
    ->join('u', 'u.id', '=', 'p.user_id')
    ->get();
```

#### Recursive Expressions

Use `withRecursiveExpression()` for recursive expressions:

```php
$query = DB::table('users')
    ->whereNull('parent_id')
    ->unionAll(
        DB::table('users')
            ->select('users.*')
            ->join('tree', 'tree.id', '=', 'users.parent_id')
    );

$tree = DB::table('tree')
    ->withRecursiveExpression('tree', $query)
    ->get();
```

#### Materialized Expressions

Use `withMaterializedExpression()`/`withNonMaterializedExpression()` for (non-)materialized expressions (PostgreSQL,
SQLite):

```php
$posts = DB::table('p')
    ->select('p.*', 'u.name')
    ->withMaterializedExpression('p', DB::table('posts'))
    ->withNonMaterializedExpression('u', function ($query) {
        $query->from('users');
    })
    ->join('u', 'u.id', '=', 'p.user_id')
    ->get();
```

#### Custom Columns

You can provide the expression's columns as the third argument:

```php
$query = 'select 1 union all select number + 1 from numbers where number < 10';

$numbers = DB::table('numbers')
    ->withRecursiveExpression('numbers', $query, ['number'])
    ->get();
```

#### Cycle Detection

[MariaDB 10.5.2+](https://mariadb.com/kb/en/with/#cycle-restrict)
and [PostgreSQL 14+](https://www.postgresql.org/docs/current/queries-with.html#QUERIES-WITH-CYCLE) support native cycle
detection to prevent infinite loops in recursive expressions. Provide the column(s) that indicate(s) a cycle as the
third argument to `withRecursiveExpressionAndCycleDetection()`:

```php
$query = DB::table('users')
    ->whereNull('parent_id')
    ->unionAll(
        DB::table('users')
            ->select('users.*')
            ->join('tree', 'tree.id', '=', 'users.parent_id')
    );

$tree = DB::table('tree')
    ->withRecursiveExpressionAndCycleDetection('tree', $query, 'id')
    ->get();
```

On PostgreSQL, you can customize the name of the column that shows whether a cycle has been detected and the name of the
column that tracks the path:

```php
$tree = DB::table('tree')
    ->withRecursiveExpressionAndCycleDetection('tree', $query, 'id', 'is_cycle', 'path')
    ->get();
```

### INSERT/UPDATE/DELETE Queries

You can use common table expressions in `INSERT`, `UPDATE` and `DELETE` queries:

```php
DB::table('profiles')
    ->withExpression('u', DB::table('users')->select('id', 'name'))
    ->insertUsing(['user_id', 'name'], DB::table('u'));
```

```php
DB::table('profiles')
    ->withExpression('u', DB::table('users'))
    ->join('u', 'u.id', '=', 'profiles.user_id')
    ->update(['profiles.name' => DB::raw('u.name')]);
```

```php
DB::table('profiles')
    ->withExpression('u', DB::table('users')->where('active', false))
    ->whereIn('user_id', DB::table('u')->select('id'))
    ->delete();
```

### Eloquent

You can use common table expressions in Eloquent queries.

The service provider enables CTEs automatically. For a custom connection, you can add the `QueriesExpressions` trait explicitly.

```php
class User extends Model
{
    use \Staudenmeir\LaravelCte\Eloquent\QueriesExpressions;
}

$query = User::whereNull('parent_id')
    ->unionAll(
        User::select('users.*')
            ->join('tree', 'tree.id', '=', 'users.parent_id')
    );

$tree = User::from('tree')
    ->withRecursiveExpression('tree', $query)
    ->get();
```

#### Recursive Relationships

[staudenmeir/laravel-adjacency-list](https://github.com/staudenmeir/laravel-adjacency-list)
supports recursive relationships. Its 1.25 and 1.26 releases select their own grammar by
driver name. For TiDB, use a compatible `mysql` connection for those relationships.
You can use `withRecursiveExpression()` directly with the `tidb` driver.

### Lumen

If you are using Lumen, you have to instantiate the query builder manually:

```php
$builder = new \Staudenmeir\LaravelCte\Query\Builder(app('db')->connection());

$result = $builder->from(...)->withExpression(...)->get();
```

In Eloquent, the `QueriesExpressions` trait is required for *all* versions of Lumen.

## Contributing

Please see [CONTRIBUTING](.github/CONTRIBUTING.md) and [CODE OF CONDUCT](.github/CODE_OF_CONDUCT.md) for details.
