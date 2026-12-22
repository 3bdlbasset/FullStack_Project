import Card from '../ui/Card'
import { formatResultPercent } from '../../utils/resultFormatting'

function OptionShare({ option, answeredCount, correct }) {
  const share = answeredCount > 0 ? Math.round((option.selection_count / answeredCount) * 100) : 0
  return <div className="min-w-0"><div className="flex items-start justify-between gap-2 text-xs"><span className="min-w-0 break-words font-medium text-ink">{option.option_text}{correct && <span className="ml-1.5 font-bold text-success-ink">✓ Correct</span>}</span><span className="shrink-0 tabular-nums text-muted">{option.selection_count} · {answeredCount ? `${share}%` : '—'}</span></div><div className="mt-1.5 h-2 overflow-hidden rounded-full bg-primary-100" role="progressbar" aria-label={`${option.option_text}: ${option.selection_count} selections (${formatResultPercent(answeredCount ? share : null)})`} aria-valuenow={share} aria-valuemin="0" aria-valuemax="100"><span className="block h-full rounded-full bg-primary-500" style={{ width: `${share}%` }}/></div></div>
}

function QuestionStatsCard({ question, correctOptions }) {
  return <Card className="p-4 sm:p-5"><div className="grid gap-3 sm:grid-cols-[minmax(0,1fr)_auto_auto] sm:items-start"><div className="min-w-0"><p className="text-xs font-bold uppercase tracking-wider text-primary-700">Question</p><h3 className="mt-1 break-words font-bold text-ink">{question.question_text}</h3></div><div className="text-sm"><span className="block text-xs text-muted">Success rate</span><strong className="tabular-nums text-ink">{formatResultPercent(question.success_rate)}</strong></div><div className="text-sm"><span className="block text-xs text-muted">Answered</span><strong className="tabular-nums text-ink">{question.answered_count}</strong></div></div><div className="mt-4 space-y-3">{question.options.map((option) => <OptionShare key={option.id} option={option} answeredCount={question.answered_count} correct={correctOptions.has(String(option.id))}/>)}</div></Card>
}

export default function QuestionStatistics({ questions, quizQuestions }) {
  const correctness = new Map((quizQuestions || []).map((question) => [String(question.id), new Set((question.options || []).filter((option) => option.is_correct).map((option) => String(option.id)))]))
  if (!questions.length) return <section className="space-y-3"><div><h2 className="text-lg font-extrabold text-ink">Per-question results</h2></div><Card className="p-5 text-sm text-muted">No questions have been added to this quiz.</Card></section>
  return <section className="space-y-3"><div><h2 className="text-lg font-extrabold text-ink">Per-question results</h2><p className="mt-1 text-sm text-muted">Option bars show each choice’s share of answered attempts.</p></div>
    <div className="space-y-3 md:hidden">{questions.map((question) => <QuestionStatsCard key={question.id} question={question} correctOptions={correctness.get(String(question.id)) || new Set()}/>)}</div>
    <Card className="hidden overflow-hidden md:block"><div className="overflow-x-auto"><table className="w-full min-w-[760px] text-left text-sm"><caption className="sr-only">Per-question success rate, answered count, and selection share for each answer option</caption><thead className="bg-surface text-[11px] font-extrabold uppercase tracking-wider text-muted"><tr><th className="px-5 py-3">Question</th><th className="px-4 py-3">Success rate</th><th className="px-4 py-3">Answered</th><th className="px-5 py-3">Option selection share</th></tr></thead><tbody className="divide-y divide-border">{questions.map((question) => {
      const correctOptions = correctness.get(String(question.id)) || new Set()
      return <tr key={question.id} className="align-top"><th scope="row" className="max-w-sm px-5 py-4 font-semibold text-ink">{question.question_text}</th><td className="px-4 py-4 font-semibold tabular-nums text-ink">{formatResultPercent(question.success_rate)}</td><td className="px-4 py-4 font-semibold tabular-nums text-ink">{question.answered_count}</td><td className="min-w-[360px] space-y-3 px-5 py-4">{question.options.map((option) => <OptionShare key={option.id} option={option} answeredCount={question.answered_count} correct={correctOptions.has(String(option.id))}/>)}</td></tr>
    })}</tbody></table></div></Card>
  </section>
}
