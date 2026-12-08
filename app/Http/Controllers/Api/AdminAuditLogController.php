<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminAuditLogController extends Controller
{
    /**
     * Check whether the authenticated user is an administrator.
     */
    private function authorizeAdmin(Request $request): ?JsonResponse
    {
        if (!$request->user() || $request->user()->role !== 'admin') {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. Admin access required.',
            ], 403);
        }

        return null;
    }

    /**
     * Display audit logs with search, filters and pagination.
     */
    public function index(Request $request): JsonResponse
    {
        $unauthorized = $this->authorizeAdmin($request);

        if ($unauthorized) {
            return $unauthorized;
        }

        // Validate search and filter parameters.
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'action_type' => ['nullable', 'string', 'max:100'],
            'date_from' => ['nullable', 'date'],
            'date_to' => [
                'nullable',
                'date',
                'after_or_equal:date_from',
            ],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        // Start audit log query.
        $query = AuditLog::with([
            'user' => function ($userQuery) {
                $userQuery->withTrashed()
                    ->select('id', 'full_name', 'email', 'role');
            },
        ]);

        // Search by user name, email, action or description.
        if (!empty($validated['search'])) {
            $search = $validated['search'];

            $query->where(function ($q) use ($search) {
                $q->where('action_type', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($userQuery) use ($search) {
                        $userQuery->withTrashed()
                            ->where('full_name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        // Filter by action type.
        if (!empty($validated['action_type'])) {
            $query->where(
                'action_type',
                $validated['action_type']
            );
        }

        // Filter by start date.
        if (!empty($validated['date_from'])) {
            $query->whereDate(
                'created_at',
                '>=',
                $validated['date_from']
            );
        }

        // Filter by end date.
        if (!empty($validated['date_to'])) {
            $query->whereDate(
                'created_at',
                '<=',
                $validated['date_to']
            );
        }

        // Latest audit logs first.
        $query->latest('created_at')->latest('id');

        // Pagination.
        $perPage = $validated['per_page'] ?? 10;

        $auditLogs = $query->paginate($perPage)->withQueryString();

        // Available action types for the frontend filter.
        $actionTypes = AuditLog::query()
            ->select('action_type')
            ->distinct()
            ->orderBy('action_type')
            ->pluck('action_type');

        return response()->json([
            'success' => true,
            'message' => 'Audit logs retrieved successfully.',
            'data' => $auditLogs->items(),
            'pagination' => [
                'current_page' => $auditLogs->currentPage(),
                'last_page' => $auditLogs->lastPage(),
                'per_page' => $auditLogs->perPage(),
                'total' => $auditLogs->total(),
                'from' => $auditLogs->firstItem(),
                'to' => $auditLogs->lastItem(),
                'has_more_pages' => $auditLogs->hasMorePages(),
            ],
            'filters' => [
                'action_types' => $actionTypes,
            ],
        ]);
    }

    /**
     * Display detailed information about a specific audit log.
     */
    public function show(
        Request $request,
        AuditLog $auditLog
    ): JsonResponse {
        $unauthorized = $this->authorizeAdmin($request);

        if ($unauthorized) {
            return $unauthorized;
        }

        $auditLog->load([
            'user' => function ($userQuery) {
                $userQuery->withTrashed()
                    ->select('id', 'full_name', 'email', 'role');
            },
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Audit log details retrieved successfully.',
            'data' => $auditLog,
        ]);
    }
}
