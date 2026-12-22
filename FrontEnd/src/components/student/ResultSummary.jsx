import Badge from '../ui/Badge'
import Card from '../ui/Card'

export default function ResultSummary({ result }) {
  const percentage = Math.min(100, Math.max(0, Number(result.percentage) || 0))
  const ringStyle = { background: `conic-gradient(var(--qcm-primary-500) ${percentage}%, var(--qcm-primary-100) 0)` }
  return <Card className="grid gap-6 p-5 sm:grid-cols-[1fr_auto] sm:items-center sm:p-7"><div><div className="flex flex-wrap items-center gap-3"><Badge status={result.status}/>{result.status === 'expired' && <span className="text-sm text-muted">Time ran out before you submitted.</span>}</div><h2 className="mt-4 text-2xl font-extrabold text-ink">Your result</h2><p className="mt-2 text-sm text-muted">Score <strong className="tabular-nums text-ink">{result.score}</strong> of <strong className="tabular-nums text-ink">{result.total_points}</strong> points</p>{result.submitted_at && <p className="mt-1 text-xs text-muted">Finalized {new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(result.submitted_at))}</p>}</div><div className="mx-auto grid h-36 w-36 place-items-center rounded-full p-2" style={ringStyle} role="img" aria-label={`${percentage}% score`}><div className="grid h-full w-full place-items-center rounded-full bg-card text-center"><span className="text-3xl font-extrabold tabular-nums text-ink">{percentage}%</span><span className="text-xs text-muted">score</span></div></div></Card>
}
