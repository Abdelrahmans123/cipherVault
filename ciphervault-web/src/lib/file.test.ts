import { describe, expect, it } from 'vitest'
import {
  computeDefaultOutputName,
  decodeHeaderFilename,
  formatBytes,
  getFileExtension,
  sanitizeFilename,
} from './file'

describe('formatBytes', () => {
  it.each([
    [0, '0 B'],
    [-5, '0 B'],
    [512, '512 B'],
    [1024, '1 KB'],
    [95_000_000, '90.6 MB'],
    [1024 ** 3, '1 GB'],
  ])('formats %d as %s', (bytes, expected) => {
    expect(formatBytes(bytes)).toBe(expected)
  })
})

describe('getFileExtension', () => {
  it.each([
    ['Report.PDF', 'pdf'],
    ['archive.tar.gz', 'gz'],
    ['README', ''],
    ['.env', ''],
    ['trailing.', ''],
  ])('reads %s as "%s"', (name, expected) => {
    expect(getFileExtension(name)).toBe(expected)
  })
})

// These cases match tests/Unit/FilenameSanitizerTest.php so both sides stay in agreement.
describe('sanitizeFilename', () => {
  it.each([
    ['../../etc/passwd', 'passwd'],
    ['C:\\secret\\..\\report.pdf', 'report.pdf'],
    ['bad\r\nname.txt', 'bad_name.txt'],
    ['a<b>c:d|e?f*.enc', 'a_b_c_d_e_f_.enc'],
    ['   ', 'fallback.bin'],
    ['..', 'fallback.bin'],
    ['تقرير-سري.pdf.enc', 'تقرير-سري.pdf.enc'],
  ])('turns %j into %s', (name, expected) => {
    expect(sanitizeFilename(name, 'fallback.bin')).toBe(expected)
  })
})

describe('long names', () => {
  it.each(['a', 'ت', '字'])('are cut to 240 bytes of %s without losing the extension', (letter) => {
    const name = sanitizeFilename(`${letter.repeat(300)}.pdf`, 'x')
    const bytes = new TextEncoder().encode(name).length

    expect(bytes).toBeLessThanOrEqual(240)
    expect(bytes).toBeGreaterThan(230)
    expect(name).toMatch(/\.pdf$/)
    expect(computeDefaultOutputName(name, 'encrypt', 'enc')).toMatch(/\.enc$/)
  })
})

describe('computeDefaultOutputName', () => {
  it('adds the encrypted extension when encrypting', () => {
    expect(computeDefaultOutputName('report.pdf', 'encrypt', 'enc')).toBe('report.pdf.enc')
  })

  it.each([
    ['report.pdf.enc', '', 'report.pdf'],
    ['renamed.enc', 'docx', 'renamed.docx'],
    ['archive.vault', 'zip', 'archive.zip'],
    ['unknown.bin', '', 'unknown.dec'],
  ])('restores %s with stored extension "%s" as %s', (name, storedExtension, expected) => {
    expect(computeDefaultOutputName(name, 'decrypt', 'enc', storedExtension)).toBe(expected)
  })
})

describe('decodeHeaderFilename', () => {
  it('decodes names and falls back when they are missing or malformed', () => {
    expect(decodeHeaderFilename('my%20file.txt', 'x')).toBe('my file.txt')
    expect(decodeHeaderFilename(null, 'x')).toBe('x')
    expect(decodeHeaderFilename('%E0%A4%A', 'x')).toBe('x')
  })
})
