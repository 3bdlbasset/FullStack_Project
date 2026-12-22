import OptionLetter from './OptionLetter'

export default function AnswerOption({ index, children, correct = false, className = '' }) {
  return <div className={`flex min-w-0 items-center gap-3 rounded-xl border px-3 py-3 text-sm ${correct ? 'border-success/30 bg-success-tint text-ink' : 'border-border bg-card text-ink'} ${className}`}><OptionLetter index={index} className={correct ? 'bg-success-ink text-white' : ''} /><span className="min-w-0 flex-1">{children}</span>{correct && <span className="inline-flex shrink-0 items-center gap-1.5 text-xs font-bold text-success-ink"><span aria-hidden="true">✓</span>Correct answer</span>}</div>
}
