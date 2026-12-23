<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Allows the React client (ciphervault-web), or any other browser client, to call
    | the stateless /api/* endpoints and read streaming encryption metadata headers.
    |
    */

    'paths' => ['api/*'],

    'allowed_methods' => ['GET', 'POST', 'OPTIONS'],

    'allowed_origins' => array_filter(
        array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', '*'))),
    ),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Content-Type', 'Accept', 'X-Requested-With'],

    'exposed_headers' => [
        'Content-Disposition',
        'Content-Length',
        'X-Output-Filename',
        'X-Operation',
        'X-Cipher',
        'X-Input-Size',
        'X-Output-Size',
        'X-Original-Extension',
        'X-Processing-Time-Ms',
        'X-Kdf-Iterations',
    ],

    'max_age' => 600,

    'supports_credentials' => false,

];
