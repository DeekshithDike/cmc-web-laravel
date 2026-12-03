<?php

namespace App\Http\Middleware;

use App\Models\SuperAdmin;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('superadmin');

        if (! $user instanceof SuperAdmin) {
            abort(403, 'Super admin access required.');
        }

        return $next($request);
    }
}
