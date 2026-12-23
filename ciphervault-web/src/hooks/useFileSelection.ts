import { useEffect, useRef, useState } from 'react'
import { inspectFileHeader } from '../lib/api'
import { computeDefaultOutputName } from '../lib/file'
import type { EncryptedHeaderInfo, OperationMode } from '../types/encryption'

/**
 * Track the chosen file, the operation, and the output name.
 *
 * The output name is derived from the file until the user types their own, so it
 * always follows changes of file, mode, or detected header.
 */
export function useFileSelection(encryptedExtension: string) {
  const [file, setFile] = useState<File | null>(null)
  const [mode, setMode] = useState<OperationMode>('encrypt')
  const [detectedHeader, setDetectedHeader] = useState<EncryptedHeaderInfo | null>(null)
  const [customName, setCustomName] = useState<string | null>(null)
  // Once the user picks an action, detection no longer overrides it.
  const modeChosenRef = useRef(false)
  const inspectAbortRef = useRef<AbortController | null>(null)

  useEffect(() => () => inspectAbortRef.current?.abort(), [])

  const defaultName = file
    ? computeDefaultOutputName(
        file.name,
        mode,
        encryptedExtension,
        detectedHeader?.extension ?? '',
      )
    : ''

  const applyDetectedMode = (detectedMode: OperationMode) => {
    if (!modeChosenRef.current) {
      setMode(detectedMode)
    }
  }

  const selectFile = (nextFile: File | null) => {
    inspectAbortRef.current?.abort()
    setFile(nextFile)
    setDetectedHeader(null)
    setCustomName(null)

    if (!nextFile) {
      applyDetectedMode('encrypt')
      return
    }

    const controller = new AbortController()
    inspectAbortRef.current = controller

    inspectFileHeader(nextFile, controller.signal)
      .then((payload) => {
        if (controller.signal.aborted) {
          return
        }

        const header = payload?.is_encrypted ? payload.header : null
        setDetectedHeader(header)
        applyDetectedMode(header ? 'decrypt' : 'encrypt')
      })
      .catch(() => {
        // Detection is a convenience; the user can still choose the mode by hand.
      })
  }

  const changeMode = (nextMode: OperationMode) => {
    modeChosenRef.current = true
    setMode(nextMode)
  }

  return {
    file,
    mode,
    detectedHeader,
    defaultName,
    outputName: customName ?? defaultName,
    selectFile,
    changeMode,
    changeOutputName: setCustomName,
    resetOutputName: () => setCustomName(null),
  }
}
