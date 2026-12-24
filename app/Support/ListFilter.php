<?php

namespace App\Support;

use Closure;
use Illuminate\Http\Request;

/**
 * Server side of the search and filter bar on the management pages
 * (resources/views/partials/list-filters.blade.php).
 *
 * The bar sends f_search plus one f_<key> per dropdown with every table
 * request. Apply them to the base query, before it is given to DataTables.
 */
class ListFilter
{
    /** "JSS1 A" and "JSS1A" both find class JSS1, arm A. */
    public const CLASS_LABEL = "CONCAT_WS(' ', schoolclass.schoolclass, schoolarm.arm, CONCAT(schoolclass.schoolclass, schoolarm.arm))";

    private const MAX_WORDS = 8;

    /**
     * @param  \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder  $query
     * @param  string[]  $searchable  SQL expressions the search box looks in (never user input)
     * @param  array<string, string|Closure>  $filters  dropdown key => column, or fn ($query, $value)
     */
    public static function apply($query, Request $request, array $searchable, array $filters = [])
    {
        foreach ($filters as $key => $target) {
            $value = $request->input('f_' . $key);
            if (!is_scalar($value) || (string) $value === '') {
                continue;
            }

            $target instanceof Closure ? $target($query, $value) : $query->where($target, $value);
        }

        $search = $request->input('f_search');

        return self::search($query, is_scalar($search) ? (string) $search : '', $searchable);
    }

    /**
     * Every word must be found in at least one of the expressions, in any
     * order, so "maths jss1 first" and "john doe" / "doe john" all work.
     */
    public static function search($query, string $term, array $searchable)
    {
        $words = preg_split('/\s+/u', mb_strtolower(trim($term)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_slice($words, 0, self::MAX_WORDS);

        foreach ($words as $word) {
            $escaped  = addcslashes($word, '%_\\');
            $patterns = ['%' . $escaped . '%'];

            // A lone letter next to other words ("jss1 a") is almost always an
            // arm or an initial, so it must start a word, not sit inside one.
            if (count($words) > 1 && preg_match('/^\pL$/u', $word)) {
                $patterns = [$escaped . '%', '% ' . $escaped . '%'];
            }

            $query->where(function ($q) use ($searchable, $patterns) {
                foreach ($searchable as $expression) {
                    foreach ($patterns as $pattern) {
                        $q->orWhereRaw("LOWER({$expression}) LIKE ?", [$pattern]);
                    }
                }
            });
        }

        return $query;
    }
}
