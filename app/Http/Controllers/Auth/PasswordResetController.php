<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class PasswordResetController extends Controller
{
    private const TOKEN_EXPIRY_MINUTES = 60;

    /**
     * Send a password reset link to the given email.
     * Always returns 200 to prevent email enumeration.
     */
    public function forgotPassword(Request $request)
    {
        $request->validate(['email' => ['required', 'email']]);

        $user = User::where('email', $request->email)->first();

        if ($user) {
            DB::table('password_reset_tokens')
                ->where('email', $request->email)
                ->delete();

            $token = Str::random(64);

            DB::table('password_reset_tokens')->insert([
                'email'      => $request->email,
                'token'      => Hash::make($token),
                'created_at' => now(),
            ]);

            $frontendUrl = rtrim(env('FRONTEND_URL', config('app.url')), '/');
            $resetUrl    = $frontendUrl . '/reset-password?token=' . $token . '&email=' . urlencode($request->email);

            Mail::send('emails.password-reset', [
                'user'     => $user,
                'resetUrl' => $resetUrl,
                'expiry'   => self::TOKEN_EXPIRY_MINUTES,
            ], function ($message) use ($user) {
                $message->to($user->email, $user->full_name)
                    ->subject('Reset Your TruckTracker Password');
            });
        }

        return response()->json([
            'message' => 'If that email address is registered, a password reset link has been sent.',
        ]);
    }

    /**
     * Reset the password using a valid token.
     */
    public function resetPassword(Request $request)
    {
        $request->validate([
            'email'    => ['required', 'email'],
            'token'    => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'regex:/[A-Z]/', 'regex:/[^A-Za-z0-9]/'],
        ]);

        $record = DB::table('password_reset_tokens')
            ->where('email', $request->email)
            ->first();

        if (! $record) {
            return response()->json([
                'message' => 'Invalid or expired password reset link.',
                'error'   => 'INVALID_TOKEN',
            ], 422);
        }

        if (Carbon::parse($record->created_at)->addMinutes(self::TOKEN_EXPIRY_MINUTES)->isPast()) {
            DB::table('password_reset_tokens')->where('email', $request->email)->delete();

            return response()->json([
                'message' => 'This reset link has expired. Please request a new one.',
                'error'   => 'TOKEN_EXPIRED',
            ], 422);
        }

        if (! Hash::check($request->token, $record->token)) {
            return response()->json([
                'message' => 'Invalid or expired password reset link.',
                'error'   => 'INVALID_TOKEN',
            ], 422);
        }

        $user = User::where('email', $request->email)->first();

        if (! $user) {
            return response()->json([
                'message' => 'Invalid or expired password reset link.',
                'error'   => 'INVALID_TOKEN',
            ], 422);
        }

        $user->update(['password' => Hash::make($request->password)]);
        $user->tokens()->delete();

        DB::table('password_reset_tokens')->where('email', $request->email)->delete();

        return response()->json([
            'message' => 'Password reset successfully. You can now sign in with your new password.',
        ]);
    }
}
