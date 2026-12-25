<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RejectBrokenText
{
    /** PostgreSQL refuses text that is not valid UTF-8, and password hashing refuses null characters. */
    public function handle(Request $request, Closure $next): Response
    {
        $input = $request->input();
        array_walk_recursive($input, fn ($value) => abort_if(
            is_string($value) && (str_contains($value, "\0") || ! mb_check_encoding($value, 'UTF-8')), 400
        ));

        return $next($request);
    }
}
