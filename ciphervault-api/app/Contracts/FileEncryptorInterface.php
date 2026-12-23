<?php

namespace App\Contracts;

use App\Exceptions\EncryptionException;
use App\Services\Encryption\EncryptedFileHeader;
use App\Services\Encryption\OperationResult;

/**
 * Contract for stream-oriented file encryption engines.
 *
 * Depending on this interface keeps controllers, CLI commands, and queued jobs
 * decoupled from OpenSSL so alternative drivers (e.g. libsodium, KMS) can be
 * swapped in through Laravel's service container.
 */
interface FileEncryptorInterface
{
    /**
     * Name of the cipher this engine uses, e.g. "aes-256-cbc".
     */
    public function cipher(): string;

    /**
     * Encrypt a file from $inputPath and write the authenticated ciphertext to $outputPath.
     *
     * @throws EncryptionException
     */
    public function encrypt(
        string $inputPath,
        string $outputPath,
        string $passphrase,
        string $originalExtension = '',
    ): OperationResult;

    /**
     * Verify and decrypt a file from $inputPath, writing plaintext to $outputPath.
     *
     * Implementations must authenticate the entire payload before emitting plaintext.
     *
     * @throws EncryptionException
     */
    public function decrypt(
        string $inputPath,
        string $outputPath,
        string $passphrase,
    ): OperationResult;

    /**
     * Parse the authenticated metadata header of an encrypted file without decrypting it.
     *
     * Returns null when the file does not match the expected container format.
     */
    public function inspect(string $inputPath): ?EncryptedFileHeader;
}
