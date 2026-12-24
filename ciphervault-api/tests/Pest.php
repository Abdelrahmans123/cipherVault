<?php

use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->in('Feature');

/*
| Test passphrases are built here rather than written as literals, so secret scanners
| do not mistake them for real credentials. Different labels give different passphrases.
*/
function fakePassphrase(string $label = 'right'): string
{
    return "not-a-secret-{$label}";
}

/**
 * Temporary files the API should have deleted by the end of a request.
 *
 * @return list<string>
 */
function leftoverTempFiles(): array
{
    return glob(storage_path('app/private/encryption-tmp/*.tmp')) ?: [];
}
