import type { OperationMode } from '../types/encryption'

const INVALID_FILENAME_CHARS = new Set(['<', '>', ':', '"', '/', '\\', '|', '?', '*'])

/**
 * Format a raw byte count into a concise human-readable string (e.g. "2.45 MB").
 */
export function formatBytes(bytes: number): string {
  if (!Number.isFinite(bytes) || bytes <= 0) {
    return '0 B'
  }

  const units = ['B', 'KB', 'MB', 'GB', 'TB']
  const exponent = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1)
  const value = bytes / 1024 ** exponent
  const decimals = Number.isInteger(value) || value >= 100 ? 0 : 1
  const formatted = value.toFixed(decimals)

  return `${formatted} ${units[exponent]}`
}

/**
 * Extract the normalized lowercase extension from a filename, or empty string if none exists.
 */
export function getFileExtension(filename: string): string {
  const base = filename.split(/[\\/]/).pop() ?? ''
  const dotIndex = base.lastIndexOf('.')

  if (dotIndex <= 0 || dotIndex === base.length - 1) {
    return ''
  }

  return base.slice(dotIndex + 1).toLowerCase()
}

function replaceInvalidChars(input: string): string {
  let output = ''
  let lastWasUnderscore = false

  for (const char of input) {
    const code = char.charCodeAt(0)
    const isControl = code <= 0x1f || code === 0x7f
    if (isControl || INVALID_FILENAME_CHARS.has(char)) {
      if (!lastWasUnderscore) {
        output += '_'
        lastWasUnderscore = true
      }
    } else {
      output += char
      lastWasUnderscore = false
    }
  }

  return output
}

/** File systems allow 255 bytes, and one Arabic letter takes two. The server uses the same limit. */
const MAX_FILENAME_BYTES = 240

const byteLength = (text: string) => new TextEncoder().encode(text).length

/** Shorten a name that is too long to save, keeping its extension and never splitting a letter. */
function limitFilenameBytes(name: string): string {
  if (byteLength(name) <= MAX_FILENAME_BYTES) {
    return name
  }

  const suffix = /\.[^.]{1,16}$/.exec(name)?.[0] ?? ''
  const letters = [...name.slice(0, name.length - suffix.length)]
  while (byteLength(letters.join('') + suffix) > MAX_FILENAME_BYTES) {
    letters.pop()
  }

  return letters.join('') + suffix
}

/**
 * Produce a safe single-segment filename mirroring the backend FilenameSanitizer rules.
 */
export function sanitizeFilename(rawName: string, fallback: string): string {
  const base = rawName.replace(/\\/g, '/').trim().split('/').pop() ?? ''
  const cleaned = replaceInvalidChars(base).replace(/^[.\s]+|[.\s]+$/g, '')

  return cleaned && cleaned !== '.' && cleaned !== '..' ? limitFilenameBytes(cleaned) : fallback
}

/**
 * Compute a smart default output filename based on operation mode and detected container metadata.
 */
export function computeDefaultOutputName(
  originalName: string,
  mode: OperationMode,
  encryptedExt: string,
  restoredExt = '',
): string {
  const safeName = sanitizeFilename(originalName, 'file')

  if (mode === 'encrypt') {
    return limitFilenameBytes(`${safeName}.${encryptedExt}`)
  }

  const suffix = `.${encryptedExt.toLowerCase()}`
  if (safeName.toLowerCase().endsWith(suffix) && safeName.length > suffix.length) {
    const stripped = safeName.slice(0, -suffix.length)
    const hasExt = getFileExtension(stripped) !== ''

    if (!hasExt && restoredExt) {
      return `${stripped}.${restoredExt}`
    }

    return stripped
  }

  const base = safeName.replace(/\.[^.]+$/, '') || 'decrypted'
  return restoredExt ? `${base}.${restoredExt}` : `${base}.dec`
}

/**
 * Safely decode a URI-encoded filename returned in an HTTP response header.
 */
export function decodeHeaderFilename(encoded: string | null, fallback: string): string {
  if (!encoded) {
    return fallback
  }

  try {
    return decodeURIComponent(encoded)
  } catch {
    return fallback
  }
}
