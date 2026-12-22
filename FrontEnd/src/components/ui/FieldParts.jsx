export function FieldLabel({ htmlFor, children, optional = false }) {
  return <label className="mb-1.5 block text-sm font-semibold text-ink" htmlFor={htmlFor}>{children}{optional && <span className="ml-1 font-normal text-muted">(optional)</span>}</label>
}

export function FieldMessage({ hint, error }) {
  const text = Array.isArray(error) ? error[0] : error
  return <>{text ? <p className="mt-1.5 text-xs font-medium text-danger-ink" role="alert">{text}</p> : hint ? <p className="mt-1.5 text-xs text-muted">{hint}</p> : null}</>
}

