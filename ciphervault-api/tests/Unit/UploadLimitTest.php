<?php

use App\Services\Encryption\UploadLimit;

test('parses php shorthand size directives accurately', function (string $directive, int $expectedBytes): void {
    expect(UploadLimit::parsePhpSize($directive))->toBe($expectedBytes);
})->with([
    'bytes' => ['512', 512],
    'kilobytes' => ['256K', 262_144],
    'megabytes' => ['2M', 2_097_152],
    'gigabytes' => ['1G', 1_073_741_824],
    'unlimited' => ['-1', 0],
]);

test('never advertises more than the application limit or less than one kilobyte', function (int $appLimitKb, int $expectedKb): void {
    expect(UploadLimit::effectiveMaxKb($appLimitKb))->toBe($expectedKb);
})->with([
    'small application limit wins over php limits' => [5, 5],
    'zero is raised to a usable minimum' => [0, 1],
]);
