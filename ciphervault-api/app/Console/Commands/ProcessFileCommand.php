<?php

namespace App\Console\Commands;

use App\Contracts\FileEncryptorInterface;
use App\Exceptions\EncryptionException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Encrypts or decrypts a local file from the terminal.
 *
 * Reuses FileEncryptorInterface unchanged, so files are interchangeable with the
 * web application and are not subject to any upload limit.
 */
#[Signature('encryption:process
    {operation : Either "encrypt" or "decrypt"}
    {input : Path of the file to read}
    {output : Path of the file to create}
    {--force : Replace the output file if it already exists}')]
#[Description('Encrypt or decrypt a local file with AES-256-CBC')]
class ProcessFileCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(FileEncryptorInterface $encryptor): int
    {
        $operation = $this->argument('operation');
        $input = $this->argument('input');
        $output = $this->argument('output');

        if (! in_array($operation, ['encrypt', 'decrypt'], true)) {
            return $this->reject('The operation must be "encrypt" or "decrypt".');
        }

        if (file_exists($output) && ! $this->option('force')) {
            return $this->reject('The output file already exists. Use --force to replace it.');
        }

        $passphrase = (string) $this->secret('Passphrase');

        // The API rejects blank passphrases, so a file locked with one could never be opened there.
        if (trim($passphrase) === '') {
            return $this->reject('Please enter a passphrase.');
        }

        if ($operation === 'encrypt') {
            if (mb_strlen($passphrase) < 8) {
                return $this->reject('Passphrases for encryption must be at least 8 characters long.');
            }

            if ($passphrase !== (string) $this->secret('Confirm passphrase')) {
                return $this->reject('The passphrase confirmation does not match.');
            }
        }

        // Work on a sibling file so a failed run never damages an existing output (or the input itself).
        $partialPath = $output.'.'.bin2hex(random_bytes(6)).'.part';

        try {
            $result = $operation === 'encrypt'
                ? $encryptor->encrypt($input, $partialPath, $passphrase, pathinfo($input, PATHINFO_EXTENSION))
                : $encryptor->decrypt($input, $partialPath, $passphrase);
        } catch (EncryptionException $exception) {
            return $this->reject($exception->getMessage());
        }

        if (! @rename($partialPath, $output)) {
            @unlink($partialPath);

            return $this->reject('The output file could not be written.');
        }

        $this->components->info(sprintf(
            'Saved %s (%s bytes) in %s ms.',
            $output,
            number_format($result->outputSize),
            number_format($result->durationMs, 1),
        ));

        return self::SUCCESS;
    }

    private function reject(string $message): int
    {
        $this->components->error($message);

        return self::FAILURE;
    }
}
