<?php

namespace App\Providers;

use App\Contracts\FileEncryptorInterface;
use App\Services\Encryption\OpenSslFileEncryptor;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(FileEncryptorInterface::class, function (): FileEncryptorInterface {
            return new OpenSslFileEncryptor(
                iterations: (int) config('encryption.pbkdf2_iterations'),
                chunkSize: (int) config('encryption.chunk_size'),
                minIterations: (int) config('encryption.min_pbkdf2_iterations'),
                maxIterations: (int) config('encryption.max_pbkdf2_iterations'),
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The API has no users, so requests are limited by IP address, separately for each limiter.
        RateLimiter::for('metadata', fn (Request $request): Limit => Limit::perMinute(60)->by($request->ip()));
        RateLimiter::for('processing', fn (Request $request): Limit => Limit::perMinute(30)->by($request->ip()));
    }
}
