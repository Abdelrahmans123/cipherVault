<?php

use App\Services\Encryption\FilenameSanitizer;

test('sanitizes path traversal, control characters, and reserved symbols', function (string $input, string $expected): void {
    expect(FilenameSanitizer::sanitize($input, 'fallback.bin'))->toBe($expected);
})->with([
    'unix traversal' => ['../../etc/passwd', 'passwd'],
    'windows traversal' => ['C:\\secret\\..\\report.pdf', 'report.pdf'],
    'crlf injection' => ["bad\r\nname.txt", 'bad_name.txt'],
    'reserved characters' => ['a<b>c:d|e?f*.enc', 'a_b_c_d_e_f_.enc'],
    'empty falls back' => ['   ', 'fallback.bin'],
    'dotdot falls back' => ['..', 'fallback.bin'],
    'unicode preserved' => ['تقرير-سري.pdf.enc', 'تقرير-سري.pdf.enc'],
]);

test('truncates long filenames by bytes while preserving the extension', function (string $letter): void {
    $sanitized = FilenameSanitizer::sanitize(str_repeat($letter, 300).'.pdf', 'fallback.pdf');

    expect(strlen($sanitized))->toBeLessThanOrEqual(240)->toBeGreaterThan(230);
    expect(mb_check_encoding($sanitized, 'UTF-8'))->toBeTrue();
    expect($sanitized)->toEndWith('.pdf');
})->with([
    'one byte per letter' => ['a'],
    'two bytes per letter' => ['ت'],
    'three bytes per letter' => ['字'],
]);

test('computes default output filenames for encrypt and decrypt modes', function (): void {
    expect(FilenameSanitizer::defaultOutputName('report.pdf', 'encrypt', 'enc'))
        ->toBe('report.pdf.enc');

    expect(FilenameSanitizer::defaultOutputName('report.pdf.enc', 'decrypt', 'enc'))
        ->toBe('report.pdf');

    expect(FilenameSanitizer::defaultOutputName('renamed.enc', 'decrypt', 'enc', 'docx'))
        ->toBe('renamed.docx');

    expect(FilenameSanitizer::defaultOutputName('archive.vault', 'decrypt', 'enc', 'zip'))
        ->toBe('archive.zip');
});
