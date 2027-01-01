<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class Eligible
{
    public function handle(Request $r, Closure $next)
    {
        $user = $r->user();
        if (! $user || $user->status !== 'active' || $r->session()->get('version') !== $user->session_version) {
            auth('web')->logoutCurrentDevice();
            $r->session()->invalidate();
            $r->session()->regenerateToken();
            abort(401);
        }

        return $next($r);
    }
}
