<?php

use App\Contracts\FileEncryptorInterface;
use Illuminate\Http\UploadedFile;

beforeEach(function (): void {
    config()->set('encryption.pbkdf2_iterations', 10_000);
    $this->tempDir = storage_path('app/private/encryption-tmp');
});

test('returns workspace configuration over the api', function (): void {
    $response = $this->getJson(route('api.encryption.config'));

    $response->assertOk()
        ->assertJsonStructure([
            'cipher',
            'encrypted_extension',
            'iterations',
            'chunk_size_bytes',
            'max_upload_kb',
            'max_upload_bytes',
            'max_encrypted_upload_bytes',
        ])
        ->assertJson([
            'cipher' => 'AES-256-CBC',
            'encrypted_extension' => 'enc',
            'iterations' => 10_000,
        ]);
});

test('exposes encryption metadata headers via cors preflight', function (): void {
    $response = $this->withHeaders([
        'Origin' => 'http://localhost:5173',
        'Access-Control-Request-Method' => 'POST',
    ])->options('/api/process');

    $response->assertNoContent();
    $response->assertHeader('Access-Control-Allow-Origin', '*');
});

test('inspects, encrypts, and decrypts files through the stateless api', function (): void {
    $originalContent = 'CipherVault API round-trip payload';
    $plainFile = UploadedFile::fake()->createWithContent('report.pdf', $originalContent);

    $encryptResponse = $this->post(route('api.encryption.process'), [
        'operation' => 'encrypt',
        'file' => $plainFile,
        'passphrase' => 'StrongApiPass#2026',
        'passphrase_confirmation' => 'StrongApiPass#2026',
        'output_filename' => 'report.pdf.enc',
    ]);

    $encryptResponse->assertOk();
    $encryptResponse->assertHeader('X-Output-Filename', 'report.pdf.enc');
    $encryptResponse->assertHeader('X-Original-Extension', 'pdf');
    $ciphertext = $encryptResponse->streamedContent();
    expect($ciphertext)->toStartWith('SLENC');

    $headerSlice = UploadedFile::fake()->createWithContent('header.bin', substr($ciphertext, 0, 128));
    $inspectResponse = $this->postJson(route('api.encryption.inspect'), ['header' => $headerSlice]);

    $inspectResponse->assertOk()->assertJson([
        'is_encrypted' => true,
        'header' => [
            'version' => 1,
            'cipher' => 'AES-256-CBC + HMAC-SHA256',
            'iterations' => 10_000,
            'extension' => 'pdf',
        ],
    ]);

    $encryptedFile = UploadedFile::fake()->createWithContent('report.pdf.enc', $ciphertext);
    $decryptResponse = $this->post(route('api.encryption.process'), [
        'operation' => 'decrypt',
        'file' => $encryptedFile,
        'passphrase' => 'StrongApiPass#2026',
    ]);

    $decryptResponse->assertOk();
    $decryptResponse->assertHeader('X-Output-Filename', 'report.pdf');
    expect($decryptResponse->streamedContent())->toBe($originalContent);
    expect(glob($this->tempDir.'/*.tmp') ?: [])->toBeEmpty();
});

test('returns 422 json from api process when decryption passphrase is wrong', function (): void {
    $encryptor = app(FileEncryptorInterface::class);
    $source = tempnam(sys_get_temp_dir(), 'slenc-api-src-');
    $encrypted = tempnam(sys_get_temp_dir(), 'slenc-api-enc-');
    file_put_contents($source, 'Private API payload');
    $encryptor->encrypt($source, $encrypted, 'CorrectPass#1', 'txt');

    $uploaded = UploadedFile::fake()->createWithContent('private.enc', file_get_contents($encrypted));

    $response = $this->post('/api/process', [
        'operation' => 'decrypt',
        'file' => $uploaded,
        'passphrase' => 'WrongPass#2',
    ]);

    @unlink($source);
    @unlink($encrypted);

    $response->assertUnprocessable()
        ->assertJsonPath('message', 'Decryption failed: the passphrase is incorrect or the file has been modified.');
    expect(glob($this->tempDir.'/*.tmp') ?: [])->toBeEmpty();
});

test('returns 429 after 30 processing requests in a minute while metadata stays available', function (): void {
    foreach (range(1, 30) as $attempt) {
        $this->postJson(route('api.encryption.process'))->assertUnprocessable();
    }

    $this->postJson(route('api.encryption.process'))->assertTooManyRequests();
    $this->getJson(route('api.encryption.config'))->assertOk();
});

test('keeps spaces around a passphrase so the file also opens outside the api', function (): void {
    $source = tempnam(sys_get_temp_dir(), 'slenc-api-src-');
    $restored = tempnam(sys_get_temp_dir(), 'slenc-api-out-');
    $response = $this->post(route('api.encryption.process'), [
        'operation' => 'encrypt',
        'file' => UploadedFile::fake()->createWithContent('note.txt', 'Spaced passphrase payload'),
        'passphrase' => ' spaced pass ',
        'passphrase_confirmation' => ' spaced pass ',
    ]);
    file_put_contents($source, $response->streamedContent());

    app(FileEncryptorInterface::class)->decrypt($source, $restored, ' spaced pass ');
    $content = file_get_contents($restored);
    @unlink($source);
    @unlink($restored);

    expect($content)->toBe('Spaced passphrase payload');
});

test('reports a healthy application', function (): void {
    $this->get('/up')->assertOk();
});

test('decrypts a file that was exactly at the upload limit when encrypted', function (): void {
    config()->set('encryption.max_file_size_kb', 4);
    $content = random_bytes(4 * 1024);
    $passphrase = ['passphrase' => 'LimitPass#1', 'passphrase_confirmation' => 'LimitPass#1'];

    $encrypted = $this->post(route('api.encryption.process'), [
        'operation' => 'encrypt',
        'file' => UploadedFile::fake()->createWithContent('full.bin', $content),
        ...$passphrase,
    ])->assertOk()->streamedContent();
    $decrypted = $this->post(route('api.encryption.process'), [
        'operation' => 'decrypt',
        'file' => UploadedFile::fake()->createWithContent('full.bin.enc', $encrypted),
        ...$passphrase,
    ])->assertOk()->streamedContent();

    expect($decrypted)->toBe($content);
});

test('returns 422 for a file over the limit of its operation', function (string $operation, int $bytes): void {
    config()->set('encryption.max_file_size_kb', 4);

    $this->postJson(route('api.encryption.process'), [
        'operation' => $operation,
        'file' => UploadedFile::fake()->createWithContent('big.bin', str_repeat('x', $bytes)),
        'passphrase' => 'LimitPass#1',
        'passphrase_confirmation' => 'LimitPass#1',
    ])->assertUnprocessable()->assertJsonValidationErrors(['file']);
})->with([
    'encrypt' => ['encrypt', 4 * 1024 + 1],
    'decrypt' => ['decrypt', 5 * 1024 + 1],
]);
