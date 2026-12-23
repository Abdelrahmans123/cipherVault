import { useRef, useState } from 'react'
import { submitProcessFile, type ProcessedFile, type ProcessFilePayload } from '../lib/api'
import { decodeHeaderFilename } from '../lib/file'
import { discardEmptyFile, pickSaveLocation, saveBlob } from '../lib/save'
import type { AlertState, OperationMode, ProcessResult } from '../types/encryption'

/**
 * Run one encrypt or decrypt operation: pick a location, upload, then save the result.
 */
export function useFileProcessor() {
  /** The running operation, or null when idle. */
  const [activeOperation, setActiveOperation] = useState<OperationMode | null>(null)
  /** Null until the upload starts, i.e. while the Save As dialog is open. */
  const [uploadFraction, setUploadFraction] = useState<number | null>(null)
  // State only updates on the next render, too late to stop the second click of a double-click.
  const runningRef = useRef(false)
  const [alert, setAlert] = useState<AlertState | null>(null)
  const [result, setResult] = useState<ProcessResult | null>(null)

  const clearFeedback = () => {
    setAlert(null)
    setResult(null)
  }

  const processFile = async (payload: ProcessFilePayload) => {
    if (runningRef.current) {
      return
    }

    runningRef.current = true
    setActiveOperation(payload.operation)
    clearFeedback()

    try {
      await runOperation(payload)
    } finally {
      runningRef.current = false
      setActiveOperation(null)
      setUploadFraction(null)
    }
  }

  const runOperation = async (payload: ProcessFilePayload) => {
    // Browsers only open the Save As dialog in direct response to a click, so ask before uploading.
    const location = await pickSaveLocation(payload.outputFilename)
    if (location === 'cancelled') {
      setAlert({ type: 'info', message: 'Save cancelled. Nothing was processed or saved.' })
      return
    }

    const requestedName = location?.name || payload.outputFilename
    setUploadFraction(0)

    try {
      const response = await submitProcessFile(
        { ...payload, outputFilename: requestedName },
        setUploadFraction,
      )
      const filename =
        location?.name ||
        decodeHeaderFilename(response.header('X-Output-Filename'), requestedName)

      await saveBlob(response.blob, filename, location)
      setResult(describeResult(payload, response, filename, location !== null))
    } catch (error) {
      await discardEmptyFile(location)
      setAlert({
        type: 'error',
        message: error instanceof Error ? error.message : 'The file could not be processed.',
      })
    }
  }

  return { activeOperation, uploadFraction, alert, result, setAlert, clearFeedback, processFile }
}

function describeResult(
  payload: ProcessFilePayload,
  response: ProcessedFile,
  filename: string,
  savedViaPicker: boolean,
): ProcessResult {
  return {
    operation: payload.operation,
    filename,
    outputSize: response.blob.size,
    durationMs: response.header('X-Processing-Time-Ms') || '0',
    savedViaPicker,
  }
}
