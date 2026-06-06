<?php
require_once __DIR__ . '/functions.php';

// ── Public API ────────────────────────────────────────────────

function sendEmail(string $toEmail, string $toName, string $subject, string $htmlBody): bool
{
    _logEmail($toEmail, $toName, $subject, $htmlBody);

    return match (MAIL_DRIVER) {
        'smtp' => _smtpSend($toEmail, $toName, $subject, $htmlBody),
        'mail' => _phpMailSend($toEmail, $toName, $subject, $htmlBody),
        default => true, // 'log' mode: already logged above
    };
}

// ── Email templates ───────────────────────────────────────────

function emailApprovalTrial(array $signup, string $tmpPassword, string $trialEnd): string
{
    $login = APP_URL . '/login.php';
    return _emailWrap('Your Trial Account is Ready! 🎉', "
        <p>Hi <strong>" . e($signup['contact_name']) . "</strong>,</p>
        <p>Great news! Your subscription request for <strong>" . e($signup['company_name']) . "</strong>
           has been <span style='color:#198754;font-weight:bold'>approved</span>.</p>
        <p>Your <strong>" . TRIAL_DAYS . "-day free trial</strong> is now active.</p>
        <div style='background:#f8f9fa;border-radius:8px;padding:16px;margin:16px 0'>
          <p style='margin:0 0 8px'><strong>Login Details:</strong></p>
          <p style='margin:4px 0'>🌐 <a href='$login'>$login</a></p>
          <p style='margin:4px 0'>📧 Email: <strong>" . e($signup['email']) . "</strong></p>
          <p style='margin:4px 0'>🔑 Temp Password: <strong>" . e($tmpPassword) . "</strong></p>
          <p style='margin:4px 0'>⏰ Trial ends: <strong>" . e($trialEnd) . "</strong></p>
        </div>
        <p style='color:#dc3545;font-size:13px'>
          ⚠️ Please change your password after first login.
        </p>
        <p>Need help? Reply to this email anytime.</p>
    ");
}

function emailApprovalActive(array $signup, string $tmpPassword): string
{
    $login = APP_URL . '/login.php';
    return _emailWrap('Your Account is Active! 🎉', "
        <p>Hi <strong>" . e($signup['contact_name']) . "</strong>,</p>
        <p>Your subscription request for <strong>" . e($signup['company_name']) . "</strong>
           has been <span style='color:#198754;font-weight:bold'>approved</span>.
           Your account is now fully active.</p>
        <div style='background:#f8f9fa;border-radius:8px;padding:16px;margin:16px 0'>
          <p style='margin:0 0 8px'><strong>Login Details:</strong></p>
          <p style='margin:4px 0'>🌐 <a href='$login'>$login</a></p>
          <p style='margin:4px 0'>📧 Email: <strong>" . e($signup['email']) . "</strong></p>
          <p style='margin:4px 0'>🔑 Temp Password: <strong>" . e($tmpPassword) . "</strong></p>
        </div>
        <p style='color:#dc3545;font-size:13px'>
          ⚠️ Please change your password after first login.
        </p>
        <p>Need help? Reply to this email anytime.</p>
    ");
}

function emailRejection(array $signup, string $reason = ''): string
{
    return _emailWrap('Application Status Update', "
        <p>Hi <strong>" . e($signup['contact_name']) . "</strong>,</p>
        <p>Thank you for your interest in <strong>" . APP_NAME . "</strong>.</p>
        <p>After review, we are unable to approve the request for
           <strong>" . e($signup['company_name']) . "</strong> at this time.</p>
        " . ($reason ? "<div style='background:#fff3cd;border-radius:8px;padding:12px;margin:12px 0'>
          <strong>Reason:</strong> " . e($reason) . "
        </div>" : '') . "
        <p>If you believe this is an error or would like to discuss further,
           please reply to this email.</p>
        <p>Thank you for your understanding.</p>
    ");
}

// ── Internal helpers ──────────────────────────────────────────

function _emailWrap(string $heading, string $content): string
{
    return "<!DOCTYPE html><html><head><meta charset='UTF-8'></head>
    <body style='font-family:Segoe UI,Arial,sans-serif;background:#f1f5f9;margin:0;padding:20px'>
    <div style='max-width:560px;margin:0 auto;background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 2px 12px rgba(0,0,0,.1)'>
      <div style='background:#1a3c5e;padding:24px 32px'>
        <h2 style='color:#fff;margin:0;font-size:20px'>🚛 " . APP_NAME . "</h2>
      </div>
      <div style='padding:28px 32px'>
        <h3 style='margin-top:0;color:#1a3c5e'>" . $heading . "</h3>
        " . $content . "
      </div>
      <div style='background:#f8f9fa;padding:16px 32px;text-align:center;font-size:12px;color:#6c757d'>
        " . APP_NAME . " · <a href='" . APP_URL . "' style='color:#1a3c5e'>" . APP_URL . "</a>
      </div>
    </div></body></html>";
}

function _logEmail(string $to, string $name, string $subject, string $body): void
{
    $dir = dirname(__DIR__) . '/storage';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $line = sprintf(
        "[%s] TO: %s <%s> | SUBJECT: %s\n%s\n%s\n",
        date('Y-m-d H:i:s'), $name, $to, $subject,
        strip_tags($body),
        str_repeat('-', 60)
    );
    @file_put_contents($dir . '/emails.log', $line, FILE_APPEND);
}

function _phpMailSend(string $to, string $name, string $subject, string $html): bool
{
    $headers  = "MIME-Version: 1.0\r\n";
    $headers .= "Content-type: text/html; charset=UTF-8\r\n";
    $headers .= "From: " . MAIL_FROM_NAME . " <" . MAIL_FROM_EMAIL . ">\r\n";
    $headers .= "Reply-To: " . MAIL_FROM_EMAIL . "\r\n";
    return @mail("$name <$to>", $subject, $html, $headers);
}

function _smtpSend(string $toEmail, string $toName, string $subject, string $html): bool
{
    $host = MAIL_SMTP_HOST;
    $port = (int)MAIL_SMTP_PORT;
    $enc  = MAIL_SMTP_ENC;

    $addr = ($enc === 'ssl') ? "ssl://$host" : $host;
    $sock = @fsockopen($addr, $port, $errno, $errstr, 10);
    if (!$sock) return false;

    $r = fn(string $cmd): string => (fwrite($sock, "$cmd\r\n") && ($l = fread($sock, 2048))) ? $l : '';

    fread($sock, 2048); // server greeting

    if ($enc === 'tls') {
        $r("EHLO localhost");
        $r("STARTTLS");
        if (!stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            fclose($sock); return false;
        }
    }

    $r("EHLO localhost");
    $r("AUTH LOGIN");
    $r(base64_encode(MAIL_SMTP_USER));
    $r(base64_encode(MAIL_SMTP_PASS));
    $r("MAIL FROM:<" . MAIL_FROM_EMAIL . ">");
    $r("RCPT TO:<$toEmail>");
    $r("DATA");

    $boundary = md5(uniqid());
    $msg  = "From: " . MAIL_FROM_NAME . " <" . MAIL_FROM_EMAIL . ">\r\n";
    $msg .= "To: $toName <$toEmail>\r\n";
    $msg .= "Subject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\n";
    $msg .= "MIME-Version: 1.0\r\n";
    $msg .= "Content-Type: text/html; charset=UTF-8\r\n";
    $msg .= "Content-Transfer-Encoding: base64\r\n";
    $msg .= "\r\n";
    $msg .= chunk_split(base64_encode($html)) . "\r\n";
    $msg .= ".";

    $resp = $r($msg);
    $r("QUIT");
    fclose($sock);

    return str_starts_with(trim($resp), '2');
}
