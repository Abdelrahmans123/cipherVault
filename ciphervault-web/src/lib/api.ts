import type {
  ApiWorkspaceConfig,
  InspectResponse,
  OperationMode,
  WorkspaceConfig,
} from '../types/encryption'

export const HEADER_SLICE_BYTES = 128

export const SERVER_UNREACHABLE_MESSAGE =
  'The encryption server is not responding. Check that it is running, then try again.'

export const FILE_UNREADABLE_MESSAGE =
  'This file can no longer be read. It may have been changed or moved. Please choose it again.'

const API_BASE = (import.meta.env.VITE_API_BASE_URL ?? '').replace(/\/+$/, '')

function buildUrl(path: string): string {
  return `${API_BASE}${path}`
}

/**
 * Fetch runtime cipher and upload-limit configuration from the Laravel backend.
 */
export async function fetchWorkspaceConfig(signal?: AbortSignal): Promise<WorkspaceConfig> {
  const response = await fetch(buildUrl('/api/config'), {
    method: 'GET',
    headers: { Accept: 'application/json' },
    signal,
  })

  if (!response.ok) {
    throw new Error(`Unable to load workspace configuration (HTTP ${response.status}).`)
  }

  const data = (await response.json()) as ApiWorkspaceConfig

  return {
    cipher: data.cipher,
    encryptedExtension: data.encrypted_extension,
    iterations: data.iterations,
    chunkSizeBytes: data.chunk_size_bytes,
    maxUploadKb: data.max_upload_kb,
    maxUploadBytes: data.max_upload_bytes,
    maxEncryptedUploadBytes: data.max_encrypted_upload_bytes,
  }
}

/**
 * Upload only the leading 128 bytes of a file to detect our encrypted container header.
 */
export async function inspectFileHeader(
  file: File,
  signal?: AbortSignal,
): Promise<InspectResponse | null> {
  if (file.size < 60) {
    return null
  }

  const formData = new FormData()
  formData.append('header', file.slice(0, HEADER_SLICE_BYTES), 'header.bin')

  const response = await fetch(buildUrl('/api/inspect'), {
    method: 'POST',
    headers: { Accept: 'application/json' },
    body: formData,
    signal,
  })

  if (!response.ok) {
    return null
  }

  return (await response.json()) as InspectResponse
}

export interface ProcessFilePayload {
  operation: OperationMode
  file: File
  passphrase: string
  passphraseConfirmation?: string
  outputFilename: string
}

export interface ProcessedFile {
  blob: Blob
  header: (name: string) => string | null
}

/**
 * Submit a file to the Laravel OpenSSL endpoint, reporting upload progress from 0 to 1.
 * Rejects with a human-readable Error when validation or cryptography fails.
 *
 * Uses XMLHttpRequest because fetch() cannot report how much has been uploaded.
 */
export function submitProcessFile(
  payload: ProcessFilePayload,
  onUploadProgress: (fraction: number) => void,
): Promise<ProcessedFile> {
  const formData = new FormData()
  formData.append('operation', payload.operation)
  formData.append('file', payload.file, payload.file.name)
  formData.append('passphrase', payload.passphrase)

  if (payload.operation === 'encrypt' && payload.passphraseConfirmation !== undefined) {
    formData.append('passphrase_confirmation', payload.passphraseConfirmation)
  }

  formData.append('output_filename', payload.outputFilename)

  return new Promise((resolve, reject) => {
    const request = new XMLHttpRequest()
    request.open('POST', buildUrl('/api/process'))
    request.responseType = 'blob'
    request.setRequestHeader('Accept', 'application/json')

    request.upload.addEventListener('progress', (event) => {
      if (event.lengthComputable) {
        onUploadProgress(event.loaded / event.total)
      }
    })
    request.upload.addEventListener('load', () => onUploadProgress(1))
    request.addEventListener('error', async () => {
      // The browser reports the same error for a dead server and for a file it can no longer read.
      const readable = await canRead(payload.file)
      reject(new Error(readable ? SERVER_UNREACHABLE_MESSAGE : FILE_UNREADABLE_MESSAGE))
    })
    request.addEventListener('load', async () => {
      const blob = request.response as Blob
      if (request.status >= 200 && request.status < 300) {
        resolve({ blob, header: (name) => request.getResponseHeader(name) })
        return
      }
      reject(new Error(await readErrorMessage(request.status, blob)))
    })
    request.send(formData)
  })
}

async function canRead(file: File): Promise<boolean> {
  try {
    await file.slice(0, 1).arrayBuffer()
    return true
  } catch {
    return false
  }
}

async function readErrorMessage(status: number, body: Blob): Promise<string> {
  if (status === 413) {
    return 'The selected file is larger than the server allows (post_max_size limit).'
  }

  // The API always answers in JSON, so a 5xx page without it comes from a proxy in front of a dead API.
  const fallback =
    status >= 500 ? SERVER_UNREACHABLE_MESSAGE : `Operation failed (HTTP ${status}).`
  try {
    const payload = JSON.parse(await body.text()) as {
      message?: string
      errors?: Record<string, string[]>
    }
    return Object.values(payload.errors ?? {})[0]?.[0] || payload.message || fallback
  } catch {
    return fallback
  }
}
