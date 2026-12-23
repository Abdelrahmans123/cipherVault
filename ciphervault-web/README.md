# CipherVault interface

The React + TypeScript interface for CipherVault. All encryption happens in the Laravel API in the `ciphervault-api` project.

```bash
# In ../ciphervault-api
composer serve

# Here
npm install
npm run dev    # http://localhost:5173, forwards /api to http://127.0.0.1:8000
```

Set `VITE_BACKEND_TARGET` to change the development backend, or `VITE_API_BASE_URL` when the API is on another origin (see `.env.example`).

| Folder | Content |
|---|---|
| `src/lib` | API calls, saving, validation, file name and passphrase helpers |
| `src/components` | Interface components |
| `src/hooks` | Server settings, file selection, processing, and theme |
| `src/types` | Shared types and default settings |

Check changes with `npm test`, `npm run lint` and `npm run build`.
