<?php

namespace App\Exceptions;

use Illuminate\Contracts\Debug\ShouldntReport;
use RuntimeException;

/**
 * Domain exception for expected cryptographic and file-format failures.
 *
 * Implements ShouldntReport so mistyped passphrases or corrupted uploads
 * return clean validation feedback without flooding server error logs.
 */
class EncryptionException extends RuntimeException implements ShouldntReport
{
    public static function invalidFormat(string $reason = 'The selected file is not a valid encrypted container.'): self
    {
        return new self($reason);
    }

    public static function authenticationFailed(): self
    {
        return new self('Decryption failed: the passphrase is incorrect or the file has been modified.');
    }

    public static function ioFailure(string $reason): self
    {
        return new self($reason);
    }

    public static function invalidConfiguration(string $reason): self
    {
        return new self($reason);
    }
}
