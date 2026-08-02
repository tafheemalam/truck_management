<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Your Password</title>
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; margin: 0; padding: 0; background: #f5f5f5; }
        .container { max-width: 600px; margin: 30px auto; background: #fff; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .header { background: #1a56db; padding: 30px; text-align: center; }
        .header h1 { color: #fff; margin: 0; font-size: 24px; }
        .body { padding: 30px; }
        .btn-wrap { text-align: center; margin: 28px 0; }
        .btn { display: inline-block; background: #1a56db; color: #fff; padding: 14px 32px; border-radius: 6px; text-decoration: none; font-weight: bold; font-size: 16px; }
        .notice { background: #fff8e1; border: 1px solid #ffe082; border-radius: 6px; padding: 14px 18px; margin: 20px 0; font-size: 13px; color: #7a6000; }
        .url-fallback { word-break: break-all; font-size: 12px; color: #666; background: #f5f5f5; padding: 10px 14px; border-radius: 4px; margin-top: 8px; }
        .footer { background: #f9f9f9; padding: 16px 30px; text-align: center; font-size: 12px; color: #888; border-top: 1px solid #eee; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Cargo Booking</h1>
        </div>
        <div class="body">
            <p>Hello {{ $user->full_name }},</p>

            <p>We received a request to reset the password for your Cargo Booking account. Click the button below to set a new password.</p>

            <div class="btn-wrap">
                <a href="{{ $resetUrl }}" class="btn">Reset My Password</a>
            </div>

            <div class="notice">
                ⏱ This link expires in <strong>{{ $expiry }} minutes</strong>. If you didn't request a password reset, you can safely ignore this email — your password won't change.
            </div>

            <p>If the button doesn't work, copy and paste this URL into your browser:</p>
            <div class="url-fallback">{{ $resetUrl }}</div>

            <p style="margin-top: 24px;">
                The Cargo Booking Team
            </p>
        </div>
        <div class="footer">
            &copy; {{ date('Y') }} Cargo Booking. All rights reserved.
        </div>
    </div>
</body>
</html>
