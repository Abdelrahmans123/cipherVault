import type { WorkspaceConfig } from '../types/encryption'

export function About({ config }: { config: WorkspaceConfig }) {
  return (
    <details className="about">
      <summary>How files are protected</summary>
      <p>
        Files are encrypted with {config.cipher} using OpenSSL. The key comes from your passphrase
        through {config.iterations.toLocaleString()} rounds of PBKDF2, with a new random salt and IV
        for every file.
      </p>
      <p>
        An HMAC-SHA256 signature covers the whole encrypted file. It is checked before decrypting, so
        a wrong passphrase or a damaged file is refused instead of producing garbage.
      </p>
      <p>
        The work happens on the server. Your file and passphrase are sent there, and the temporary
        copies are deleted when the request ends.
      </p>
    </details>
  )
}
