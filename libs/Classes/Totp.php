<?php

/**
 * Time-based one-time passwords (RFC 6238) for authenticator apps: 30-second
 * steps, six digits, HMAC-SHA1, which is what every common app expects.
 */
class Totp
{
    const STEP_SECONDS = 30;

    const DIGITS = 6;

    const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function new_secret(): string
    {
        $bytes = random_bytes(20);
        $bits = '';

        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        $secret = '';

        foreach (str_split($bits, 5) as $chunk) {
            $secret .= self::ALPHABET[bindec(str_pad($chunk, 5, '0', STR_PAD_RIGHT))];
        }

        return $secret;
    }

    public static function uri(string $secret, string $account, string $issuer): string
    {
        return 'otpauth://totp/'.rawurlencode($issuer.':'.$account)
            .'?secret='.$secret
            .'&issuer='.rawurlencode($issuer)
            .'&algorithm=SHA1&digits='.self::DIGITS.'&period='.self::STEP_SECONDS;
    }

    /**
     * The time step the code matches, or null. One step either side is
     * accepted for clock drift; a step at or before $last_step is refused so
     * a code cannot be used twice.
     */
    public static function matching_step(string $secret, string $code, ?int $last_step): ?int
    {
        $code = preg_replace('/\D/', '', $code);

        if (strlen($code) !== self::DIGITS) {
            return null;
        }

        $key = self::decode($secret);

        if ($key === '') {
            return null;
        }

        $now = (int) floor(time() / self::STEP_SECONDS);

        for ($offset = -1; $offset <= 1; $offset++) {
            $step = $now + $offset;

            if ($last_step !== null && $step <= $last_step) {
                continue;
            }

            if (hash_equals(self::code_at($key, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    private static function code_at(string $key, int $step): string
    {
        $hash = hash_hmac('sha1', pack('N2', 0, $step), $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $value = ((ord($hash[$offset]) & 0x7F) << 24)
            | (ord($hash[$offset + 1]) << 16)
            | (ord($hash[$offset + 2]) << 8)
            | ord($hash[$offset + 3]);

        return str_pad((string) ($value % (10 ** self::DIGITS)), self::DIGITS, '0', STR_PAD_LEFT);
    }

    private static function decode(string $secret): string
    {
        $secret = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $secret));
        $bits = '';

        foreach (str_split($secret) as $char) {
            $bits .= str_pad(decbin(strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        }

        $key = '';

        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $key .= chr(bindec($byte));
            }
        }

        return $key;
    }
}
