import { act } from 'react'
import { createRoot, type Root } from 'react-dom/client'
import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import App from './App'

const serverConfig = {
  cipher: 'AES-256-CBC',
  encrypted_extension: 'enc',
  iterations: 600_000,
  chunk_size_bytes: 1_048_576,
  max_upload_kb: 1024,
  max_upload_bytes: 1_048_576,
  max_encrypted_upload_bytes: 1_049_600,
}
const encryptedHeader = { version: 1, cipher: 'AES-256-CBC', iterations: 600_000, extension: 'pdf' }

let root: Root
let page: HTMLElement
let apiIsUp: boolean
let fileIsEncrypted: boolean
/** What the fake server answers to /api/process. */
let processReply: { status: number; body: string }
/** Makes the upload itself fail, before any answer arrives. */
let uploadFails: boolean
let sentForms: FormData[]
let savedContent: Blob | null

/** Stands in for XMLHttpRequest, which the app needs for upload progress. */
class FakeRequest extends EventTarget {
  upload = new EventTarget()
  responseType = ''
  status = 0
  response: Blob | null = null
  open() {}
  setRequestHeader() {}
  getResponseHeader(name: string) {
    return name === 'X-Output-Filename' ? 'server-name.enc' : null
  }
  send(form: FormData) {
    sentForms.push(form)
    if (uploadFails) {
      this.dispatchEvent(new Event('error'))
      return
    }
    this.status = processReply.status
    this.response = new Blob([processReply.body])
    this.upload.dispatchEvent(new Event('load'))
    this.dispatchEvent(new Event('load'))
  }
}

async function fakeFetch(url: string) {
  if (!apiIsUp) {
    return new Response('Bad gateway', { status: 502 })
  }
  return url.endsWith('/config')
    ? Response.json(serverConfig)
    : Response.json({
        is_encrypted: fileIsEncrypted,
        header: fileIsEncrypted ? encryptedHeader : null,
      })
}

const find = <T extends Element>(selector: string) => page.querySelector<T>(selector)!
const button = (label: string) =>
  [...page.querySelectorAll('button')].find((el) => el.textContent?.includes(label))!
const modeInput = (mode: string) => find<HTMLInputElement>(`input[value=${mode}]`)
const click = (label: string) => act(async () => button(label).click())

async function type(selector: string, value: string) {
  const input = find<HTMLInputElement>(selector)
  // React ignores direct assignments to `value`, so call the native setter.
  Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(input, value)
  await act(async () => input.dispatchEvent(new Event('input', { bubbles: true })))
}

async function chooseFile(name: string) {
  const input = find<HTMLInputElement>('#file-input')
  const file = new File(['x'.repeat(100)], name)
  Object.defineProperty(input, 'files', { value: [file], configurable: true })
  await act(async () => input.dispatchEvent(new Event('change', { bubbles: true })))
}

async function renderApp() {
  page = document.body.appendChild(document.createElement('div'))
  root = createRoot(page)
  await act(async () => root.render(<App />))
}

beforeEach(() => {
  apiIsUp = true
  fileIsEncrypted = false
  processReply = { status: 200, body: 'processed bytes' }
  uploadFails = false
  sentForms = []
  savedContent = null
  vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true)
  vi.stubGlobal('fetch', fakeFetch)
  vi.stubGlobal('XMLHttpRequest', FakeRequest)
  vi.stubGlobal('showSaveFilePicker', async ({ suggestedName }: { suggestedName: string }) => ({
    name: suggestedName,
    getFile: async () => ({ size: savedContent?.size ?? 0 }),
    createWritable: async () => ({
      write: async (blob: Blob) => {
        savedContent = blob
      },
      close: async () => {},
    }),
  }))
})

afterEach(async () => {
  await act(async () => root.unmount())
  page.remove()
})

it('shows the name, size and extension of the chosen file', async () => {
  await renderApp()
  await chooseFile('quarterly-report.PDF')

  expect(find('.file-details').textContent).toContain('quarterly-report.PDF')
  expect(find('.file-details').textContent).toContain('100 B')
  expect(find('.file-details').textContent).toContain('Extension.pdf')
})

it('encrypts a file and saves it under the chosen name', async () => {
  await renderApp()
  await chooseFile('report.pdf')
  await type('#passphrase', 'LongEnough1')
  await type('#passphrase-confirm', 'LongEnough1')
  await type('#output-filename', 'my-report.enc')
  await click('Encrypt and save')

  expect(sentForms[0].get('operation')).toBe('encrypt')
  expect(sentForms[0].get('output_filename')).toBe('my-report.enc')
  expect(savedContent?.size).toBe('processed bytes'.length)
  expect(find('[role=status]').textContent).toContain('Encrypted and saved as')
  expect(find('[role=status]').textContent).toContain('my-report.enc')
})

it('switches to decrypt and restores the name when the file is already encrypted', async () => {
  fileIsEncrypted = true
  await renderApp()
  await chooseFile('renamed.enc')

  expect(modeInput('decrypt').checked).toBe(true)
  expect(find<HTMLInputElement>('#output-filename').value).toBe('renamed.pdf')
  expect(page.querySelector('#passphrase-confirm')).toBeNull()
})

it('restores the default output name with Reset', async () => {
  await renderApp()
  await chooseFile('report.pdf')
  await type('#output-filename', 'mine.bin')
  await click('Reset')

  expect(find<HTMLInputElement>('#output-filename').value).toBe('report.pdf.enc')
})

it('clears everything when the action is changed by hand', async () => {
  await renderApp()
  await chooseFile('report.pdf')
  await type('#output-filename', 'mine.bin')
  await type('#passphrase', 'LongEnough1')
  await type('#passphrase-confirm', 'different')
  await click('Show')
  await click('Encrypt and save')
  expect(page.querySelector('[role=alert]')).not.toBeNull()

  await act(async () => modeInput('decrypt').click())
  expect(page.querySelector('.file-details')).toBeNull()
  expect(find<HTMLInputElement>('#output-filename').value).toBe('')
  expect(find<HTMLInputElement>('#passphrase').value).toBe('')
  expect(find<HTMLInputElement>('#passphrase').type).toBe('password')
  expect(page.querySelector('[role=alert]')).toBeNull()

  await act(async () => modeInput('encrypt').click())
  expect(find<HTMLInputElement>('#passphrase-confirm').value).toBe('')
})

it('keeps the file and passphrase when an encrypted file switches the action', async () => {
  fileIsEncrypted = true
  await renderApp()
  await type('#passphrase', 'LongEnough1')
  await chooseFile('report.pdf.enc')

  expect(modeInput('decrypt').checked).toBe(true)
  expect(find('.file-details').textContent).toContain('report.pdf.enc')
  expect(find<HTMLInputElement>('#passphrase').value).toBe('LongEnough1')
})

it('returns to Encrypt when a normal file replaces a detected encrypted one', async () => {
  fileIsEncrypted = true
  await renderApp()
  await chooseFile('report.pdf.enc')
  expect(modeInput('decrypt').checked).toBe(true)

  fileIsEncrypted = false
  await chooseFile('photo.jpg')
  expect(modeInput('encrypt').checked).toBe(true)
  expect(find<HTMLInputElement>('#output-filename').value).toBe('photo.jpg.enc')
})

it('stays on Decrypt for a normal file when the user picked Decrypt', async () => {
  await renderApp()
  await act(async () => modeInput('decrypt').click())
  await chooseFile('photo.jpg')

  expect(modeInput('decrypt').checked).toBe(true)
})

it.each([
  ['blames the server when the file is still readable', true, 'server is not responding'],
  ['asks for the file again when it can no longer be read', false, 'choose it again'],
])('%s', async (_case, readable, message) => {
  uploadFails = true
  vi.spyOn(File.prototype, 'slice').mockReturnValue({
    arrayBuffer: async () => {
      if (!readable) {
        throw new DOMException('changed', 'NotReadableError')
      }
      return new ArrayBuffer(1)
    },
  } as Blob)
  await renderApp()
  await chooseFile('report.pdf')
  await type('#passphrase', 'LongEnough1')
  await type('#passphrase-confirm', 'LongEnough1')
  await click('Encrypt and save')

  expect(find('[role=alert]').textContent).toContain(message)
})

it('stays on Encrypt for an encrypted file when the user picked Encrypt', async () => {
  fileIsEncrypted = true
  await renderApp()
  await chooseFile('report.pdf.enc')
  await act(async () => modeInput('encrypt').click())
  await chooseFile('report.pdf.enc')

  expect(modeInput('encrypt').checked).toBe(true)
  expect(page.textContent).toContain('already encrypted')
  expect(find<HTMLInputElement>('#output-filename').value).toBe('report.pdf.enc.enc')
})

it('shows the server message when the passphrase is wrong', async () => {
  processReply = { status: 422, body: JSON.stringify({ message: 'The passphrase is incorrect.' }) }
  fileIsEncrypted = true
  await renderApp()
  await chooseFile('report.pdf.enc')
  await type('#passphrase', 'wrong')
  await click('Decrypt and save')

  expect(find('[role=alert]').textContent).toBe('The passphrase is incorrect.')
  expect(savedContent).toBeNull()
})

it('does not upload anything when validation fails', async () => {
  await renderApp()
  await click('Encrypt and save')

  expect(find('[role=alert]').textContent).toContain('select a file')
  expect(sentForms).toHaveLength(0)
})

it('warns when the server is down and recovers with Try again', async () => {
  apiIsUp = false
  await renderApp()
  expect(find('[role=alert]').textContent).toContain('server is not responding')
  expect(find('.file-prompt').textContent).not.toContain('up to')

  apiIsUp = true
  await click('Try again')
  expect(page.querySelector('[role=alert]')).toBeNull()
  expect(find('.file-prompt').textContent).toContain('up to 1 MB')
})

it('explains a proxy error during processing instead of showing a status code', async () => {
  processReply = { status: 502, body: '<html>Bad gateway</html>' }
  await renderApp()
  await chooseFile('report.pdf')
  await type('#passphrase', 'LongEnough1')
  await type('#passphrase-confirm', 'LongEnough1')
  await click('Encrypt and save')

  expect(find('[role=alert]').textContent).toContain('server is not responding')
})

it('ignores a double-click and locks the form while the Save As dialog is open', async () => {
  let closeDialog = () => {}
  const openDialog = vi.fn(
    () =>
      new Promise((_resolve, reject) => {
        closeDialog = () => reject(new DOMException('closed', 'AbortError'))
      }),
  )
  vi.stubGlobal('showSaveFilePicker', openDialog)
  await renderApp()
  await chooseFile('report.pdf')
  await type('#passphrase', 'LongEnough1')
  await type('#passphrase-confirm', 'LongEnough1')
  const submit = button('Encrypt and save')
  await act(async () => {
    submit.click()
    submit.click()
  })

  expect(openDialog).toHaveBeenCalledOnce()
  expect(submit.disabled).toBe(true)
  expect(modeInput('decrypt').matches(':disabled')).toBe(true)

  await act(async () => closeDialog())
  expect(sentForms).toHaveLength(0)
  expect(find('[role=alert]').textContent).toContain('Save cancelled')
  expect(modeInput('decrypt').matches(':disabled')).toBe(false)
})
