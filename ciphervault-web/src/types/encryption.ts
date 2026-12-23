export type OperationMode = 'encrypt' | 'decrypt'

export interface WorkspaceConfig {
  cipher: string
  encryptedExtension: string
  iterations: number
  chunkSizeBytes: number
  maxUploadKb: number
  maxUploadBytes: number
  /** Slightly larger, because encryption adds a header and a signature. */
  maxEncryptedUploadBytes: number
}

export interface ApiWorkspaceConfig {
  cipher: string
  encrypted_extension: string
  iterations: number
  chunk_size_bytes: number
  max_upload_kb: number
  max_upload_bytes: number
  max_encrypted_upload_bytes: number
}

export interface EncryptedHeaderInfo {
  version: number
  cipher: string
  iterations: number
  extension: string
}

export interface InspectResponse {
  is_encrypted: boolean
  header: EncryptedHeaderInfo | null
}

export interface ProcessResult {
  operation: OperationMode
  filename: string
  outputSize: number
  durationMs: string
  savedViaPicker: boolean
}

export interface AlertState {
  type: 'error' | 'info'
  message: string
}

export interface PassphraseStrength {
  score: 0 | 1 | 2 | 3 | 4
  label: string
}

export interface SaveFilePickerWindow extends Window {
  showSaveFilePicker?: (options?: {
    suggestedName?: string
  }) => Promise<FileSystemFileHandle>
}

/** Used until the server answers. A zero upload limit means "not known yet". */
export const DEFAULT_WORKSPACE_CONFIG: WorkspaceConfig = {
  cipher: 'AES-256-CBC',
  encryptedExtension: 'enc',
  iterations: 600_000,
  chunkSizeBytes: 1024 * 1024,
  maxUploadKb: 0,
  maxUploadBytes: 0,
  maxEncryptedUploadBytes: 0,
}
