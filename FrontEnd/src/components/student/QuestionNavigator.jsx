export default function QuestionNavigator({ questions, answers, current, flags, onGo }) {
  return <nav aria-label="Question navigator" className="rounded-2xl border border-border bg-card p-4 shadow-card"><h2 className="font-bold text-ink">Questions</h2><div className="mt-3 grid grid-cols-5 gap-2 sm:grid-cols-4">{questions.map((question, index) => {
    const answered = answers[question.id] !== undefined && answers[question.id] !== null
    const active = index === current
    return <button key={question.id} type="button" onClick={() => onGo(index)} aria-current={active ? 'step' : undefined} aria-label={`Question ${index + 1}, ${answered ? 'answered' : 'unanswered'}${flags[question.id] ? ', flagged for review' : ''}${active ? ', current' : ''}`} className={`relative grid h-10 w-10 place-items-center rounded-xl border text-sm font-bold transition duration-150 focus-visible:outline-2 ${active ? 'border-primary-600 bg-primary-500 text-white' : answered ? 'border-success/30 bg-success-tint text-success-ink' : 'border-border bg-card text-muted'}`}>{index + 1}{flags[question.id] && <span aria-hidden="true" className="absolute -right-1 -top-1 h-2.5 w-2.5 rounded-full bg-accent"/>}</button>
  })}</div><p className="mt-3 text-xs text-muted">Answered questions are marked; flags mark items for review.</p></nav>
}
