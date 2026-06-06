<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BlockSuperAdmin
{
    /**
     * Block Super Admin users from accessing company-scoped routes.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && (int) $user->role_level === 1) {
            return response()->json([
                'message' => 'Super Admin cannot access company operations.',
                'error'   => 'SUPER_ADMIN_BLOCKED',
            ], 403);
        }

        return $next($request);
    }
}
