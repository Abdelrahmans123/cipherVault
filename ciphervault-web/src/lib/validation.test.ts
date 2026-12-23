import { expect, it } from 'vitest'
import { validateSubmission, type SubmissionInput } from './validation'

const valid: SubmissionInput = {
  mode: 'encrypt',
  file: new File(['0123456789'], 'a.txt'),
  passphrase: 'LongEnough1',
  passphraseConfirm: 'LongEnough1',
  maxUploadBytes: 10,
}

it('accepts a valid submission, including a file exactly at the limit', () => {
  expect(validateSubmission(valid)).toBeNull()
})

it.each<[string, Partial<SubmissionInput>, string, string | undefined]>([
  ['no file', { file: null }, 'select a file', undefined],
  ['a file over the limit', { maxUploadBytes: 9 }, 'exceeds the server upload limit', undefined],
  ['no passphrase', { passphrase: '' }, 'enter a passphrase', 'passphrase'],
  ['a short passphrase', { passphrase: 'short' }, 'at least 8 characters', 'passphrase'],
  ['a mismatch', { passphraseConfirm: 'other' }, 'does not match', 'confirm'],
])('rejects %s', (_case, change, message, field) => {
  const error = validateSubmission({ ...valid, ...change })

  expect(error?.message).toContain(message)
  expect(error?.field).toBe(field)
})

it('does not apply the length and confirmation rules when decrypting', () => {
  const input = { ...valid, mode: 'decrypt' as const, passphrase: 'old', passphraseConfirm: '' }

  expect(validateSubmission(input)).toBeNull()
})

it('leaves the size check to the server while the limit is unknown', () => {
  expect(validateSubmission({ ...valid, maxUploadBytes: 0 })).toBeNull()
})
