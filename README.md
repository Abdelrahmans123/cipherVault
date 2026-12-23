# CipherVault

A web application that encrypts and decrypts any file with a passphrase, using AES-256-CBC through OpenSSL. Built for the Laravel technical assessment.

- Choose any file, up to 100 MB, and see its name, size and extension.
- Encrypt it, or decrypt it back to the original.
- Choose the output name, and the folder to save it in.
- Wrong passphrases and modified files are detected and refused.

| Folder | Content |
|---|---|
| [`ciphervault-api`](ciphervault-api/README.md) | Laravel API and terminal command that do the encryption |
| [`ciphervault-web`](ciphervault-web/README.md) | React interface |

## Run it

You need PHP 8.4.1 or newer with the `openssl` extension, Composer, and Node.js 24.15 or newer. No database is used.

Start the API:

```bash
cd ciphervault-api
composer setup
composer serve
```

In a second terminal, start the interface:

```bash
cd ciphervault-web
npm install
npm run dev
```

Open http://localhost:5173. Use Chrome or Edge to get the system Save As dialog. Other browsers download the file under the name you chose.

## Run the tests

```bash
(cd ciphervault-api && php artisan test)
(cd ciphervault-web && npm test)
```

## Where to read more

The [API README](ciphervault-api/README.md) covers each point of the assessment:

| Topic | Section |
|---|---|
| How each requirement is met | [Requirements coverage](ciphervault-api/README.md#requirements-coverage) |
| Encryption, keys and file format | [Security design](ciphervault-api/README.md#security-design) |
| Speed and memory measurements | [Performance](ciphervault-api/README.md#performance) |
| Using the code in other applications | [Modularity and reuse](ciphervault-api/README.md#modularity-and-reuse) |
| Sources used | [References](ciphervault-api/README.md#references) |
