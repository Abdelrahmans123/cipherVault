<?php

namespace App\Services\Encryption;

/**
 * Converts the encrypted container's binary header to and from an EncryptedFileHeader.
 *
 * Binary layout (Version 1):
 *   [5B] Magic "SLENC"
 *   [1B] Format version (0x01)
 *   [1B] Cipher ID (0x01 = AES-256-CBC + HMAC-SHA256)
 *   [4B] PBKDF2 iteration count (unsigned 32-bit big-endian)
 *   [32B] Random salt
 *   [16B] Random IV
 *   [1B] Original extension length N (0..64)
 *   [NB] Original extension (lowercase, no leading dot)
 */
final readonly class HeaderCodec
{
    public const int SALT_LENGTH = 32;

    public const int IV_LENGTH = 16;

    /** Everything before the variable-length extension. */
    private const int FIXED_LENGTH = 60;

    /** Reading this many bytes always covers a complete header. */
    public const int MAX_LENGTH = self::FIXED_LENGTH + EncryptedFileHeader::MAX_EXTENSION_LENGTH;

    private const string MAGIC = 'SLENC';

    private const int FORMAT_VERSION = 1;

    private const int CIPHER_ID_AES_256_CBC_HMAC_SHA256 = 1;

    private const string UNPACK_FORMAT = 'a5magic/Cversion/CcipherId/Niterations/a32salt/a16iv/CextensionLength';

    /**
     * The iteration bounds stop a crafted file from requesting a weak or an extremely slow derivation.
     */
    public function __construct(
        private int $minIterations,
        private int $maxIterations,
    ) {}

    public function encode(int $iterations, string $salt, string $iv, string $extension): string
    {
        return self::MAGIC
            .pack('CCN', self::FORMAT_VERSION, self::CIPHER_ID_AES_256_CBC_HMAC_SHA256, $iterations)
            .$salt
            .$iv
            .chr(strlen($extension))
            .$extension;
    }

    /**
     * Parse the leading bytes of a file, or return null when they are not a supported header.
     */
    public function decode(string $bytes): ?EncryptedFileHeader
    {
        if (strlen($bytes) < self::FIXED_LENGTH || ! str_starts_with($bytes, self::MAGIC)) {
            return null;
        }

        $fields = unpack(self::UNPACK_FORMAT, $bytes);
        $headerLength = self::FIXED_LENGTH + $fields['extensionLength'];

        if ($fields['version'] !== self::FORMAT_VERSION
            || $fields['cipherId'] !== self::CIPHER_ID_AES_256_CBC_HMAC_SHA256
            || $fields['iterations'] < $this->minIterations
            || $fields['iterations'] > $this->maxIterations
            || $fields['extensionLength'] > EncryptedFileHeader::MAX_EXTENSION_LENGTH
            || strlen($bytes) < $headerLength) {
            return null;
        }

        return new EncryptedFileHeader(
            version: $fields['version'],
            cipherId: $fields['cipherId'],
            cipher: OpenSslFileEncryptor::CIPHER,
            iterations: $fields['iterations'],
            salt: $fields['salt'],
            iv: $fields['iv'],
            extension: EncryptedFileHeader::normalizeExtension(substr($bytes, self::FIXED_LENGTH, $fields['extensionLength'])),
            headerLength: $headerLength,
        );
    }
}
