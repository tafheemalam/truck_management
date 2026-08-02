<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Welcome to Cargo Booking</title>
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; margin: 0; padding: 0; background: #f5f5f5; }
        .container { max-width: 600px; margin: 30px auto; background: #fff; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .header { background: #1a56db; padding: 30px; text-align: center; }
        .header h1 { color: #fff; margin: 0; font-size: 24px; }
        .body { padding: 30px; }
        .credentials { background: #f0f4ff; border: 1px solid #c3d0f7; border-radius: 6px; padding: 20px; margin: 20px 0; }
        .credentials p { margin: 6px 0; }
        .credentials strong { display: inline-block; width: 130px; }
        .btn { display: inline-block; background: #1a56db; color: #fff; padding: 12px 28px; border-radius: 6px; text-decoration: none; font-weight: bold; margin-top: 16px; }
        .footer { background: #f9f9f9; padding: 16px 30px; text-align: center; font-size: 12px; color: #888; border-top: 1px solid #eee; }
        .warning { color: #d63031; font-size: 13px; margin-top: 12px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Cargo Booking</h1>
        </div>
        <div class="body">
            <p>Hello {{ $contactName }},</p>

            <p>
                Great news! Your company <strong>{{ $companyName }}</strong> has been approved on Cargo Booking.
                @if($accountType === 'trial')
                    Your account has been set up as a <strong>free trial</strong>.
                @else
                    Your account is now <strong>active</strong>.
                @endif
            </p>

            <p>Here are your login details:</p>

            <div class="credentials">
                <p><strong>Login URL:</strong> <a href="{{ $loginUrl }}">{{ $loginUrl }}</a></p>
                <p><strong>Email:</strong> {{ $loginEmail }}</p>
                @if($usedOwnPassword)
                    <p><strong>Password:</strong> Use the password you set when submitting your request.</p>
                @else
                    <p><strong>Temp Password:</strong> {{ $tempPassword }}</p>
                @endif
            </div>

            @if(!$usedOwnPassword)
            <p class="warning">⚠ Please log in and change your password immediately.</p>
            @endif

            <a href="{{ $loginUrl }}" class="btn">Log In to Cargo Booking</a>

            <p style="margin-top: 24px;">
                If you have any questions, please contact our support team.
            </p>

            <p>Welcome aboard!<br>The Cargo Booking Team</p>
        </div>
        <div class="footer">
            &copy; {{ date('Y') }} Cargo Booking. All rights reserved.
        </div>
    </div>
</body>
</html>
