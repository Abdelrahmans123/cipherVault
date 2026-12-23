import { useEffect, useRef, useState, type RefObject } from 'react'
import { evaluatePassphraseStrength, generateStrongPassphrase } from '../lib/passphrase'
import type { OperationMode } from '../types/encryption'
import { FormRow } from './FormRow'

interface PassphraseFieldsProps {
  mode: OperationMode
  passphrase: string
  passphraseConfirm: string
  passphraseInputRef: RefObject<HTMLInputElement | null>
  confirmInputRef: RefObject<HTMLInputElement | null>
  onPassphraseChange: (value: string) => void
  onConfirmChange: (value: string) => void
  onCopyError: () => void
}

export function PassphraseFields({
  mode,
  passphrase,
  passphraseConfirm,
  passphraseInputRef,
  confirmInputRef,
  onPassphraseChange,
  onConfirmChange,
  onCopyError,
}: PassphraseFieldsProps) {
  const isEncrypt = mode === 'encrypt'
  const [revealed, setRevealed] = useState(false)
  const [copied, setCopied] = useState(false)
  const copyTimerRef = useRef<number | undefined>(undefined)

  useEffect(() => () => window.clearTimeout(copyTimerRef.current), [])

  const handleGenerate = () => {
    const generated = generateStrongPassphrase()
    onPassphraseChange(generated)
    onConfirmChange(generated)
    setRevealed(true)
  }

  const handleCopy = async () => {
    try {
      await navigator.clipboard.writeText(passphrase)
      setCopied(true)
      window.clearTimeout(copyTimerRef.current)
      copyTimerRef.current = window.setTimeout(() => setCopied(false), 1500)
    } catch {
      onCopyError()
    }
  }

  return (
    <>
      <FormRow label="Passphrase" htmlFor="passphrase">
        <div className="input-group">
          <input
            ref={passphraseInputRef}
            type={revealed ? 'text' : 'password'}
            id="passphrase"
            autoComplete={isEncrypt ? 'new-password' : 'current-password'}
            aria-describedby={isEncrypt ? 'passphrase-strength' : undefined}
            value={passphrase}
            onChange={(event) => onPassphraseChange(event.target.value)}
          />
          <button type="button" aria-pressed={revealed} onClick={() => setRevealed(!revealed)}>
            {revealed ? 'Hide' : 'Show'}
          </button>
        </div>
        {isEncrypt && (
          <div className="under-input">
            <span id="passphrase-strength" className="hint">
              {evaluatePassphraseStrength(passphrase).label}
            </span>
            <span className="links">
              <button type="button" className="link" onClick={handleGenerate}>
                Generate one
              </button>
              {passphrase && (
                <button type="button" className="link" onClick={handleCopy}>
                  {copied ? 'Copied' : 'Copy'}
                </button>
              )}
            </span>
          </div>
        )}
      </FormRow>

      {isEncrypt && (
        <FormRow label="Repeat it" htmlFor="passphrase-confirm">
          <input
            ref={confirmInputRef}
            type={revealed ? 'text' : 'password'}
            id="passphrase-confirm"
            autoComplete="new-password"
            value={passphraseConfirm}
            onChange={(event) => onConfirmChange(event.target.value)}
          />
          <p className="hint">There is no way to recover a file if you forget the passphrase.</p>
        </FormRow>
      )}
    </>
  )
}
