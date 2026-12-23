<?php

namespace App\Services\Encryption;

use App\Contracts\FileEncryptorInterface;
use App\Exceptions\EncryptionException;
use Throwable;

/**
 * Streaming AES-256-CBC file encryptor authenticated with HMAC-SHA256.
 *
 * Security design (Encrypt-then-MAC):
 * - Fresh 256-bit random salt and 128-bit random IV per file via CSPRNG (random_bytes).
 * - PBKDF2-HMAC-SHA256 (OpenSSL's implementation) stretches user passphrases into a 256-bit master key.
 * - HKDF-SHA256 (RFC 5869) derives independent encryption and MAC subkeys so keys
 *   are never reused across primitives.
 * - HMAC-SHA256 covers the full header and ciphertext. Decryption verifies the tag
 *   with constant-time hash_equals() BEFORE emitting a single byte of plaintext,
 *   mitigating tampering and CBC padding-oracle attacks.
 *
 * Container layout:
 *   [..] Header, see HeaderCodec
 *   [..] AES-256-CBC ciphertext with PKCS#7 padding on the final block
 *   [32B] Raw HMAC-SHA256 authentication tag over (header || ciphertext)
 *
 * Performance & memory design:
 * - Processes files in fixed chunk sizes (default 1 MiB, multiple of 16-byte AES block)
 *   using CBC IV chaining, keeping peak memory usage constant O(1) even for large files.
 */
final class OpenSslFileEncryptor implements FileEncryptorInterface
{
    public const string CIPHER = 'aes-256-cbc';

    private const int AES_BLOCK_SIZE = 16;

    private const int KEY_LENGTH = 32;

    private const int TAG_LENGTH = 32;

    private const string HKDF_INFO_ENCRYPTION = 'slenc-v1-aes256cbc-enc';

    private const string HKDF_INFO_AUTHENTICATION = 'slenc-v1-hmacsha256-mac';

    private readonly HeaderCodec $headerCodec;

    public function __construct(
        private readonly int $iterations = 600_000,
        private readonly int $chunkSize = 1024 * 1024,
        private readonly int $minIterations = 10_000,
        private readonly int $maxIterations = 2_000_000,
    ) {
        if (! in_array(self::CIPHER, openssl_get_cipher_methods(), true)) {
            throw EncryptionException::invalidConfiguration('The OpenSSL aes-256-cbc cipher is not available.');
        }

        if ($this->chunkSize <= 0 || ($this->chunkSize % self::AES_BLOCK_SIZE) !== 0) {
            throw EncryptionException::invalidConfiguration('Chunk size must be a positive multiple of 16 bytes.');
        }

        if ($this->iterations < $this->minIterations || $this->iterations > $this->maxIterations) {
            throw EncryptionException::invalidConfiguration(sprintf(
                'PBKDF2 iterations must be between %d and %d.',
                $this->minIterations,
                $this->maxIterations,
            ));
        }

        $this->headerCodec = new HeaderCodec($this->minIterations, $this->maxIterations);
    }

    public function cipher(): string
    {
        return self::CIPHER;
    }

    public function encrypt(
        string $inputPath,
        string $outputPath,
        string $passphrase,
        string $originalExtension = '',
    ): OperationResult {
        $startedAt = hrtime(true);
        $this->assertReadableFile($inputPath);

        $inputSize = filesize($inputPath);
        if ($inputSize === false) {
            throw EncryptionException::ioFailure('Unable to determine the input file size.');
        }

        $extension = EncryptedFileHeader::normalizeExtension($originalExtension);
        $salt = random_bytes(HeaderCodec::SALT_LENGTH);
        $iv = random_bytes(HeaderCodec::IV_LENGTH);

        [$encKey, $macKey] = $this->deriveSubkeys($passphrase, $salt, $this->iterations);

        $in = null;
        $out = null;

        try {
            $header = $this->headerCodec->encode($this->iterations, $salt, $iv, $extension);
            $hmac = hash_init('sha256', HASH_HMAC, $macKey);

            $in = $this->openStream($inputPath, 'rb');
            $out = $this->openStream($outputPath, 'wb');

            hash_update($hmac, $header);
            $this->writeAll($out, $header);

            // Track the rolling CBC chaining vector across chunks.
            $chainingIv = $iv;
            $currentChunk = $this->readExact($in, $this->chunkSize);

            while (true) {
                $nextChunk = $this->readExact($in, $this->chunkSize);
                $isFinalChunk = ($nextChunk === '');

                // Apply PKCS#7 padding ONLY on the final chunk; intermediate chunks are
                // exact multiples of the 16-byte AES block size and chain via last ciphertext block.
                $options = $isFinalChunk
                    ? OPENSSL_RAW_DATA
                    : (OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING);

                $ciphertext = openssl_encrypt($currentChunk, self::CIPHER, $encKey, $options, $chainingIv);
                if ($ciphertext === false) {
                    throw EncryptionException::ioFailure('OpenSSL failed to encrypt the file stream.');
                }

                hash_update($hmac, $ciphertext);
                $this->writeAll($out, $ciphertext);

                if ($isFinalChunk) {
                    break;
                }

                $chainingIv = substr($ciphertext, -self::AES_BLOCK_SIZE);
                $currentChunk = $nextChunk;
            }

            $tag = hash_final($hmac, true);
            $this->writeAll($out, $tag);

            fclose($in);
            $in = null;
            fclose($out);
            $out = null;

            clearstatcache(true, $outputPath);
            $outputSize = filesize($outputPath);

            return new OperationResult(
                operation: 'encrypt',
                cipher: self::CIPHER,
                inputSize: $inputSize,
                outputSize: $outputSize === false ? 0 : $outputSize,
                extension: $extension,
                durationMs: (hrtime(true) - $startedAt) / 1_000_000,
                iterations: $this->iterations,
            );
        } catch (Throwable $exception) {
            $this->closeStream($out);
            $out = null;
            if (is_file($outputPath)) {
                @unlink($outputPath);
            }

            throw $exception instanceof EncryptionException
                ? $exception
                : EncryptionException::ioFailure('Encryption failed: '.$exception->getMessage());
        } finally {
            $this->closeStream($in);
            $this->closeStream($out);
            $this->wipeSecret($encKey);
            $this->wipeSecret($macKey);
        }
    }

    public function decrypt(
        string $inputPath,
        string $outputPath,
        string $passphrase,
    ): OperationResult {
        $startedAt = hrtime(true);
        $this->assertReadableFile($inputPath);

        $inputSize = filesize($inputPath);
        if ($inputSize === false) {
            throw EncryptionException::ioFailure('Unable to determine the encrypted file size.');
        }

        $header = $this->inspect($inputPath);
        if ($header === null) {
            throw EncryptionException::invalidFormat();
        }

        $ciphertextLength = $inputSize - $header->headerLength - self::TAG_LENGTH;
        if ($ciphertextLength < self::AES_BLOCK_SIZE || ($ciphertextLength % self::AES_BLOCK_SIZE) !== 0) {
            throw EncryptionException::invalidFormat('The encrypted file payload is incomplete or corrupted.');
        }

        [$encKey, $macKey] = $this->deriveSubkeys($passphrase, $header->salt, $header->iterations);

        $in = null;
        $out = null;

        try {
            $in = $this->openStream($inputPath, 'rb');

            // Pass 1: Verify HMAC-SHA256 over (header || ciphertext) BEFORE creating the output file.
            $authenticatedLength = $header->headerLength + $ciphertextLength;
            $hmac = hash_init('sha256', HASH_HMAC, $macKey);
            $remainingToAuth = $authenticatedLength;

            while ($remainingToAuth > 0) {
                $bytesToRead = min($this->chunkSize, $remainingToAuth);
                $chunk = $this->readExact($in, $bytesToRead);

                if (strlen($chunk) !== $bytesToRead) {
                    throw EncryptionException::invalidFormat('Unexpected end of file while verifying integrity.');
                }

                hash_update($hmac, $chunk);
                $remainingToAuth -= $bytesToRead;
            }

            $storedTag = $this->readExact($in, self::TAG_LENGTH);
            if (strlen($storedTag) !== self::TAG_LENGTH) {
                throw EncryptionException::invalidFormat('Missing authentication tag in encrypted file.');
            }

            $computedTag = hash_final($hmac, true);
            if (! hash_equals($storedTag, $computedTag)) {
                throw EncryptionException::authenticationFailed();
            }

            // Pass 2: Authenticated payload verified — stream-decrypt AES-256-CBC to output.
            if (fseek($in, $header->headerLength) !== 0) {
                throw EncryptionException::ioFailure('Unable to rewind encrypted file stream for decryption.');
            }

            $out = $this->openStream($outputPath, 'wb');
            $chainingIv = $header->iv;
            $remainingCiphertext = $ciphertextLength;

            while ($remainingCiphertext > 0) {
                $bytesToRead = min($this->chunkSize, $remainingCiphertext);
                $chunk = $this->readExact($in, $bytesToRead);

                if (strlen($chunk) !== $bytesToRead) {
                    throw EncryptionException::invalidFormat('Unexpected end of file during decryption.');
                }

                $remainingCiphertext -= $bytesToRead;
                $isFinalChunk = ($remainingCiphertext === 0);

                $nextIv = substr($chunk, -self::AES_BLOCK_SIZE);
                $options = $isFinalChunk
                    ? OPENSSL_RAW_DATA
                    : (OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING);

                $plaintext = openssl_decrypt($chunk, self::CIPHER, $encKey, $options, $chainingIv);
                if ($plaintext === false) {
                    throw EncryptionException::authenticationFailed();
                }

                $this->writeAll($out, $plaintext);
                $chainingIv = $nextIv;
            }

            fclose($in);
            $in = null;
            fclose($out);
            $out = null;

            clearstatcache(true, $outputPath);
            $outputSize = filesize($outputPath);

            return new OperationResult(
                operation: 'decrypt',
                cipher: self::CIPHER,
                inputSize: $inputSize,
                outputSize: $outputSize === false ? 0 : $outputSize,
                extension: $header->extension,
                durationMs: (hrtime(true) - $startedAt) / 1_000_000,
                iterations: $header->iterations,
            );
        } catch (Throwable $exception) {
            $this->closeStream($out);
            $out = null;
            if (is_file($outputPath)) {
                @unlink($outputPath);
            }

            throw $exception instanceof EncryptionException
                ? $exception
                : EncryptionException::ioFailure('Decryption failed: '.$exception->getMessage());
        } finally {
            $this->closeStream($in);
            $this->closeStream($out);
            $this->wipeSecret($encKey);
            $this->wipeSecret($macKey);
        }
    }

    public function inspect(string $inputPath): ?EncryptedFileHeader
    {
        if (! is_file($inputPath) || ! is_readable($inputPath)) {
            return null;
        }

        $stream = @fopen($inputPath, 'rb');
        if ($stream === false) {
            return null;
        }

        try {
            return $this->headerCodec->decode($this->readExact($stream, HeaderCodec::MAX_LENGTH));
        } finally {
            $this->closeStream($stream);
        }
    }

    /**
     * Derive separate 256-bit encryption and authentication keys using PBKDF2 + HKDF.
     *
     * @return array{0: string, 1: string}
     */
    private function deriveSubkeys(string $passphrase, string $salt, int $iterations): array
    {
        // Same output as hash_pbkdf2(), but OpenSSL's optimized SHA-256 runs measurably faster.
        $masterKey = openssl_pbkdf2($passphrase, $salt, self::KEY_LENGTH, $iterations, 'sha256');
        if ($masterKey === false) {
            throw EncryptionException::ioFailure('OpenSSL failed to derive the encryption keys.');
        }

        try {
            $encKey = hash_hkdf('sha256', $masterKey, self::KEY_LENGTH, self::HKDF_INFO_ENCRYPTION);
            $macKey = hash_hkdf('sha256', $masterKey, self::KEY_LENGTH, self::HKDF_INFO_AUTHENTICATION);

            return [$encKey, $macKey];
        } finally {
            $this->wipeSecret($masterKey);
        }
    }

    private function assertReadableFile(string $path): void
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw EncryptionException::ioFailure('The selected input file could not be read.');
        }
    }

    /**
     * @return resource
     */
    private function openStream(string $path, string $mode)
    {
        $stream = @fopen($path, $mode);
        if ($stream === false) {
            throw EncryptionException::ioFailure('Unable to open file stream for processing.');
        }

        return $stream;
    }

    /**
     * Loop around fread() so non-final chunks are never truncated by short reads.
     *
     * @param  resource  $stream
     */
    private function readExact($stream, int $length): string
    {
        $buffer = '';

        while (strlen($buffer) < $length && ! feof($stream)) {
            $chunk = fread($stream, $length - strlen($buffer));
            if ($chunk === false) {
                throw EncryptionException::ioFailure('Failed while reading from file stream.');
            }
            if ($chunk === '') {
                break;
            }
            $buffer .= $chunk;
        }

        return $buffer;
    }

    /**
     * Loop around fwrite() until the entire buffer is persisted.
     *
     * @param  resource  $stream
     */
    private function writeAll($stream, string $data): void
    {
        $total = strlen($data);
        $written = 0;

        while ($written < $total) {
            $bytes = fwrite($stream, substr($data, $written));
            if ($bytes === false || $bytes === 0) {
                throw EncryptionException::ioFailure('Failed while writing to output file stream.');
            }
            $written += $bytes;
        }
    }

    /**
     * @param  resource|null  $stream
     */
    private function closeStream($stream): void
    {
        if (is_resource($stream)) {
            fclose($stream);
        }
    }

    /**
     * Best-effort removal of key material from memory.
     *
     * This shortens how long keys stay readable but is not a guarantee: PHP may
     * hold other copies of a string that userland code cannot reach.
     */
    private function wipeSecret(string &$secret): void
    {
        if ($secret === '') {
            return;
        }

        if (function_exists('sodium_memzero')) {
            sodium_memzero($secret);
        } else {
            $secret = '';
        }
    }
}
