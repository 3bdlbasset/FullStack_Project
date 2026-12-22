import { FieldMessage } from './FieldParts'
import { fieldId } from './fieldId'

export default function Checkbox({ label, hint, error, id, name, className = '', ...props }) {
  const inputId = fieldId(id, name)
  return <div><label htmlFor={inputId} className="flex cursor-pointer items-start gap-3"><input id={inputId} name={name} type="checkbox" className={`mt-1 h-4 w-4 rounded border-border accent-primary-500 ${className}`} aria-invalid={Boolean(error)} {...props} /><span className="text-sm font-semibold text-ink">{label}</span></label><span className="ml-7 block"><FieldMessage hint={hint} error={error} /></span></div>
}
