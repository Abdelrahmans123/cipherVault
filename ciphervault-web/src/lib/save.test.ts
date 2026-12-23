import { expect, it, vi } from 'vitest'
import { discardEmptyFile, pickSaveLocation } from './save'

function fakeHandle(size: number) {
  const remove = vi.fn(async () => {})
  const handle = { getFile: async () => ({ size }), remove }
  return { handle: handle as unknown as FileSystemFileHandle, remove }
}

it('reports a cancelled Save As dialog', async () => {
  vi.stubGlobal('showSaveFilePicker', async () => {
    throw new DOMException('closed', 'AbortError')
  })

  expect(await pickSaveLocation('a.enc')).toBe('cancelled')
})

it('falls back to a download when the dialog is unavailable or blocked', async () => {
  expect(await pickSaveLocation('a.enc')).toBeNull()

  vi.stubGlobal('showSaveFilePicker', async () => {
    throw new DOMException('blocked', 'SecurityError')
  })
  expect(await pickSaveLocation('a.enc')).toBeNull()
})

it('removes only an empty file after a failure', async () => {
  const empty = fakeHandle(0)
  const written = fakeHandle(5)

  await discardEmptyFile(empty.handle)
  await discardEmptyFile(written.handle)

  expect(empty.remove).toHaveBeenCalledOnce()
  expect(written.remove).not.toHaveBeenCalled()
})
