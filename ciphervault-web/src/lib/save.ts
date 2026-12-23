import type { SaveFilePickerWindow } from '../types/encryption'

export function supportsSavePicker(): boolean {
  return typeof (window as SaveFilePickerWindow).showSaveFilePicker === 'function'
}

/**
 * Open the system Save As dialog. Returns null when the browser has none, so the
 * caller falls back to a normal download.
 */
export async function pickSaveLocation(
  suggestedName: string,
): Promise<FileSystemFileHandle | 'cancelled' | null> {
  try {
    return (await (window as SaveFilePickerWindow).showSaveFilePicker?.({ suggestedName })) ?? null
  } catch (error) {
    return error instanceof DOMException && error.name === 'AbortError' ? 'cancelled' : null
  }
}

/** `remove()` is supported by Chromium but missing from the TypeScript DOM types. */
type RemovableFileHandle = FileSystemFileHandle & { remove?: () => Promise<void> }

/**
 * Write to the location picked in the Save As dialog, or fall back to a normal download.
 */
export async function saveBlob(
  blob: Blob,
  filename: string,
  fileHandle: FileSystemFileHandle | null,
): Promise<void> {
  if (fileHandle) {
    const writable = await fileHandle.createWritable()
    await writable.write(blob)
    await writable.close()
    return
  }

  const objectUrl = URL.createObjectURL(blob)
  const anchor = document.createElement('a')
  anchor.href = objectUrl
  anchor.download = filename
  document.body.appendChild(anchor)
  anchor.click()
  anchor.remove()
  window.setTimeout(() => URL.revokeObjectURL(objectUrl), 1000)
}

/**
 * The Save As dialog creates the file up front; remove it if the operation then failed.
 */
export async function discardEmptyFile(fileHandle: RemovableFileHandle | null): Promise<void> {
  try {
    if (fileHandle && (await fileHandle.getFile()).size === 0) {
      await fileHandle.remove?.()
    }
  } catch {
    // Not every browser can remove a picked file; an empty file is harmless.
  }
}
