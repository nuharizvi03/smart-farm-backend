<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserAccountAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user) {
            return $next($request);
        }

        // Prevent inactive accounts from accessing the system.
        if (!$user->is_active) {

            // Revoke the current access token.
            $token = $user->currentAccessToken();

            if ($token && method_exists($token, 'delete')) {
                $token->delete();
            }

            return response()->json([
                'success' => false,
                'message' => 'Your account is inactive. Please contact the administrator.',
            ], 401);
        }

        // These routes remain available when a password change is required.
        $allowedRoutes = [
            'api/user',
            'api/logout',
            'api/change-password',
        ];

        $currentRoute = $request->route()?->uri();

        if (
            $user->must_change_password &&
            !in_array($currentRoute, $allowedRoutes, true)
        ) {
            return response()->json([
                'success' => false,
                'must_change_password' => true,
                'message' => 'You must change your password before accessing the system.',
            ], 423);
        }

        return $next($request);
    }
}