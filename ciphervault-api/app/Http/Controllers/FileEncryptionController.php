<?php

namespace App\Http\Controllers;

use App\Contracts\FileEncryptorInterface;
use App\Exceptions\EncryptionException;
use App\Http\Requests\InspectFileRequest;
use App\Http\Requests\ProcessFileRequest;
use App\Services\Encryption\FilenameSanitizer;
use App\Services\Encryption\OperationResult;
use App\Services\Encryption\UploadLimit;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Coordinates HTTP requests for the file encryption & decryption API.
 *
 * All cryptographic logic lives behind FileEncryptorInterface so this controller
 * stays thin and focused solely on HTTP validation, temp-file lifecycle, and streaming.
 */
class FileEncryptionController extends Controller
{
    public function __construct(
        private readonly FileEncryptorInterface $encryptor,
    ) {}

    /**
     * Expose the non-sensitive settings a client needs to describe and validate uploads.
     */
    public function config(): JsonResponse
    {
        $appMaxKb = (int) config('encryption.max_file_size_kb');
        $maxUploadKb = UploadLimit::effectiveMaxKb($appMaxKb);

        return response()->json([
            'cipher' => strtoupper($this->encryptor->cipher()),
            'encrypted_extension' => (string) config('encryption.encrypted_extension'),
            'iterations' => (int) config('encryption.pbkdf2_iterations'),
            'chunk_size_bytes' => (int) config('encryption.chunk_size'),
            'max_upload_kb' => $maxUploadKb,
            'max_upload_bytes' => $maxUploadKb * 1024,
            'max_encrypted_upload_bytes' => UploadLimit::effectiveMaxEncryptedKb($appMaxKb) * 1024,
        ]);
    }

    /**
     * Inspect only the leading bytes of a selected file to detect our encrypted container format.
     */
    public function inspect(InspectFileRequest $request): JsonResponse
    {
        $headerFile = $request->file('header');
        $header = $this->encryptor->inspect($headerFile->getRealPath());

        if ($header === null) {
            return response()->json([
                'is_encrypted' => false,
                'header' => null,
            ]);
        }

        return response()->json([
            'is_encrypted' => true,
            'header' => $header->toPublicArray(),
        ]);
    }

    /**
     * Encrypt or decrypt an uploaded file and stream the result back without persisting it.
     */
    public function process(ProcessFileRequest $request): StreamedResponse|JsonResponse
    {
        $uploadedFile = $request->file('file');
        $operation = $request->string('operation')->toString();
        $passphrase = (string) $request->input('passphrase');
        $encryptedExt = (string) config('encryption.encrypted_extension');
        $originalName = $uploadedFile->getClientOriginalName();
        $originalExtension = $uploadedFile->getClientOriginalExtension();
        $inputPath = $uploadedFile->getRealPath();

        $tempDirectory = storage_path('app/private/encryption-tmp');
        File::ensureDirectoryExists($tempDirectory);
        $tempOutputPath = $tempDirectory.DIRECTORY_SEPARATOR.Str::uuid()->toString().'.tmp';

        try {
            if ($operation === 'encrypt') {
                $result = $this->encryptor->encrypt($inputPath, $tempOutputPath, $passphrase, $originalExtension);
            } else {
                $result = $this->encryptor->decrypt($inputPath, $tempOutputPath, $passphrase);
            }
        } catch (EncryptionException $exception) {
            $this->deleteIfExists($tempOutputPath);

            return response()->json([
                'message' => $exception->getMessage(),
            ], 422);
        }

        $defaultName = FilenameSanitizer::defaultOutputName(
            originalName: $originalName,
            operation: $operation,
            encryptedExtension: $encryptedExt,
            restoredExtension: $operation === 'decrypt' ? $result->extension : '',
        );

        $requestedName = $request->input('output_filename');
        $outputFilename = FilenameSanitizer::sanitize(
            is_string($requestedName) && trim($requestedName) !== '' ? $requestedName : $defaultName,
            $defaultName,
        );

        return $this->streamAndCleanup($tempOutputPath, $outputFilename, $result);
    }

    /**
     * Stream the temporary output file in fixed chunks and always remove it afterward.
     */
    private function streamAndCleanup(string $tempPath, string $outputFilename, OperationResult $result): StreamedResponse
    {
        $chunkSize = max(16 * 1024, (int) config('encryption.chunk_size'));
        $asciiFallback = (string) preg_replace('/[^\x20-\x7E]/', '_', $outputFilename);
        $asciiFallback = str_replace(['"', '\\'], '_', $asciiFallback);
        $contentDisposition = sprintf(
            'attachment; filename="%s"; filename*=UTF-8\'\'%s',
            $asciiFallback,
            rawurlencode($outputFilename),
        );

        $headers = [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => $contentDisposition,
            'Content-Length' => (string) $result->outputSize,
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'X-Output-Filename' => rawurlencode($outputFilename),
            'X-Operation' => $result->operation,
            'X-Cipher' => strtoupper($result->cipher).'+HMAC-SHA256',
            'X-Input-Size' => (string) $result->inputSize,
            'X-Output-Size' => (string) $result->outputSize,
            'X-Original-Extension' => rawurlencode($result->extension),
            'X-Processing-Time-Ms' => number_format($result->durationMs, 2, '.', ''),
            'X-Kdf-Iterations' => (string) $result->iterations,
        ];

        return response()->stream(function () use ($tempPath, $chunkSize): void {
            // Without this, PHP ends the script when the client disconnects mid-download
            // and the cleanup below never runs, leaving decrypted data on disk.
            ignore_user_abort(true);

            $stream = @fopen($tempPath, 'rb');

            try {
                if ($stream === false) {
                    return;
                }

                while (! feof($stream) && connection_aborted() === 0) {
                    $buffer = fread($stream, $chunkSize);
                    if ($buffer === false || $buffer === '') {
                        break;
                    }

                    echo $buffer;
                    if (ob_get_level() > 0) {
                        ob_flush();
                    }
                    flush();
                }
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
                $this->deleteIfExists($tempPath);
            }
        }, 200, $headers);
    }

    private function deleteIfExists(string $path): void
    {
        if (is_file($path)) {
            @unlink($path);
        }
    }
}
