<?php

namespace App\Services\Encryption;

/**
 * Resolves the upload size PHP will really accept.
 *
 * PHP silently discards uploads above its own ini limits, so the application
 * setting alone would advertise a size that the server then rejects.
 */
final class UploadLimit
{
    /**
     * Room for the header, padding and authentication tag (172 bytes at most), so that a file
     * accepted for encryption can always be uploaded again for decryption.
     */
    private const int CONTAINER_OVERHEAD_KB = 1;

    /**
     * Convert a PHP shorthand byte string (e.g. "2M", "512K", "1G") into bytes.
     */
    public static function parsePhpSize(string $size): int
    {
        $trimmed = trim($size);

        if ($trimmed === '' || $trimmed === '-1') {
            return 0;
        }

        $unit = strtolower(substr($trimmed, -1));
        $value = (float) $trimmed;

        return match ($unit) {
            'g' => (int) ($value * 1024 * 1024 * 1024),
            'm' => (int) ($value * 1024 * 1024),
            'k' => (int) ($value * 1024),
            default => (int) $value,
        };
    }

    /**
     * Largest file accepted for encryption, in kilobytes, across app and PHP limits.
     */
    public static function effectiveMaxKb(int $appMaxKb): int
    {
        $limits = [max(1, $appMaxKb)];

        foreach (['upload_max_filesize', 'post_max_size'] as $directive) {
            $bytes = self::parsePhpSize((string) ini_get($directive));

            if ($bytes > 0) {
                $limits[] = max(1, intdiv($bytes, 1024) - self::CONTAINER_OVERHEAD_KB);
            }
        }

        return min($limits);
    }

    /**
     * Largest encrypted file accepted for decryption, in kilobytes.
     */
    public static function effectiveMaxEncryptedKb(int $appMaxKb): int
    {
        return self::effectiveMaxKb($appMaxKb) + self::CONTAINER_OVERHEAD_KB;
    }
}
