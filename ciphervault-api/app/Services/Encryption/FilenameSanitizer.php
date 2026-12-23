<?php

namespace App\Services\Encryption;

/**
 * Sanitizes user-supplied output filenames and derives sensible defaults.
 *
 * Prevents path traversal, control-character/CRLF header injection, reserved
 * filesystem names, and overly long filenames across platforms.
 */
final class FilenameSanitizer
{
    /**
     * Counted in bytes because file systems allow 255 of them, and one Arabic letter takes two.
     * The remainder leaves room for suffixes browsers add, such as " (1)".
     */
    private const int MAX_FILENAME_BYTES = 240;

    /**
     * Produce a safe single-segment filename for download headers and file pickers.
     */
    public static function sanitize(?string $rawName, string $fallback): string
    {
        $candidate = str_replace('\\', '/', trim((string) $rawName));
        $candidate = basename($candidate);

        // Strip ASCII control characters, null bytes, quotes, and OS-reserved filename chars.
        $candidate = (string) preg_replace('/[\x00-\x1F\x7F<>:"\/\\\\|?*]+/', '_', $candidate);
        $candidate = trim($candidate, " .\t\n\r\0\x0B");

        if ($candidate === '' || $candidate === '.' || $candidate === '..') {
            return $fallback;
        }

        if (strlen($candidate) > self::MAX_FILENAME_BYTES) {
            $extension = pathinfo($candidate, PATHINFO_EXTENSION);
            $suffix = $extension !== '' && strlen($extension) <= 16 ? '.'.$extension : '';
            $base = substr($candidate, 0, strlen($candidate) - strlen($suffix));
            $candidate = mb_strcut($base, 0, self::MAX_FILENAME_BYTES - strlen($suffix), 'UTF-8').$suffix;
        }

        return $candidate;
    }

    /**
     * Derive a sensible default output filename based on the active operation.
     */
    public static function defaultOutputName(
        string $originalName,
        string $operation,
        string $encryptedExtension = 'enc',
        string $restoredExtension = '',
    ): string {
        $safeOriginal = self::sanitize($originalName, 'file');

        if ($operation === 'encrypt') {
            return self::sanitize($safeOriginal.'.'.$encryptedExtension, 'encrypted.'.$encryptedExtension);
        }

        $suffix = '.'.ltrim(strtolower($encryptedExtension), '.');

        if (str_ends_with(strtolower($safeOriginal), $suffix)) {
            $stripped = substr($safeOriginal, 0, -strlen($suffix));

            if ($stripped !== '') {
                $hasExtension = pathinfo($stripped, PATHINFO_EXTENSION) !== '';

                if (! $hasExtension && $restoredExtension !== '') {
                    return self::sanitize($stripped.'.'.$restoredExtension, 'decrypted.'.$restoredExtension);
                }

                return self::sanitize($stripped, 'decrypted');
            }
        }

        $base = pathinfo($safeOriginal, PATHINFO_FILENAME) ?: 'decrypted';

        return self::sanitize(
            $restoredExtension !== '' ? $base.'.'.$restoredExtension : $base.'.dec',
            'decrypted',
        );
    }
}
