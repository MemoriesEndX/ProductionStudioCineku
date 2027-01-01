<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class BrowserOrigin
{
    public function handle(Request $request, Closure $next)
    {
        $origin = $request->header('Origin');
        if (! $request->isMethodSafe() && $origin !== null && $origin !== rtrim(config('app.url'), '/')) {
            abort(403);
        }
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
