<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SuperAdminOnly
{
    /**
     * Allow only Super Admin users (role level === 1) to pass.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || (int) $user->role_level !== 1) {
            return response()->json([
                'message' => 'Access denied. Super Admin access required.',
                'error'   => 'SUPER_ADMIN_REQUIRED',
            ], 403);
        }

        return $next($request);
    }
}
