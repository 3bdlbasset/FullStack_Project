import { FieldMessage } from './FieldParts'
import { fieldId } from './fieldId'

export default function Radio({ label, hint, error, id, name, className = '', ...props }) {
  const inputId = fieldId(id, name)
  return <div><label htmlFor={inputId} className="flex cursor-pointer items-center gap-2 text-sm font-semibold text-ink"><input id={inputId} name={name} type="radio" className={`h-4 w-4 accent-primary-500 ${className}`} aria-invalid={Boolean(error)} {...props} />{label}</label><FieldMessage hint={hint} error={error} /></div>
}
