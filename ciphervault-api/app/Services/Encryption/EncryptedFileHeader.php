<?php

namespace App\Services\Encryption;

/**
 * Immutable representation of an encrypted container's binary header.
 */
final readonly class EncryptedFileHeader
{
    /** Longest extension the one-byte length field is allowed to describe. */
    public const int MAX_EXTENSION_LENGTH = 64;

    public function __construct(
        public int $version,
        public int $cipherId,
        public string $cipher,
        public int $iterations,
        public string $salt,
        public string $iv,
        public string $extension,
        public int $headerLength,
    ) {}

    /**
     * Normalize a file extension to the form stored in the container header.
     */
    public static function normalizeExtension(string $extension): string
    {
        $clean = strtolower(ltrim(trim($extension), '.'));
        $clean = (string) preg_replace('/[^a-z0-9._-]+/', '', $clean);

        return substr($clean, 0, self::MAX_EXTENSION_LENGTH);
    }

    /**
     * Expose non-sensitive metadata safe for sending to the client UI.
     *
     * @return array{version: int, cipher: string, iterations: int, extension: string}
     */
    public function toPublicArray(): array
    {
        return [
            'version' => $this->version,
            'cipher' => strtoupper($this->cipher).' + HMAC-SHA256',
            'iterations' => $this->iterations,
            'extension' => $this->extension,
        ];
    }
}
