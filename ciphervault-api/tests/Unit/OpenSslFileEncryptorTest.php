<?php

use App\Exceptions\EncryptionException;
use App\Services\Encryption\OpenSslFileEncryptor;

beforeEach(function (): void {
    $this->tempDir = sys_get_temp_dir().'/slenc-unit-'.bin2hex(random_bytes(8));
    mkdir($this->tempDir, 0700, true);
    $this->encryptor = new OpenSslFileEncryptor(iterations: 10_000, chunkSize: 1024);
});

afterEach(function (): void {
    foreach (glob($this->tempDir.'/*') ?: [] as $file) {
        @unlink($file);
    }
    @rmdir($this->tempDir);
});

test('encrypts and decrypts payloads across empty, exact-chunk, and multi-chunk boundaries', function (int $length): void {
    $input = $this->tempDir.'/input.bin';
    $encrypted = $this->tempDir.'/output.enc';
    $decrypted = $this->tempDir.'/restored.bin';
    $payload = $length > 0 ? random_bytes($length) : '';
    file_put_contents($input, $payload);

    $encryptResult = $this->encryptor->encrypt($input, $encrypted, 'CorrectHorseBatteryStaple!', 'BIN');
    $decryptResult = $this->encryptor->decrypt($encrypted, $decrypted, 'CorrectHorseBatteryStaple!');

    expect($encryptResult->operation)->toBe('encrypt');
    expect($encryptResult->cipher)->toBe('aes-256-cbc');
    expect($encryptResult->inputSize)->toBe($length);
    expect($encryptResult->extension)->toBe('bin');
    expect($decryptResult->operation)->toBe('decrypt');
    expect($decryptResult->outputSize)->toBe($length);
    expect($decryptResult->extension)->toBe('bin');
    expect(file_get_contents($decrypted))->toBe($payload);
})->with([
    'empty file' => [0],
    'short file' => [17],
    'single AES block' => [16],
    'exact chunk size' => [1024],
    'multi-chunk with remainder' => [1024 * 3 + 137],
]);

test('writes standard AES-256-CBC that a single independent OpenSSL call can decrypt', function (): void {
    $input = $this->tempDir.'/input.bin';
    $encrypted = $this->tempDir.'/output.enc';
    $payload = random_bytes(1024 * 3 + 137);
    file_put_contents($input, $payload);
    $this->encryptor->encrypt($input, $encrypted, 'CorrectHorseBatteryStaple!', 'bin');
    $container = file_get_contents($encrypted);
    $header = $this->encryptor->inspect($encrypted);

    // Rebuild the key from the documented container format using PHP's own PBKDF2, not the encryptor.
    $masterKey = hash_pbkdf2('sha256', 'CorrectHorseBatteryStaple!', $header->salt, $header->iterations, 32, true);
    $encryptionKey = hash_hkdf('sha256', $masterKey, 32, 'slenc-v1-aes256cbc-enc');
    $ciphertext = substr($container, $header->headerLength, -32);

    expect(openssl_decrypt($ciphertext, 'aes-256-cbc', $encryptionKey, OPENSSL_RAW_DATA, $header->iv))->toBe($payload);
});

test('produces distinct ciphertexts for identical inputs due to random salt and IV', function (): void {
    $input = $this->tempDir.'/same.txt';
    $encA = $this->tempDir.'/a.enc';
    $encB = $this->tempDir.'/b.enc';
    file_put_contents($input, 'Confidential Softlock assessment payload.');

    $this->encryptor->encrypt($input, $encA, 'SharedPassphrase#1', 'txt');
    $this->encryptor->encrypt($input, $encB, 'SharedPassphrase#1', 'txt');

    expect(file_get_contents($encA))->not->toBe(file_get_contents($encB));
});

test('inspects valid encrypted container headers and rejects invalid files', function (): void {
    $input = $this->tempDir.'/report.pdf';
    $encrypted = $this->tempDir.'/report.pdf.enc';
    $plain = $this->tempDir.'/plain.txt';
    file_put_contents($input, '%PDF-1.7 test content');
    file_put_contents($plain, 'Just a plain text document');

    $this->encryptor->encrypt($input, $encrypted, 'StrongPass123!', 'pdf');
    $header = $this->encryptor->inspect($encrypted);

    expect($header)->not->toBeNull();
    expect($header->cipher)->toBe('aes-256-cbc');
    expect($header->version)->toBe(1);
    expect($header->iterations)->toBe(10_000);
    expect($header->extension)->toBe('pdf');
    expect($this->encryptor->inspect($plain))->toBeNull();
    expect($this->encryptor->inspect($this->tempDir.'/missing.enc'))->toBeNull();
});

test('rejects wrong passphrase without emitting any output file', function (): void {
    $input = $this->tempDir.'/secret.txt';
    $encrypted = $this->tempDir.'/secret.enc';
    $decrypted = $this->tempDir.'/restored.txt';
    file_put_contents($input, 'Top secret content');
    $this->encryptor->encrypt($input, $encrypted, 'RightPassphrase!', 'txt');

    expect(fn () => $this->encryptor->decrypt($encrypted, $decrypted, 'WrongPassphrase!'))
        ->toThrow(EncryptionException::class, 'passphrase is incorrect');
    expect(is_file($decrypted))->toBeFalse();
});

test('rejects tampered ciphertext bytes via HMAC verification', function (): void {
    $input = $this->tempDir.'/secret.txt';
    $encrypted = $this->tempDir.'/secret.enc';
    $decrypted = $this->tempDir.'/restored.txt';
    file_put_contents($input, 'Integrity-protected content');
    $this->encryptor->encrypt($input, $encrypted, 'RightPassphrase!', 'txt');

    $bytes = file_get_contents($encrypted);
    $flipOffset = strlen($bytes) - 40;
    $bytes[$flipOffset] = chr(ord($bytes[$flipOffset]) ^ 0xFF);
    file_put_contents($encrypted, $bytes);

    expect(fn () => $this->encryptor->decrypt($encrypted, $decrypted, 'RightPassphrase!'))
        ->toThrow(EncryptionException::class, 'modified');
    expect(is_file($decrypted))->toBeFalse();
});

test('rejects tampered header metadata such as original extension', function (): void {
    $input = $this->tempDir.'/invoice.pdf';
    $encrypted = $this->tempDir.'/invoice.enc';
    $decrypted = $this->tempDir.'/invoice.out';
    file_put_contents($input, 'Invoice payload');
    $this->encryptor->encrypt($input, $encrypted, 'RightPassphrase!', 'pdf');

    $bytes = file_get_contents($encrypted);
    // Offset 60 is the first byte of the stored extension ("pdf").
    $bytes[60] = 'x';
    file_put_contents($encrypted, $bytes);

    expect(fn () => $this->encryptor->decrypt($encrypted, $decrypted, 'RightPassphrase!'))
        ->toThrow(EncryptionException::class);
    expect(is_file($decrypted))->toBeFalse();
});

test('rejects invalid configuration values', function (int $iterations, int $chunkSize): void {
    expect(fn () => new OpenSslFileEncryptor(iterations: $iterations, chunkSize: $chunkSize))
        ->toThrow(EncryptionException::class);
})->with([
    'non-multiple of 16 chunk' => [10_000, 1000],
    'zero chunk size' => [10_000, 0],
    'iterations below minimum' => [500, 1024],
    'iterations above maximum' => [5_000_000, 1024],
]);
