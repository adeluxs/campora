<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Blocks write actions from restricted or suspended accounts. Read-only access is unaffected. */
class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && ! $user->isActive()) {
            abort(403, 'Your account is currently restricted from this action.');
        }

        return $next($request);
    }
}
