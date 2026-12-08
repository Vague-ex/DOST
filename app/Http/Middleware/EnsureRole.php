<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Objective 2 - role boundary. Declared per route so a page's permissions are
 * visible where the route is defined, not buried in a view that might forget to
 * hide a link. A refusal renders a navigable page rather than a bare 403, so a
 * user who lands on it can get back without using the browser's back button.
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if ($user && $user->hasRole(...$roles)) {
            return $next($request);
        }

        return response()->view('errors.role', ['roles' => $roles], 403);
    }
}
