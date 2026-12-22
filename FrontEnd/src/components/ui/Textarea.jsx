import { FieldLabel, FieldMessage } from './FieldParts'
import { fieldId } from './fieldId'

export default function Textarea({ label, hint, error, id, name, className = '', ...props }) {
  const inputId = fieldId(id, name)
  return <div className="w-full"><FieldLabel htmlFor={inputId}>{label}</FieldLabel><textarea id={inputId} name={name} className={`w-full rounded-xl border bg-card px-3.5 py-3 text-sm text-ink shadow-sm outline-none transition duration-200 placeholder:text-muted/70 focus:border-primary-400 focus:ring-4 focus:ring-primary-100 ${error ? 'border-danger' : 'border-border'} ${className}`} aria-invalid={Boolean(error)} aria-describedby={error || hint ? `${inputId}-message` : undefined} {...props} /><span id={`${inputId}-message`}><FieldMessage hint={hint} error={error} /></span></div>
}
