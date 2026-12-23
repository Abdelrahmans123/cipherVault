interface OutputFieldProps {
  outputFilename: string
  isDefault: boolean
  supportsFilePicker: boolean
  onFilenameChange: (value: string) => void
  onReset: () => void
}

export function OutputField({
  outputFilename,
  isDefault,
  supportsFilePicker,
  onFilenameChange,
  onReset,
}: OutputFieldProps) {
  return (
    <>
      <div className="input-group">
        <input
          type="text"
          id="output-filename"
          spellCheck={false}
          value={outputFilename}
          onChange={(event) => onFilenameChange(event.target.value)}
        />
        {!isDefault && (
          <button type="button" onClick={onReset}>
            Reset
          </button>
        )}
      </div>
      <p className="hint">
        {supportsFilePicker
          ? 'You pick the folder in the next step.'
          : 'Saved to your downloads folder. To pick a folder each time, turn on "ask where to save" in your browser settings.'}
      </p>
    </>
  )
}
