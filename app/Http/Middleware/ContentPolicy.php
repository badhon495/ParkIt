<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ContentPolicy
{
    /** Tells browsers to run only our own scripts, so injected ones do nothing, and to never show the site inside another. */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (! config('app.debug')) { // Laravel's error page and the Vite dev server need inline and outside scripts.
            $response->headers->set('Content-Security-Policy', implode('; ', [
                "default-src 'self'",
                "style-src 'self' 'unsafe-inline'",
                "img-src 'self' data: https://res.cloudinary.com https://tile.openstreetmap.org",
                "form-action 'self' https://*.sslcommerz.com", // The pay button is redirected there.
                "object-src 'none'",
                "base-uri 'self'",
                "frame-ancestors 'none'",
            ]));
        }

        return $response;
    }
}
