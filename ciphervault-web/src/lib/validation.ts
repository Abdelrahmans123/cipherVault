import { formatBytes } from './file'
import type { OperationMode } from '../types/encryption'

export const MIN_PASSPHRASE_LENGTH = 8

export interface SubmissionInput {
  mode: OperationMode
  file: File | null
  passphrase: string
  passphraseConfirm: string
  /** 0 means the limit is not known yet, so the server decides. */
  maxUploadBytes: number
}

export interface ValidationError {
  message: string
  field?: 'passphrase' | 'confirm'
}

/**
 * Check a submission before uploading. The server repeats these checks.
 */
export function validateSubmission({
  mode,
  file,
  passphrase,
  passphraseConfirm,
  maxUploadBytes,
}: SubmissionInput): ValidationError | null {
  if (!file) {
    return { message: 'Please select a file from your computer first.' }
  }
  if (maxUploadBytes > 0 && file.size > maxUploadBytes) {
    return {
      message: `The selected file exceeds the server upload limit of ${formatBytes(maxUploadBytes)}.`,
    }
  }
  if (!passphrase) {
    return { message: 'Please enter a passphrase.', field: 'passphrase' }
  }
  if (mode === 'encrypt' && passphrase.length < MIN_PASSPHRASE_LENGTH) {
    return {
      message: `Passphrases for encryption must be at least ${MIN_PASSPHRASE_LENGTH} characters long.`,
      field: 'passphrase',
    }
  }
  if (mode === 'encrypt' && passphrase !== passphraseConfirm) {
    return { message: 'The passphrase confirmation does not match.', field: 'confirm' }
  }

  return null
}
