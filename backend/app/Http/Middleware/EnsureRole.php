<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Usage: ->middleware('role:merchant') or 'role:merchant,admin'. */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        $allowed = array_map(fn (string $r) => UserRole::from($r), $roles);

        if (! $user || ! $user->hasRole(...$allowed)) {
            abort(Response::HTTP_FORBIDDEN, __('api.forbidden_role'));
        }

        return $next($request);
    }
}
