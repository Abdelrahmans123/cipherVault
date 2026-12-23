<?php

use App\Contracts\FileEncryptorInterface;
use Illuminate\Http\UploadedFile;

beforeEach(function (): void {
    config()->set('encryption.pbkdf2_iterations', 10_000);
    $this->tempDir = storage_path('app/private/encryption-tmp');
});

test('returns 404 json for paths outside the api', function (): void {
    $response = $this->get('/');

    $response->assertNotFound()->assertHeader('Content-Type', 'application/json');
});

test('inspects a valid encrypted header slice and rejects plain files', function (): void {
    $encryptor = app(FileEncryptorInterface::class);
    $source = tempnam(sys_get_temp_dir(), 'slenc-src-');
    $encrypted = tempnam(sys_get_temp_dir(), 'slenc-enc-');
    file_put_contents($source, 'Sample payload for inspection');
    $encryptor->encrypt($source, $encrypted, 'InspectPass123!', 'xlsx');

    $headerBytes = file_get_contents($encrypted, false, null, 0, 128);
    $validSlice = UploadedFile::fake()->createWithContent('header.bin', $headerBytes);
    $plainSlice = UploadedFile::fake()->createWithContent('header.bin', str_repeat('plain', 20));

    $validResponse = $this->postJson(route('api.encryption.inspect'), ['header' => $validSlice]);
    $plainResponse = $this->postJson(route('api.encryption.inspect'), ['header' => $plainSlice]);

    @unlink($source);
    @unlink($encrypted);

    $validResponse->assertOk()
        ->assertJson([
            'is_encrypted' => true,
            'header' => [
                'version' => 1,
                'cipher' => 'AES-256-CBC + HMAC-SHA256',
                'iterations' => 10_000,
                'extension' => 'xlsx',
            ],
        ]);

    $plainResponse->assertOk()
        ->assertJson([
            'is_encrypted' => false,
            'header' => null,
        ]);
});

test('encrypts and decrypts an uploaded file round-trip and deletes temp output', function (): void {
    $originalContent = 'Softlock R&D technical assessment payload — 2026!';
    $plainFile = UploadedFile::fake()->createWithContent('notes.txt', $originalContent);

    $encryptResponse = $this->post(route('api.encryption.process'), [
        'operation' => 'encrypt',
        'file' => $plainFile,
        'passphrase' => 'UltraSecret#2026',
        'passphrase_confirmation' => 'UltraSecret#2026',
        'output_filename' => '../custom/my-notes.enc',
    ], ['Accept' => 'application/json']);

    $encryptResponse->assertOk();
    $encryptResponse->assertHeader('X-Output-Filename', 'my-notes.enc');
    $encryptResponse->assertHeader('X-Original-Extension', 'txt');
    $encryptResponse->assertHeader('X-Cipher', 'AES-256-CBC+HMAC-SHA256');
    $ciphertext = $encryptResponse->streamedContent();
    expect($ciphertext)->not->toBe($originalContent);
    expect($ciphertext)->toStartWith('SLENC');

    $encryptedFile = UploadedFile::fake()->createWithContent('my-notes.enc', $ciphertext);

    $decryptResponse = $this->post(route('api.encryption.process'), [
        'operation' => 'decrypt',
        'file' => $encryptedFile,
        'passphrase' => 'UltraSecret#2026',
    ], ['Accept' => 'application/json']);

    $decryptResponse->assertOk();
    $decryptResponse->assertHeader('X-Output-Filename', 'my-notes.txt');
    expect($decryptResponse->streamedContent())->toBe($originalContent);
    expect(glob($this->tempDir.'/*.tmp') ?: [])->toBeEmpty();
});

test('accepts arbitrary extensionless binary files', function (): void {
    $binaryContent = random_bytes(512);
    $file = UploadedFile::fake()->createWithContent('rawdata', $binaryContent);

    $response = $this->post(route('api.encryption.process'), [
        'operation' => 'encrypt',
        'file' => $file,
        'passphrase' => 'BinaryPass#99',
        'passphrase_confirmation' => 'BinaryPass#99',
    ], ['Accept' => 'application/json']);

    $response->assertOk();
    $response->assertHeader('X-Output-Filename', 'rawdata.enc');
    expect($response->streamedContent())->toStartWith('SLENC');
});

test('returns 422 json on wrong decryption passphrase and cleans up temp directory', function (): void {
    $encryptor = app(FileEncryptorInterface::class);
    $source = tempnam(sys_get_temp_dir(), 'slenc-src-');
    $encrypted = tempnam(sys_get_temp_dir(), 'slenc-enc-');
    file_put_contents($source, 'Sensitive data');
    $encryptor->encrypt($source, $encrypted, 'CorrectPass#1', 'pdf');

    $uploaded = UploadedFile::fake()->createWithContent('secret.enc', file_get_contents($encrypted));

    $response = $this->post(route('api.encryption.process'), [
        'operation' => 'decrypt',
        'file' => $uploaded,
        'passphrase' => 'WrongPass#2',
    ], ['Accept' => 'application/json']);

    @unlink($source);
    @unlink($encrypted);

    $response->assertUnprocessable();
    $response->assertJsonPath('message', 'Decryption failed: the passphrase is incorrect or the file has been modified.');
    expect(glob($this->tempDir.'/*.tmp') ?: [])->toBeEmpty();
});

test('validates required inputs and passphrase rules on encryption', function (): void {
    $emptyResponse = $this->postJson(route('api.encryption.process'), []);

    $emptyResponse->assertUnprocessable()
        ->assertJsonValidationErrors(['operation', 'file', 'passphrase']);

    $mismatchResponse = $this->postJson(route('api.encryption.process'), [
        'operation' => 'encrypt',
        'file' => UploadedFile::fake()->createWithContent('doc.txt', 'hello'),
        'passphrase' => 'Short1',
        'passphrase_confirmation' => 'Different1',
    ]);

    $mismatchResponse->assertUnprocessable()
        ->assertJsonValidationErrors(['passphrase']);
});

test('returns 422 json without an accept header and never echoes the passphrase', function (): void {
    $plainFile = UploadedFile::fake()->createWithContent('not-encrypted.txt', 'plain text');

    $response = $this->post(route('api.encryption.process'), [
        'operation' => 'decrypt',
        'file' => $plainFile,
        'passphrase' => 'NeverEchoThisSecret',
    ]);

    $response->assertUnprocessable()
        ->assertJsonPath('message', 'The selected file is not a valid encrypted container.')
        ->assertDontSee('NeverEchoThisSecret');
});
