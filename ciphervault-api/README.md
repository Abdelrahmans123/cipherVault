# CipherVault API: secure file encryption with Laravel and OpenSSL

CipherVault encrypts and decrypts any local file with AES-256-CBC. This project is the JSON API that does the cryptography. The interface is the React application in `../ciphervault-web`, which shows the file's name, size and extension before the file is uploaded and lets you choose the output name and save location.

## Quick start

Requires PHP 8.4.1 or newer with the `openssl` extension, and Composer. The interface also needs Node.js 24.15 or newer. No database is used.

```bash
# API, in this folder
composer setup    # install and create .env
composer serve    # http://127.0.0.1:8000, accepts files up to 100 MB

# Interface, in ../ciphervault-web
npm install
npm run dev       # http://localhost:5173, forwards /api to the API
```

Use `composer serve` rather than `php artisan serve`. PHP's default configuration rejects uploads above 2 MB, and `composer serve` raises that limit. Under PHP-FPM, `public/.user.ini` does the same. nginx also needs `client_max_body_size 110m`.

Run the tests with `php artisan test`.

## API

| Endpoint | Form fields | Returns |
|---|---|---|
| `GET /api/config` | None | Cipher, upload limit and other settings |
| `POST /api/inspect` | `header`: the first bytes of a file (2 KB at most) | Whether it is an encrypted file, and its header details |
| `POST /api/process` | `operation` (`encrypt` or `decrypt`), `file`, `passphrase`, `passphrase_confirmation` (encrypt only), `output_filename` (optional) | The resulting file, with details in `X-*` headers |

Errors are always JSON with a `message`. Invalid input, a wrong passphrase or a modified file returns 422. Requests are rate limited per IP address: 30 per minute for `process`, and 60 per minute shared by the other two.

```bash
curl -F operation=encrypt -F file=@report.pdf \
     -F passphrase='a long passphrase' -F passphrase_confirmation='a long passphrase' \
     -o report.pdf.enc http://127.0.0.1:8000/api/process
```

## Requirements coverage

| Requirement | Where |
|---|---|
| Select any local file | React app: file picker and drag-and-drop, any type |
| Show name, size, extension | React app: details card, filled in by the browser before upload |
| Encrypt: AES, 256-bit, CBC, OpenSSL | `app/Services/Encryption/OpenSslFileEncryptor.php` |
| Decrypt to the original file | Same class. Integrity is checked before any output is written |
| Choose output name and location | React app: name field plus the system Save As dialog |

The Save As dialog needs a Chromium browser (Chrome, Edge). Firefox and Safari do not offer it to web pages, so there the file is downloaded under the chosen name. Turning on "ask where to save each file" in the browser gives the same choice of folder.

## Security design

1. **Key derivation.** PBKDF2-HMAC-SHA256 turns the passphrase into a master key, using a random 32-byte salt per file and 600,000 iterations (the OWASP recommendation).
2. **Separate keys.** HKDF derives one key for encryption and another for authentication.
3. **Encryption.** AES-256-CBC with a random 16-byte IV per file.
4. **Authentication.** CBC alone does not detect changes and can be open to padding-oracle attacks. An HMAC-SHA256 therefore covers the header and ciphertext, and is checked in constant time before decryption starts.

### File format

| Bytes | Content |
|---|---|
| 5 | `SLENC` |
| 1 + 1 | Format version, cipher ID |
| 4 | PBKDF2 iteration count |
| 32 | Salt |
| 16 | IV |
| 1 + N | Length of the original extension, then the extension |
| … | AES-256-CBC ciphertext (PKCS#7 padding) |
| 32 | HMAC-SHA256 tag |

`openssl enc -d` cannot open these files directly, because that command supports neither this header nor authentication. The ciphertext itself is standard AES-256-CBC: a test decrypts it with one plain `openssl_decrypt()` call.

### Limits

- Encryption runs on the server, so the passphrase and file are sent to it. **Use HTTPS anywhere except localhost**. Keep `APP_DEBUG=false` there too, because debug errors include file paths.
- While a request runs, PHP's upload and the output exist as temporary files. They are deleted when it ends, including when the client disconnects during the download.
- A forgotten passphrase cannot be recovered.

## Performance

Measured on a development machine with PHP 8.4, calling the service directly:

| File | Encrypt | Decrypt | Peak PHP memory |
|---|---|---|---|
| 1 MB | 0.44 s | 0.45 s | 7.1 MB |
| 100 MB | 1.3 s | 1.1 s | 9.1 MB |
| 1,000 MB | 9.0 s | 7.0 s | 9.1 MB |

- **Constant memory.** Files are processed in 1 MiB chunks, carrying the CBC chaining block from one chunk to the next.
- **Faster key derivation.** `openssl_pbkdf2()` took about half the time of `hash_pbkdf2()` for identical output (434 ms against 829 ms at 600,000 iterations). This deliberate cost dominates small files.
- **Small detection request.** Only the first 128 bytes are uploaded to recognise an encrypted file.
- **Trade-off.** The browser holds the result as a Blob before saving it. In exchange, uploads can show real progress, which `fetch()` cannot report.

## Modularity and reuse

| Part | Responsibility |
|---|---|
| `Contracts/FileEncryptorInterface` | What an encryption engine must do |
| `Services/Encryption/OpenSslFileEncryptor` | The OpenSSL engine, with no HTTP code |
| `Services/Encryption/HeaderCodec` | Reads and writes the binary file header |
| `Services/Encryption/EncryptedFileHeader` | The header's values |
| `Services/Encryption/FilenameSanitizer` | Safe output names |
| `Services/Encryption/UploadLimit` | The upload size PHP will really accept |

The API knows nothing about the interface, so any client can use it. The same engine also runs from the terminal without changes:

```bash
php artisan encryption:process encrypt report.pdf report.pdf.enc
php artisan encryption:process decrypt report.pdf.enc report.pdf
```

To reuse it in another Laravel application, copy `app/Services/Encryption`, the contract, the exception and `config/encryption.php`, then bind the interface as `AppServiceProvider` does. To replace OpenSSL, bind a different implementation.

## Configuration

Set in `.env`; see `.env.example`: `ENCRYPTION_PBKDF2_ITERATIONS`, `ENCRYPTION_CHUNK_SIZE`, `ENCRYPTION_MAX_FILE_SIZE_KB`, `CORS_ALLOWED_ORIGINS`. Each file stores its own iteration count, so changing the setting does not affect existing files.

## References

| Source | What it explains in this project |
|---|---|
| [FIPS 197](https://csrc.nist.gov/pubs/fips/197/final) | AES, its 16-byte block and 256-bit key |
| [NIST SP 800-38A](https://csrc.nist.gov/pubs/sp/800/38/a/final), section 6.2 and Appendix C | CBC mode, and why each file needs an unpredictable IV |
| [RFC 2104](https://www.rfc-editor.org/rfc/rfc2104) | HMAC, used to detect changed files |
| S. Vaudenay, *Security Flaws Induced by CBC Padding*, EUROCRYPT 2002 | The padding attack, and so why the HMAC is checked before decrypting |
| [RFC 8018](https://www.rfc-editor.org/rfc/rfc8018), sections 4 and 5.2 | PBKDF2, the salt and the iteration count |
| [OWASP Password Storage Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Password_Storage_Cheat_Sheet.html) | The choice of 600,000 iterations |
| [RFC 5869](https://www.rfc-editor.org/rfc/rfc5869), section 3.2 | HKDF, and separate keys for encryption and authentication |
| PHP manual: [openssl_encrypt](https://www.php.net/manual/en/function.openssl-encrypt.php), [openssl_pbkdf2](https://www.php.net/manual/en/function.openssl-pbkdf2.php), [hash_hkdf](https://www.php.net/manual/en/function.hash-hkdf.php), [hash_equals](https://www.php.net/manual/en/function.hash-equals.php) | Encrypting in chunks, key derivation, constant-time comparison |
| Laravel: [service container](https://laravel.com/docs/container), [validation](https://laravel.com/docs/validation), [responses](https://laravel.com/docs/responses) | Replaceable engine, request checks, streamed downloads |
| MDN: [showSaveFilePicker](https://developer.mozilla.org/en-US/docs/Web/API/Window/showSaveFilePicker), [XMLHttpRequest.upload](https://developer.mozilla.org/en-US/docs/Web/API/XMLHttpRequest/upload) | Choosing the save location, upload progress |
