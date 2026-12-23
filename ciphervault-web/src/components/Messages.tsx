import { SERVER_UNREACHABLE_MESSAGE } from '../lib/api'
import { formatBytes } from '../lib/file'
import type { AlertState, OperationMode, ProcessResult } from '../types/encryption'

export function AlertMessage({ alert }: { alert: AlertState }) {
  return (
    <p role="alert" className={`message ${alert.type}`}>
      {alert.message}
    </p>
  )
}

export function ServerUnreachableMessage({ onRetry }: { onRetry: () => void }) {
  return (
    <p role="alert" className="message error">
      {SERVER_UNREACHABLE_MESSAGE}{' '}
      <button type="button" className="link" onClick={onRetry}>
        Try again
      </button>
    </p>
  )
}

export function ResultMessage({ result }: { result: ProcessResult }) {
  const action = result.operation === 'encrypt' ? 'Encrypted' : 'Decrypted'
  const destination = result.savedViaPicker ? 'saved as' : 'downloaded as'
  const seconds = (Number(result.durationMs) / 1000).toFixed(1)

  return (
    <p role="status" className="message success">
      {action} and {destination} <strong>{result.filename}</strong> ({formatBytes(result.outputSize)},{' '}
      {seconds} s).
    </p>
  )
}

interface ProgressMessageProps {
  /** Upload progress from 0 to 1; at 1 the server is processing the file. */
  fraction: number
  operation: OperationMode
}

export function ProgressMessage({ fraction, operation }: ProgressMessageProps) {
  const percent = Math.round(fraction * 100)
  const processingLabel = operation === 'encrypt' ? 'Encrypting' : 'Checking and decrypting'

  return (
    <div className="progress">
      <progress aria-label="Upload" max={100} value={percent} />
      <span>{percent < 100 ? `Uploading, ${percent}%` : processingLabel}</span>
    </div>
  )
}
