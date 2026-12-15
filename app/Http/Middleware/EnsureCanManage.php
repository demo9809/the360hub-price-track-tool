<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureCanManage
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless($request->user()?->canManage(), 403, 'Your role can view this but not change it.');

        return $next($request);
    }
}
