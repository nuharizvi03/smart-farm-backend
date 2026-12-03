<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Crop;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminDashboardController extends Controller
{
    /**
     * Display system administration dashboard statistics.
     */
    public function index(Request $request): JsonResponse
    {
        // Admin-only protection
        if ($request->user()->role !== 'admin') {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. Admin access required.'
            ], 403);
        }

        // Database connectivity check
        $databaseStatus = 'disconnected';

        try {
            DB::select('SELECT 1');
            $databaseStatus = 'connected';
        } catch (\Throwable $exception) {
            report($exception);
        }

        // Total registered farmers
        $totalFarmers = User::where('role', 'farmer')->count();

        // Active crop plans
        $activeCropPlans = Crop::whereIn('status', [
            'planned',
            'planted',
            'growing',
        ])->count();

        // Active Sanctum sessions/tokens
        $activeSessions = DB::table('personal_access_tokens')
            ->where(function ($query) {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->count();

        // System error/failure summary
        $totalSystemErrors = DB::table('failed_jobs')->count();

        // Overall system health
        $systemHealth = (
            $databaseStatus === 'connected' &&
            $totalSystemErrors === 0
        ) ? 'operational' : 'attention_required';

        return response()->json([
            'success' => true,
            'message' => 'Admin dashboard statistics retrieved successfully.',

            'data' => [
                'total_farmers' => $totalFarmers,
                'active_crop_plans' => $activeCropPlans,
                'active_sessions' => $activeSessions,

                'system_errors' => [
                    'total' => $totalSystemErrors,
                ],

                'system_health' => [
                    'api_status' => 'online',
                    'database_status' => $databaseStatus,
                    'overall_status' => $systemHealth,
                ],
            ],
        ]);
    }
}
