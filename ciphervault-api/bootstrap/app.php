<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Spaces are part of a passphrase. Trimming them would derive a different key than the terminal command.
        $middleware->trimStrings(except: ['passphrase', 'passphrase_confirmation']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // The application has no HTML pages, so every error is JSON whatever the Accept header says.
        $exceptions->shouldRenderJsonWhen(fn (): bool => true);
    })->create();
