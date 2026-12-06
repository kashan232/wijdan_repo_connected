<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user) {
            abort(403, 'Unauthorized. Sirf admin access kar sakta hai.');
        }

        if ($user->email === 'superadmin@gmail.com' || $user->hasRole('Super Admin')) {
            return $next($request);
        }

        if ($user->hasRole('period_viewer')) {
            if ($request->is('period-sensitive/*')) {
                return $next($request);
            }
            if ($request->is('period-closing', 'period-closing/*') && $user->can('Period Closing')) {
                return $next($request);
            }
            if ($request->is('period-archive', 'period-archive/*') && $user->can('Closed Period Archive')) {
                return $next($request);
            }
        }

        abort(403, 'Unauthorized. Sirf admin access kar sakta hai.');
    }
}
