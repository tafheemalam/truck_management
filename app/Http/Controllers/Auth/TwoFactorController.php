<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Services\TotpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class TwoFactorController extends Controller
{
    /**
     * Generate a new 2FA secret and return it for QR / manual setup.
     * Does NOT enable 2FA until the user confirms a valid code.
     */
    public function setup(Request $request)
    {
        $user = $request->user();

        if ($user->two_factor_enabled) {
            return response()->json(['message' => '2FA is already enabled.'], 422);
        }

        $secret = TotpService::generateSecret();

        // Store unconfirmed secret — will only become active once `enable` is called
        $user->update(['two_factor_secret' => encrypt($secret)]);

        return response()->json([
            'data' => [
                'secret' => $secret,
                'uri'    => TotpService::provisioningUri($secret, $user->email),
            ],
        ]);
    }

    /**
     * Confirm setup by verifying the first TOTP code, then enable 2FA.
     */
    public function enable(Request $request)
    {
        $request->validate(['code' => ['required', 'string', 'digits:6']]);

        $user = $request->user();

        if (! $user->two_factor_secret) {
            return response()->json([
                'message' => 'Run setup first.',
                'error'   => 'SETUP_REQUIRED',
            ], 422);
        }

        if (! TotpService::verify(decrypt($user->two_factor_secret), $request->code)) {
            return response()->json([
                'message' => 'Invalid code. Check your authenticator app and try again.',
                'error'   => 'INVALID_CODE',
            ], 422);
        }

        $user->update(['two_factor_enabled' => true]);

        ActivityLog::record($request, '2fa_enabled', 'user', $user->id, ['email' => $user->email]);

        return response()->json(['message' => 'Two-factor authentication has been enabled.']);
    }

    /**
     * Disable 2FA — requires current password + a valid TOTP code.
     */
    public function disable(Request $request)
    {
        $request->validate([
            'code'     => ['required', 'string', 'digits:6'],
            'password' => ['required', 'string'],
        ]);

        $user = $request->user();

        if (! $user->two_factor_enabled) {
            return response()->json(['message' => '2FA is not enabled.'], 422);
        }

        if (! Hash::check($request->password, $user->password)) {
            return response()->json([
                'message' => 'Incorrect password.',
                'error'   => 'INVALID_PASSWORD',
            ], 422);
        }

        if (! TotpService::verify(decrypt($user->two_factor_secret), $request->code)) {
            return response()->json([
                'message' => 'Invalid code.',
                'error'   => 'INVALID_CODE',
            ], 422);
        }

        $user->update([
            'two_factor_enabled' => false,
            'two_factor_secret'  => null,
        ]);

        ActivityLog::record($request, '2fa_disabled', 'user', $user->id, ['email' => $user->email]);

        return response()->json(['message' => 'Two-factor authentication has been disabled.']);
    }

    /**
     * Second-step login: verify TOTP code when user holds a 2fa_pending token.
     * On success, swaps the pending token for a real auth token.
     */
    public function verify(Request $request)
    {
        $request->validate(['code' => ['required', 'string', 'digits:6']]);

        $user         = $request->user();
        $currentToken = $user->currentAccessToken();

        if (! $currentToken || $currentToken->name !== '2fa_pending') {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        if (! $user->two_factor_enabled || ! $user->two_factor_secret) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        if (! TotpService::verify(decrypt($user->two_factor_secret), $request->code)) {
            return response()->json([
                'message' => 'Invalid or expired code. Please try again.',
                'error'   => 'INVALID_CODE',
            ], 422);
        }

        // Revoke all tokens (including pending) and issue a real one
        $user->tokens()->delete();
        $user->update(['last_login' => now()]);
        $token = $user->createToken('auth_token')->plainTextToken;

        $user->load('role', 'company');
        $permissions = $user->getPermissions();

        ActivityLog::record($request, 'login_2fa', 'user', $user->id, ['email' => $user->email]);

        return response()->json([
            'data' => [
                'token'      => $token,
                'token_type' => 'Bearer',
                'user'       => $this->formatUser($user, $permissions),
            ],
        ]);
    }

    private function formatUser($user, array $permissions): array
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
            'role_id'        => $user->role_id,
            'role_name'      => optional($user->role)->name,
            'role_level'     => $user->role_level,
            'is_super_admin' => $user->is_super_admin,
            'last_login'     => $user->last_login,
            'two_factor_enabled' => $user->two_factor_enabled,
            'permissions'    => $permissions,
        ];
    }
}
