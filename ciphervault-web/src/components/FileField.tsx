import { useState, type DragEvent } from 'react'
import { formatBytes, getFileExtension } from '../lib/file'
import type { EncryptedHeaderInfo, OperationMode } from '../types/encryption'

interface FileFieldProps {
  mode: OperationMode
  file: File | null
  detectedHeader: EncryptedHeaderInfo | null
  maxUploadBytes: number
  onBrowse: () => void
  onDrop: (file: File) => void
  onRemove: () => void
}

/** Shows either the prompt to choose a file or the details of the chosen one. Accepts drops in both cases. */
export function FileField(props: FileFieldProps) {
  const { file, maxUploadBytes, onBrowse, onDrop } = props
  const [isDragging, setIsDragging] = useState(false)

  const handleDragOver = (event: DragEvent) => {
    event.preventDefault()
    setIsDragging(true)
  }

  const handleDrop = (event: DragEvent) => {
    event.preventDefault()
    setIsDragging(false)
    const droppedFile = event.dataTransfer.files[0]
    if (droppedFile) {
      onDrop(droppedFile)
    }
  }

  return (
    <div
      className={isDragging ? 'file dragging' : 'file'}
      onDragOver={handleDragOver}
      onDragLeave={() => setIsDragging(false)}
      onDrop={handleDrop}
    >
      {file ? (
        <FileDetails {...props} file={file} />
      ) : (
        <p className="file-prompt">
          <button type="button" onClick={onBrowse}>
            Choose file
          </button>
          <span>
            or drop it here
            {maxUploadBytes > 0 && `, up to ${formatBytes(maxUploadBytes)}`}
          </span>
        </p>
      )}
    </div>
  )
}

function FileDetails({
  mode,
  file,
  detectedHeader,
  maxUploadBytes,
  onBrowse,
  onRemove,
}: FileFieldProps & { file: File }) {
  const extension = getFileExtension(file.name)

  return (
    <>
      <table className="file-details">
        <tbody>
          <tr>
            <th scope="row">Name</th>
            <td>{file.name}</td>
          </tr>
          <tr>
            <th scope="row">Size</th>
            <td>
              {formatBytes(file.size)}
              {file.size >= 1024 && ` (${file.size.toLocaleString()} bytes)`}
            </td>
          </tr>
          <tr>
            <th scope="row">Extension</th>
            <td>{extension ? `.${extension}` : 'None'}</td>
          </tr>
          <tr>
            <th scope="row">Modified</th>
            <td>{new Date(file.lastModified).toLocaleString()}</td>
          </tr>
        </tbody>
      </table>

      {detectedHeader && (
        <p className="hint">
          {mode === 'encrypt'
            ? 'This file is already encrypted. Encrypting it again means decrypting it twice.'
            : 'This file was encrypted with CipherVault.'}
          {mode === 'decrypt' &&
            detectedHeader.extension &&
            ` The original was a .${detectedHeader.extension} file.`}
        </p>
      )}
      {maxUploadBytes > 0 && file.size > maxUploadBytes && (
        <p className="hint problem">
          Too large. The server accepts files up to {formatBytes(maxUploadBytes)}.
        </p>
      )}

      <p className="links">
        <button type="button" className="link" onClick={onBrowse}>
          Choose another
        </button>
        <button type="button" className="link" onClick={onRemove}>
          Remove
        </button>
      </p>
    </>
  )
}
