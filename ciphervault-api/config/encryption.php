<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Key Derivation (PBKDF2-HMAC-SHA256)
    |--------------------------------------------------------------------------
    |
    | Iteration count stretches user-supplied passphrases against brute-force
    | attacks. The chosen count is stored in each file's authenticated header,
    | so raising this value later stays backwards-compatible with older files.
    | The default follows the OWASP recommendation for PBKDF2-HMAC-SHA256.
    |
    */

    'pbkdf2_iterations' => (int) env('ENCRYPTION_PBKDF2_ITERATIONS', 600_000),

    /*
    |--------------------------------------------------------------------------
    | Iteration Safety Bounds
    |--------------------------------------------------------------------------
    |
    | Bounds enforced when reading untrusted file headers during decryption
    | to prevent weak derivation counts or CPU denial-of-service payloads.
    |
    */

    'min_pbkdf2_iterations' => 10_000,
    'max_pbkdf2_iterations' => 2_000_000,

    /*
    |--------------------------------------------------------------------------
    | Streaming Chunk Size (Bytes)
    |--------------------------------------------------------------------------
    |
    | Must be a positive multiple of the 16-byte AES block size. Processing
    | files in 1 MiB chunks keeps PHP memory usage constant regardless of file
    | size while minimizing syscall overhead.
    |
    */

    'chunk_size' => (int) env('ENCRYPTION_CHUNK_SIZE', 1024 * 1024),

    /*
    |--------------------------------------------------------------------------
    | Maximum Upload Size (Kilobytes)
    |--------------------------------------------------------------------------
    |
    | Application-level cap for uploaded files. The effective runtime limit is
    | the minimum of this value and PHP's upload_max_filesize / post_max_size.
    |
    */

    'max_file_size_kb' => (int) env('ENCRYPTION_MAX_FILE_SIZE_KB', 102_400),

    /*
    |--------------------------------------------------------------------------
    | Default Encrypted File Extension
    |--------------------------------------------------------------------------
    */

    'encrypted_extension' => 'enc',

];
