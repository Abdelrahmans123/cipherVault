import type { OperationMode } from '../types/encryption'

interface ModeFieldProps {
  mode: OperationMode
  onChange: (mode: OperationMode) => void
}

const MODES: { value: OperationMode; label: string }[] = [
  { value: 'encrypt', label: 'Encrypt' },
  { value: 'decrypt', label: 'Decrypt' },
]

export function ModeField({ mode, onChange }: ModeFieldProps) {
  return (
    <div className="modes" role="radiogroup" aria-label="Action">
      {MODES.map(({ value, label }) => (
        <label key={value}>
          <input
            type="radio"
            name="operation"
            value={value}
            checked={mode === value}
            onChange={() => onChange(value)}
          />
          {label}
        </label>
      ))}
    </div>
  )
}
