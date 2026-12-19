<?php

namespace Arbp\LaravelCrud\Http\Middleware;

use Arbp\LaravelCrud\Contracts\MenuAccessChecker;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class MenuAccessMiddleware implements MenuAccessChecker
{
    public function allowsMenu(Authenticatable $user): bool
    {
        return false;
    }

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }
}
