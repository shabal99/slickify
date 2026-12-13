<?php
declare(strict_types=1);

/**
 * Encryption at rest for stories, comments, protected details, recordings and photos.
 * AES-256-GCM with a key that lives only in config.php (never in the database or its backups).
 *
 * Text values are stored as "enc:v1:<base64(nonce | tag | ciphertext)>" and decrypted automatically
 * when read through one()/all(). Files start with the bytes "SLKENC1".
 */
final class Crypto
{
    public const PREFIX = 'enc:v1:';
    private const FILE_MAGIC = "SLKENC1";
    private const CIPHER = 'aes-256-gcm';

    public static function enabled(): bool
    {
        return self::rawKey() !== null;
    }

    private static function rawKey(): ?string
    {
        static $key = false;
        if ($key === false) {
            $b64 = (string) config('encryption_key', '');
            $raw = $b64 !== '' ? base64_decode($b64, true) : false;
            $key = ($raw !== false && strlen($raw) === 32) ? $raw : null;
        }
        return $key;
    }

    private static function key(): string
    {
        $k = self::rawKey();
        if ($k === null) {
            throw new RuntimeException('No encryption_key in config.php. Run php bin/configure.php to create one.');
        }
        return $k;
    }

    public static function newKey(): string
    {
        return base64_encode(random_bytes(32));
    }

    private static function seal(string $plain): string
    {
        $nonce = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, self::CIPHER, self::key(), OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if ($cipher === false) {
            throw new RuntimeException('Encryption failed');
        }
        return $nonce . $tag . $cipher;
    }

    private static function open(string $blob): ?string
    {
        if (strlen($blob) < 28) {
            return null;
        }
        $plain = openssl_decrypt(substr($blob, 28), self::CIPHER, self::key(), OPENSSL_RAW_DATA, substr($blob, 0, 12), substr($blob, 12, 16));
        return $plain === false ? null : $plain;
    }

    /** Encrypt a text value for storage. Null, empty and already-encrypted values pass through. */
    public static function enc(?string $plain): ?string
    {
        if ($plain === null || $plain === '' || str_starts_with($plain, self::PREFIX) || !self::enabled()) {
            return $plain;
        }
        return self::PREFIX . base64_encode(self::seal($plain));
    }

    public static function dec(?string $value): ?string
    {
        if ($value === null || !str_starts_with($value, self::PREFIX)) {
            return $value;
        }
        $plain = self::open((string) base64_decode(substr($value, strlen(self::PREFIX)), true));
        if ($plain === null) {
            log_line('crypto', 'could not decrypt a value (wrong key?)');
            return '[This text could not be unlocked]';
        }
        return $plain;
    }

    public static function encBytes(string $bytes): string
    {
        return self::enabled() ? self::FILE_MAGIC . self::seal($bytes) : $bytes;
    }

    public static function decBytes(string $bytes): string
    {
        if (!str_starts_with($bytes, self::FILE_MAGIC)) {
            return $bytes;
        }
        $plain = self::open(substr($bytes, strlen(self::FILE_MAGIC)));
        if ($plain === null) {
            throw new RuntimeException('Could not decrypt file (wrong key?)');
        }
        return $plain;
    }

    public static function isEncryptedFile(string $path): bool
    {
        $h = @fopen($path, 'rb');
        if (!$h) {
            return false;
        }
        $head = (string) fread($h, strlen(self::FILE_MAGIC));
        fclose($h);
        return $head === self::FILE_MAGIC;
    }
}
