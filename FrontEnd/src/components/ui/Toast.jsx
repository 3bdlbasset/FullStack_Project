export default function Toast({ message, tone = 'success', onDismiss }) {
  const success = tone === 'success'
  return <div role="status" className={`flex max-w-sm items-start gap-3 rounded-xl border bg-card px-4 py-3.5 text-sm shadow-pop ${success ? 'border-success/30' : 'border-danger/30'}`}><span className={`grid h-6 w-6 shrink-0 place-items-center rounded-full font-bold ${success ? 'bg-success-tint text-success-ink' : 'bg-danger-tint text-danger-ink'}`} aria-hidden="true">{success ? '✓' : '!'}</span><span className="flex-1 whitespace-pre-line pt-0.5 text-ink">{message}</span><button className="rounded-md px-1 text-lg leading-5 text-muted hover:bg-surface" aria-label="Dismiss notification" onClick={onDismiss}>×</button></div>
}
