<?php
/**
 * Authenticated encryption for training secrets such as directory tokens.
 * The key is app.ini [global] training_encryption_key: 32 random bytes,
 * base64 encoded. Without it nothing is encrypted or stored and callers
 * report that directory connections are not configured.
 */
class TrainingCrypto
{
    const CIPHER = 'aes-256-gcm';

    const PREFIX = 'v1:';

    public static function configured(): bool
    {
        return self::key() !== '';
    }

    public static function encrypt(string $plain): string
    {
        $key = self::key();

        if ($key === '') {
            throw new RuntimeException('Training encryption key is not configured.');
        }

        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag);

        if ($cipher === false) {
            throw new RuntimeException('Encryption failed.');
        }

        return self::PREFIX.base64_encode($iv.$tag.$cipher);
    }

    public static function decrypt(string $stored): string
    {
        $key = self::key();

        if ($key === '' || strpos($stored, self::PREFIX) !== 0) {
            throw new RuntimeException('Cannot decrypt this value.');
        }

        $raw = base64_decode(substr($stored, strlen(self::PREFIX)), true);

        if ($raw === false || strlen($raw) < 29) {
            throw new RuntimeException('Cannot decrypt this value.');
        }

        $plain = openssl_decrypt(substr($raw, 28), self::CIPHER, $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));

        if ($plain === false) {
            throw new RuntimeException('Cannot decrypt this value.');
        }

        return $plain;
    }

    private static function key(): string
    {
        $config = Main::get_config();
        $encoded = (string) ($config['global']['training_encryption_key'] ?? '');

        if ($encoded === '') {
            return '';
        }

        $key = base64_decode($encoded, true);

        if ($key === false || strlen($key) !== 32) {
            return '';
        }

        return $key;
    }
}
