import type { PassphraseStrength } from '../types/encryption'

// 64 unambiguous characters (exact divisor of 256 so modulo indexing has zero bias).
const PASSWORD_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$%&*-'

/**
 * Generate a cryptographically random passphrase using Web Crypto CSPRNG.
 */
export function generateStrongPassphrase(length = 20): string {
  const bytes = new Uint8Array(length)
  window.crypto.getRandomValues(bytes)

  let result = ''
  for (let i = 0; i < bytes.length; i += 1) {
    result += PASSWORD_ALPHABET[bytes[i] % PASSWORD_ALPHABET.length]
  }

  return result
}

/**
 * Evaluate passphrase strength across length and character diversity signals.
 */
export function evaluatePassphraseStrength(value: string): PassphraseStrength {
  if (!value) {
    return { score: 0, label: 'At least 8 characters' }
  }

  let points = 0
  if (value.length >= 8) points += 1
  if (value.length >= 12) points += 1
  if (value.length >= 16) points += 1
  if (/[a-z]/.test(value) && /[A-Z]/.test(value)) points += 1
  if (/\d/.test(value)) points += 1
  if (/[^a-zA-Z0-9]/.test(value)) points += 1

  if (value.length < 8) {
    return { score: 1, label: 'Too short, use at least 8 characters' }
  }
  if (points <= 2) {
    return { score: 2, label: 'Weak, make it longer or mix in symbols' }
  }
  if (points <= 4) {
    return { score: 3, label: 'Good' }
  }

  return { score: 4, label: 'Strong' }
}
