<?php

use App\Http\Controllers\FileEncryptionController;
use Illuminate\Support\Facades\Route;

Route::get('/config', [FileEncryptionController::class, 'config'])
    ->middleware('throttle:metadata')
    ->name('api.encryption.config');

Route::post('/inspect', [FileEncryptionController::class, 'inspect'])
    ->middleware('throttle:metadata')
    ->name('api.encryption.inspect');

Route::post('/process', [FileEncryptionController::class, 'process'])
    ->middleware('throttle:processing')
    ->name('api.encryption.process');
