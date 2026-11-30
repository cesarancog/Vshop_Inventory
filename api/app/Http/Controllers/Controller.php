<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

abstract class Controller
{
    protected function perPage(Request $request, int $default = 15): int
    {
        return max(1, min(100, $request->integer('per_page', $default)));
    }

    /** A LIKE pattern in which the user's own % and _ are literals. */
    protected function like(string $term): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($term)).'%';
    }

    /** OR together escaped LIKE clauses over fixed (never user supplied) columns. */
    protected function search($query, string $term, array $columns): void
    {
        $pattern = $this->like($term);

        $query->where(function ($inner) use ($columns, $pattern) {
            foreach ($columns as $column) {
                $inner->orWhereRaw("{$column} LIKE ? ESCAPE '!'", [$pattern]);
            }
        });
    }

    /** Sort column and direction restricted to a whitelist. */
    protected function sorting(Request $request, array $allowed, string $default, string $direction = 'asc'): array
    {
        $column = $request->string('sort')->toString();
        $dir = strtolower($request->string('direction')->toString());

        return [
            in_array($column, $allowed, true) ? $column : $default,
            in_array($dir, ['asc', 'desc'], true) ? $dir : $direction,
        ];
    }
}
