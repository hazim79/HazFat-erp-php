<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** يمنع فتح الشاشة لمن لا يملك صلاحيتها: ->middleware('perm:card.account') */
class RequirePermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        abort_unless($request->user()?->hasPermission($permission), 403, 'لا تملك صلاحية فتح هذه الشاشة.');

        return $next($request);
    }
}
