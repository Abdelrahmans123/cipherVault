<?php

beforeEach(function (): void {
    config()->set('encryption.pbkdf2_iterations', 10_000);
    $this->tempDir = sys_get_temp_dir().'/slenc-cli-'.bin2hex(random_bytes(8));
    mkdir($this->tempDir, 0700, true);
    $this->plain = $this->tempDir.'/report.txt';
    $this->encrypted = $this->tempDir.'/report.txt.enc';
    file_put_contents($this->plain, 'Terminal round-trip payload');
});

afterEach(function (): void {
    foreach (glob($this->tempDir.'/*') ?: [] as $file) {
        @unlink($file);
    }
    @rmdir($this->tempDir);
});

test('encrypts and restores a file from the terminal', function (): void {
    $restored = $this->tempDir.'/restored.txt';

    $this->artisan('encryption:process', ['operation' => 'encrypt', 'input' => $this->plain, 'output' => $this->encrypted])
        ->expectsQuestion('Passphrase', fakePassphrase())
        ->expectsQuestion('Confirm passphrase', fakePassphrase())
        ->assertSuccessful();
    $this->artisan('encryption:process', ['operation' => 'decrypt', 'input' => $this->encrypted, 'output' => $restored])
        ->expectsQuestion('Passphrase', fakePassphrase())
        ->assertSuccessful();

    expect(file_get_contents($this->encrypted))->toStartWith('SLENC');
    expect(file_get_contents($restored))->toBe('Terminal round-trip payload');
});

test('keeps an existing output file unless forced', function (): void {
    file_put_contents($this->encrypted, 'keep me');

    $this->artisan('encryption:process', ['operation' => 'encrypt', 'input' => $this->plain, 'output' => $this->encrypted])
        ->assertFailed();

    expect(file_get_contents($this->encrypted))->toBe('keep me');
});

test('keeps an existing output file when a forced decryption fails', function (): void {
    $existing = $this->tempDir.'/existing.txt';
    file_put_contents($existing, 'keep me');

    $this->artisan('encryption:process', ['operation' => 'decrypt', 'input' => $this->plain, 'output' => $existing, '--force' => true])
        ->expectsQuestion('Passphrase', fakePassphrase())
        ->assertFailed();

    expect(file_get_contents($existing))->toBe('keep me');
    expect(glob($this->tempDir.'/*.part') ?: [])->toBeEmpty();
});

test('rejects a short or mistyped passphrase before writing a file', function (string $passphrase, ?string $confirmation): void {
    $command = $this->artisan('encryption:process', ['operation' => 'encrypt', 'input' => $this->plain, 'output' => $this->encrypted])
        ->expectsQuestion('Passphrase', $passphrase);

    if ($confirmation !== null) {
        $command->expectsQuestion('Confirm passphrase', $confirmation);
    }

    $command->assertFailed()->run();

    expect(is_file($this->encrypted))->toBeFalse();
})->with([
    'blank' => ['          ', null],
    'too short' => ['short', null],
    'mismatch' => [fakePassphrase(), fakePassphrase('wrong')],
]);

test('rejects an unknown operation', function (): void {
    $this->artisan('encryption:process', ['operation' => 'shred', 'input' => $this->plain, 'output' => $this->encrypted])
        ->assertFailed();
});
