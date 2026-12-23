<?php

namespace App\Services\Encryption;

/**
 * Immutable summary returned after an encryption or decryption run.
 */
final readonly class OperationResult
{
    public function __construct(
        public string $operation,
        public string $cipher,
        public int $inputSize,
        public int $outputSize,
        public string $extension,
        public float $durationMs,
        public int $iterations,
    ) {}
}
