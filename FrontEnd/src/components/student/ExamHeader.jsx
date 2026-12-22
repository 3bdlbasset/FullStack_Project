import ProgressBar from '../ui/ProgressBar'

export default function ExamHeader({ title, formatted, seconds, answered, total, announcement }) {
  const timerTone = seconds <= 60 ? 'text-danger-ink' : 'text-ink'
  const timerStyle = seconds <= 60 ? 'bg-danger-tint' : seconds <= 300 ? 'bg-accent/20' : 'bg-surface'
  return <header className="sticky top-0 z-30 border-b border-border bg-card/95 px-4 py-3 shadow-sm backdrop-blur sm:px-6"><div className="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-3"><div className="min-w-0 flex-1"><p className="truncate text-sm font-extrabold text-ink sm:text-base">{title}</p><p className="mt-0.5 text-xs text-muted">Answered {answered} of {total}</p></div><div className={`rounded-xl px-3 py-2 text-center tabular-nums ${timerStyle} ${timerTone}`} aria-label={`Time remaining ${formatted}`}><span className="block text-[10px] font-bold uppercase tracking-wider">Time left</span><span className="text-lg font-extrabold" aria-hidden="true">{formatted}</span></div></div><ProgressBar className="mx-auto mt-3 max-w-5xl" value={answered} max={total} label="Exam progress"/><span className="sr-only" aria-live="polite" aria-atomic="true">{announcement}</span></header>
}
