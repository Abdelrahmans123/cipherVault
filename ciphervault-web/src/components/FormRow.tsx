import type { ReactNode } from 'react'

interface FormRowProps {
  label: string
  htmlFor?: string
  children: ReactNode
}

/** One line of the form: the label on the left, its controls on the right. */
export function FormRow({ label, htmlFor, children }: FormRowProps) {
  return (
    <div className="row">
      {htmlFor ? (
        <label className="row-label" htmlFor={htmlFor}>
          {label}
        </label>
      ) : (
        <span className="row-label">{label}</span>
      )}
      <div className="row-body">{children}</div>
    </div>
  )
}
