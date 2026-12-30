<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureProfileIsComplete
{
    /**
     * Users created from an invitation must choose a password first.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() && ! $request->user()->password_set && ! $request->routeIs('profile.complete*')) {
            return redirect()->route('profile.complete');
        }

        return $next($request);
    }
}
