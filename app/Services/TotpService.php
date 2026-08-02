<?php

namespace App\Services;

class TotpService
{
    private const DIGITS   = 6;
    private const INTERVAL = 30;
    private const WINDOW   = 1; // Accept codes 1 interval before/after current

    public static function generateSecret(int $bytes = 20): string
    {
        return self::base32Encode(random_bytes($bytes));
    }

    public static function verify(string $secret, string $code): bool
    {
        $raw  = self::base32Decode($secret);
        $slot = (int) floor(time() / self::INTERVAL);

        for ($i = -self::WINDOW; $i <= self::WINDOW; $i++) {
            if (self::hotp($raw, $slot + $i) === $code) {
                return true;
            }
        }

        return false;
    }

    public static function provisioningUri(string $secret, string $email, string $issuer = 'Cargo Booking'): string
    {
        return sprintf(
            'otpauth://totp/%s:%s?secret=%s&issuer=%s&digits=%d&period=%d',
            rawurlencode($issuer),
            rawurlencode($email),
            $secret,
            rawurlencode($issuer),
            self::DIGITS,
            self::INTERVAL,
        );
    }

    // ── Internal ────────────────────────────────────────────────────────────

    private static function hotp(string $rawSecret, int $counter): string
    {
        $msg  = pack('J', $counter);
        $hmac = hash_hmac('sha1', $msg, $rawSecret, true);

        $offset = ord($hmac[19]) & 0x0F;
        $code   = (
            ((ord($hmac[$offset])     & 0x7F) << 24) |
            ((ord($hmac[$offset + 1]) & 0xFF) << 16) |
            ((ord($hmac[$offset + 2]) & 0xFF) <<  8) |
            ( ord($hmac[$offset + 3]) & 0xFF)
        ) % (10 ** self::DIGITS);

        return str_pad((string) $code, self::DIGITS, '0', STR_PAD_LEFT);
    }

    private static function base32Encode(string $data): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $result   = '';
        $buffer   = 0;
        $bits     = 0;

        foreach (str_split($data) as $byte) {
            $buffer = ($buffer << 8) | ord($byte);
            $bits  += 8;
            while ($bits >= 5) {
                $bits   -= 5;
                $result .= $alphabet[($buffer >> $bits) & 31];
            }
        }

        if ($bits > 0) {
            $result .= $alphabet[($buffer << (5 - $bits)) & 31];
        }

        return $result;
    }

    private static function base32Decode(string $data): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $map      = array_flip(str_split($alphabet));
        $data     = strtoupper(rtrim($data, '='));

        $result = '';
        $buffer = 0;
        $bits   = 0;

        foreach (str_split($data) as $char) {
            if (! isset($map[$char])) continue;
            $buffer = ($buffer << 5) | $map[$char];
            $bits  += 5;
            if ($bits >= 8) {
                $bits   -= 8;
                $result .= chr(($buffer >> $bits) & 0xFF);
            }
        }

        return $result;
    }
}
