<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class ProfileController extends Controller
{
    /**
     * Show authenticated user's profile.
     */
    public function show(Request $request)
    {
        return response()->json([
            'success' => true,
            'data' => $request->user(),
        ]);
    }

    /**
     * Update authenticated user's profile.
     */
    public function update(Request $request)
    {
        $user = $request->user();

        $user->update($request->only([
            'full_name',
            'mobile',
            'district',
            'province',
            'farm_name',
        ]));

        return response()->json([
            'success' => true,
            'message' => 'Profile updated successfully.',
            'data' => $user->fresh(),
        ]);
    }

    /**
     * Change password.
     *
     * We will implement proper validation later.
     */
    /**
 * Change authenticated user's password.
 */
    public function changePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = $request->user();

        // Verify the current password.
        if (!Hash::check($validated['current_password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'The current password is incorrect.',
            ], 422);
        }

        // Save the new password and remove the forced-change requirement.
        $user->update([
            'password' => Hash::make($validated['password']),
            'must_change_password' => false,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Password changed successfully.',
            'must_change_password' => false,
        ]);
    }

    /**
     * Upload profile photo.
     *
     * We will implement file upload later.
     */
    public function uploadPhoto(Request $request)
    {
        return response()->json([
            'success' => true,
            'message' => 'Profile photo endpoint is available.',
        ]);
    }
}