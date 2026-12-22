import Button from './Button'

export default function Pagination({ page, lastPage, onChange, disabled = false }) {
  if (!lastPage || lastPage < 2) return null
  return <nav className="flex items-center justify-between gap-3 border-t border-border px-4 py-4 sm:px-6" aria-label="Pagination"><p className="text-sm text-muted">Page <span className="font-semibold tabular-nums text-ink">{page}</span> of <span className="font-semibold tabular-nums text-ink">{lastPage}</span></p><div className="flex gap-2"><Button variant="secondary" size="sm" disabled={disabled || page <= 1} onClick={() => onChange(page - 1)}>Previous</Button><Button variant="secondary" size="sm" disabled={disabled || page >= lastPage} onClick={() => onChange(page + 1)}>Next</Button></div></nav>
}
