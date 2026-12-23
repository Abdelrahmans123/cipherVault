import { expect, it } from 'vitest'
import { evaluatePassphraseStrength, generateStrongPassphrase } from './passphrase'

it.each([
  ['', 0],
  ['Ab1!', 1],
  ['aaaaaaaa', 2],
  ['Abcdefgh1', 3],
  ['Abcdefgh1234!xyz', 4],
])('scores %j as %d', (passphrase, score) => {
  expect(evaluatePassphraseStrength(passphrase).score).toBe(score)
})

it('generates a different passphrase of the requested length each time', () => {
  const first = generateStrongPassphrase(24)

  expect(first).toHaveLength(24)
  expect(generateStrongPassphrase(24)).not.toBe(first)
})
