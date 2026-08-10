<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Signup;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Authenticate a user and return a Sanctum token.
     */
    public function login(Request $request)
    {
        $request->validate([
            'email'    => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        // Per-email lockout: max 10 attempts in 15 minutes
        $throttleKey = 'login:' . Str::lower($request->email);

        if (RateLimiter::tooManyAttempts($throttleKey, 10)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            return response()->json([
                'message' => 'Too many login attempts. Please try again in ' . ceil($seconds / 60) . ' minute(s).',
                'error'   => 'TOO_MANY_ATTEMPTS',
            ], 429);
        }

        $user = User::with('role', 'company')
            ->where('email', $request->email)
            ->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            RateLimiter::hit($throttleKey, 900); // 15-minute window
            $signup = Signup::where('email', $request->email)
                ->orderBy('created_at', 'desc')
                ->first();

            if ($signup && $signup->status === 'pending') {
                return response()->json([
                    'message' => 'Your request is pending approval. You will receive an email with your login details once an admin approves it.',
                    'error'   => 'SIGNUP_PENDING',
                ], 403);
            }

            if ($signup && $signup->status === 'rejected') {
                return response()->json([
                    'message' => 'Your access request was not approved. Please contact support for more information.',
                    'error'   => 'SIGNUP_REJECTED',
                ], 403);
            }

            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        // Check user status
        if ($user->status !== 'active') {
            return response()->json([
                'message' => 'Your account has been ' . $user->status . '. Please contact support.',
                'error'   => 'ACCOUNT_INACTIVE',
            ], 403);
        }

        // Check company status (SA users have no company)
        if ($user->company_id && $user->company) {
            $company = $user->company;

            if (in_array($company->status, ['suspended', 'cancelled'])) {
                return response()->json([
                    'message' => 'Your company account is ' . $company->status . '. Please contact support.',
                    'error'   => 'COMPANY_INACTIVE',
                ], 403);
            }

            if ($company->status === 'pending') {
                return response()->json([
                    'message' => 'Your company account is pending approval.',
                    'error'   => 'COMPANY_PENDING',
                ], 403);
            }

            // Check trial expiry
            if ($company->status === 'trial' && $company->trial_end && $company->trial_end->isPast()) {
                return response()->json([
                    'message' => 'Your trial period has expired. Please contact support to continue.',
                    'error'   => 'TRIAL_EXPIRED',
                ], 403);
            }
        }

        // Clear failed-attempt counter on successful login
        RateLimiter::clear($throttleKey);

        // Update last login
        $user->update(['last_login' => now()]);

        // Revoke all previous tokens — one active session per user
        $user->tokens()->delete();

        // 2FA required — issue a short-lived pending token instead of a real one
        if ($user->two_factor_enabled) {
            $pendingToken = $user->createToken('2fa_pending', ['*'], now()->addMinutes(5))->plainTextToken;

            return response()->json([
                'error'         => 'REQUIRES_2FA',
                'pending_token' => $pendingToken,
            ]);
        }

        ActivityLog::record($request, 'login', 'user', $user->id, ['email' => $user->email]);

        $token = $user->createToken('auth_token')->plainTextToken;

        $permissions = $user->getPermissions();

        return response()->json([
            'data' => [
                'token'       => $token,
                'token_type'  => 'Bearer',
                'user'        => $this->formatUser($user, $permissions),
            ],
        ]);
    }

    /**
     * Revoke the current token.
     */
    public function logout(Request $request)
    {
        $user = $request->user();
        ActivityLog::record($request, 'logout', 'user', $user->id, ['email' => $user->email]);
        $user->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out successfully.']);
    }

    /**
     * Return the authenticated user with role and permissions.
     */
    public function user(Request $request)
    {
        $user = $request->user()->load('role', 'company');

        $permissions = $user->getPermissions();

        return response()->json([
            'data' => $this->formatUser($user, $permissions),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    private function formatUser(User $user, array $permissions): array
    {
        return [
            'id'             => $user->id,
            'first_name'     => $user->first_name,
            'last_name'      => $user->last_name,
            'full_name'      => $user->full_name,
            'email'          => $user->email,
            'phone'          => $user->phone,
            'status'         => $user->status,
            'company_id'     => $user->company_id,
            'company_name'   => $user->company_name,
            'company_slug'   => optional($user->company)->slug,
            'role_id'        => $user->role_id,
            'role_name'      => optional($user->role)->name,
            'role_level'     => $user->role_level,
            'is_super_admin'     => $user->is_super_admin,
            'last_login'         => $user->last_login,
            'two_factor_enabled' => $user->two_factor_enabled,
            'permissions'        => $permissions,
        ];
    }
}
