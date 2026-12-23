<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;

final class SqlLike
{
    public const ESCAPE_CHAR = '!';

    /**
     * Build a contains LIKE pattern (`%escaped%`) escaping literal %, _, and the escape character.
     */
    public static function containsPattern(string $term): string
    {
        $escaped = str_replace(
            [self::ESCAPE_CHAR, '%', '_'],
            [self::ESCAPE_CHAR.self::ESCAPE_CHAR, self::ESCAPE_CHAR.'%', self::ESCAPE_CHAR.'_'],
            trim($term)
        );

        return '%'.$escaped.'%';
    }

    /**
     * Apply a wildcard-safe `column LIKE ? ESCAPE '!'` condition (portable across MySQL, MariaDB, SQLite).
     *
     * @param  Builder<Model>|QueryBuilder  $query
     */
    public static function whereContains(Builder|QueryBuilder $query, string $column, string $term, string $boolean = 'and'): void
    {
        $pattern = self::containsPattern($term);
        $wrapped = $query->getGrammar()->wrap($column);

        $query->whereRaw("{$wrapped} LIKE ? ESCAPE '".self::ESCAPE_CHAR."'", [$pattern], $boolean);
    }

    /**
     * Apply a wildcard-safe `OR column LIKE ? ESCAPE '!'` condition.
     *
     * @param  Builder<Model>|QueryBuilder  $query
     */
    public static function orWhereContains(Builder|QueryBuilder $query, string $column, string $term): void
    {
        self::whereContains($query, $column, $term, 'or');
    }
}
