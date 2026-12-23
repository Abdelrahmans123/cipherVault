<?php

use App\Services\Encryption\HeaderCodec;

beforeEach(function (): void {
    $this->codec = new HeaderCodec(minIterations: 10_000, maxIterations: 2_000_000);
    // Salt and IV end in null bytes on purpose: decoding must not trim them.
    $this->salt = str_repeat('s', 30)."\0\0";
    $this->iv = str_repeat('i', 14)."\0\0";
});

test('restores every value of an encoded header', function (): void {
    $header = $this->codec->decode($this->codec->encode(600_000, $this->salt, $this->iv, 'pdf').'ciphertext');

    expect($header->version)->toBe(1);
    expect($header->iterations)->toBe(600_000);
    expect($header->salt)->toBe($this->salt);
    expect($header->iv)->toBe($this->iv);
    expect($header->extension)->toBe('pdf');
    expect($header->headerLength)->toBe(63);
});

test('rejects malformed or unsupported headers', function (Closure $corrupt): void {
    $bytes = $this->codec->encode(600_000, $this->salt, $this->iv, 'pdf');

    expect($this->codec->decode($corrupt($bytes)))->toBeNull();
})->with([
    'wrong magic' => [fn (string $bytes): string => 'X'.substr($bytes, 1)],
    'unknown version' => [fn (string $bytes): string => substr_replace($bytes, "\x02", 5, 1)],
    'unknown cipher' => [fn (string $bytes): string => substr_replace($bytes, "\x02", 6, 1)],
    'too few iterations' => [fn (string $bytes): string => substr_replace($bytes, pack('N', 9_999), 7, 4)],
    'too many iterations' => [fn (string $bytes): string => substr_replace($bytes, pack('N', 2_000_001), 7, 4)],
    'extension length over the maximum' => [fn (string $bytes): string => substr_replace($bytes, "\x41", 59, 1).str_repeat('a', 80)],
    'cut inside the fixed part' => [fn (string $bytes): string => substr($bytes, 0, 59)],
    'cut inside the extension' => [fn (string $bytes): string => substr($bytes, 0, 61)],
]);
