import { useRef, useState, type FormEvent } from 'react'
import { About } from './components/About'
import { FileField } from './components/FileField'
import { FormRow } from './components/FormRow'
import {
  AlertMessage,
  ProgressMessage,
  ResultMessage,
  ServerUnreachableMessage,
} from './components/Messages'
import { ModeField } from './components/ModeField'
import { OutputField } from './components/OutputField'
import { PassphraseFields } from './components/PassphraseFields'
import { useFileProcessor } from './hooks/useFileProcessor'
import { useFileSelection } from './hooks/useFileSelection'
import { useTheme } from './hooks/useTheme'
import { useWorkspaceConfig } from './hooks/useWorkspaceConfig'
import { sanitizeFilename } from './lib/file'
import { supportsSavePicker } from './lib/save'
import { validateSubmission } from './lib/validation'
import type { OperationMode } from './types/encryption'

export default function App() {
  const { isDark, toggleTheme } = useTheme()
  const { config, apiStatus, retry } = useWorkspaceConfig()
  const selection = useFileSelection(config.encryptedExtension)
  const processor = useFileProcessor()
  const [passphrase, setPassphrase] = useState('')
  const [passphraseConfirm, setPassphraseConfirm] = useState('')
  const [formVersion, setFormVersion] = useState(0)

  const fileInputRef = useRef<HTMLInputElement | null>(null)
  const passphraseInputRef = useRef<HTMLInputElement | null>(null)
  const confirmInputRef = useRef<HTMLInputElement | null>(null)

  const { file, mode } = selection
  const maxUploadBytes = mode === 'encrypt' ? config.maxUploadBytes : config.maxEncryptedUploadBytes
  const { activeOperation, uploadFraction } = processor
  const busy = activeOperation !== null
  const isEncrypt = (activeOperation ?? mode) === 'encrypt'

  const handleBrowse = () => fileInputRef.current?.click()

  const handleFileSelected = (nextFile: File | null) => {
    // A disabled form still receives dropped files, so check here as well.
    if (busy) {
      return
    }

    processor.clearFeedback()
    selection.selectFile(nextFile)
    if (fileInputRef.current) {
      // Lets the same file be chosen again; the file itself is kept in state.
      fileInputRef.current.value = ''
    }
  }

  /** Changing the action by hand starts over. Automatic detection does not come through here. */
  const handleModeChange = (nextMode: OperationMode) => {
    handleFileSelected(null)
    selection.changeMode(nextMode)
    setPassphrase('')
    setPassphraseConfirm('')
    setFormVersion((version) => version + 1)
  }

  const handleSubmit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    if (busy) {
      return
    }

    const error = validateSubmission({
      mode,
      file,
      passphrase,
      passphraseConfirm,
      maxUploadBytes,
    })
    if (error || !file) {
      processor.clearFeedback()
      processor.setAlert({ type: 'error', message: error?.message ?? '' })
      const invalidInput = { passphrase: passphraseInputRef, confirm: confirmInputRef }
      if (error?.field) {
        invalidInput[error.field].current?.focus()
      }
      return
    }

    const outputFilename = sanitizeFilename(selection.outputName, selection.defaultName)
    if (outputFilename !== selection.outputName) {
      selection.changeOutputName(outputFilename)
    }

    await processor.processFile({
      operation: mode,
      file,
      passphrase,
      passphraseConfirmation: isEncrypt ? passphraseConfirm : undefined,
      outputFilename,
    })
  }

  const idleLabel = isEncrypt ? 'Encrypt and save' : 'Decrypt and save'
  const processingLabel = isEncrypt ? 'Encrypting' : 'Decrypting'
  const busyLabel = uploadFraction === null ? 'Choose where to save' : processingLabel

  return (
    <div className="page">
      <header className="page-header">
        <h1>CipherVault</h1>
        <button type="button" className="link" onClick={toggleTheme}>
          {isDark ? 'Light mode' : 'Dark mode'}
        </button>
      </header>

      <main>
        {apiStatus === 'unreachable' && <ServerUnreachableMessage onRetry={retry} />}

        <form className="sheet" onSubmit={handleSubmit} noValidate>
          {/* Locked while processing so the form always matches the running operation. */}
          <fieldset disabled={busy}>
            <FormRow label="Action">
              <ModeField mode={mode} onChange={handleModeChange} />
            </FormRow>

            <FormRow label="File" htmlFor="file-input">
              {/* Skipped by Tab because it is invisible; the visible buttons open it instead. */}
              <input
                ref={fileInputRef}
                type="file"
                id="file-input"
                tabIndex={-1}
                className="visually-hidden"
                onChange={(event) => handleFileSelected(event.target.files?.[0] ?? null)}
              />
              <FileField
                mode={mode}
                file={file}
                detectedHeader={selection.detectedHeader}
                maxUploadBytes={maxUploadBytes}
                onBrowse={handleBrowse}
                onDrop={handleFileSelected}
                onRemove={() => handleFileSelected(null)}
              />
            </FormRow>

            {/* A new key also hides a passphrase that was being shown. */}
            <PassphraseFields
              key={formVersion}
              mode={mode}
              passphrase={passphrase}
              passphraseConfirm={passphraseConfirm}
              passphraseInputRef={passphraseInputRef}
              confirmInputRef={confirmInputRef}
              onPassphraseChange={setPassphrase}
              onConfirmChange={setPassphraseConfirm}
              onCopyError={() =>
                processor.setAlert({
                  type: 'info',
                  message: 'Copying was blocked. Select the passphrase and copy it yourself.',
                })
              }
            />

            <FormRow label="Save as" htmlFor="output-filename">
              <OutputField
                outputFilename={selection.outputName}
                isDefault={selection.outputName === selection.defaultName}
                supportsFilePicker={supportsSavePicker()}
                onFilenameChange={selection.changeOutputName}
                onReset={selection.resetOutputName}
              />
            </FormRow>
          </fieldset>

          <div className="actions">
            <div className="feedback">
              {processor.alert && <AlertMessage alert={processor.alert} />}
              {processor.result && <ResultMessage result={processor.result} />}
              {activeOperation && uploadFraction !== null && (
                <ProgressMessage fraction={uploadFraction} operation={activeOperation} />
              )}
            </div>
            <button type="submit" className="primary" disabled={busy}>
              {busy ? busyLabel : idleLabel}
            </button>
          </div>
        </form>

        <About config={config} />
      </main>
    </div>
  )
}
