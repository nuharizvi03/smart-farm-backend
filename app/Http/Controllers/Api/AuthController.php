<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use Illuminate\Auth\Events\Registered;
use App\Services\AuditLogService;

class AuthController extends Controller
{
    public function __construct(
        private AuditLogService $auditLogService
    ) {
    }

    /**
     * Register a new user
     */
    public function register(RegisterRequest $request)
    {
        $user = User::create([
            'full_name' => $request->full_name,
            'mobile' => $request->mobile,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role' => 'farmer',
            'district' => $request->district,
            'province' => $request->province,
            'farm_name' => $request->farm_name,
        ]);

        // Send email verification notification
        event(new Registered($user));

        // Create Sanctum token
        $token = $user->createToken('auth_token')->plainTextToken;

        // Record successful registration
        $this->auditLogService->log(
            $user,
            'REGISTER',
            'User registered successfully.',
            [
                'role' => $user->role,
                'email' => $user->email,
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Registration successful. Please verify your email.',
            'token' => $token,
            'user' => $user
        ], 201);
    }

    /**
     * Login
     */
    /**
 * Login
 */
public function login(LoginRequest $request)
{
    if (!Auth::attempt($request->only('email', 'password'))) {
        return response()->json([
            'success' => false,
            'message' => 'Invalid email or password.',
        ], 401);
    }

    $user = User::where('email', $request->email)->first();

    // Prevent inactive accounts from logging in.
    if (!$user || !$user->is_active) {
        return response()->json([
            'success' => false,
            'message' => 'Your account is inactive. Please contact the administrator.',
        ], 403);
    }

    $token = $user->createToken('auth_token')->plainTextToken;

    // Record successful login.
    $this->auditLogService->log(
        $user,
        'LOGIN',
        'User logged in successfully.',
        [
            'email' => $user->email,
        ]
    );

    return response()->json([
        'success' => true,
        'message' => $user->must_change_password
            ? 'Login successful. Please change your password to continue.'
            : 'Login successful.',
        'token' => $token,
        'user' => $user,
        'must_change_password' => $user->must_change_password,
    ], 200);
}

    /**
     * Logout
     */
    public function logout(Request $request)
    {
        // Record logout before deleting the current token
        $this->auditLogService->log(
            $request->user(),
            'LOGOUT',
            'User logged out successfully.'
        );

        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully.'
        ], 200);
    }
}