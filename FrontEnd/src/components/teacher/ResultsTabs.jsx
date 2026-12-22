import { Link, useParams, useSearchParams } from 'react-router-dom'

export default function ResultsTabs() {
  const { quizId } = useParams()
  const [searchParams] = useSearchParams()
  const base = `/teacher/quizzes/${quizId}/results`
  const activeTab = searchParams.get('tab') === 'attempts' ? 'attempts' : 'overview'
  const style = (active) => `rounded-xl px-3 py-2 text-sm font-bold no-underline transition duration-150 ${active ? 'bg-primary-500 text-white' : 'text-muted hover:bg-primary-50 hover:text-primary-800'}`
  return <nav aria-label="Quiz results navigation" className="inline-flex flex-wrap gap-1 rounded-2xl border border-border bg-card p-1.5 shadow-card"><Link aria-current={activeTab === 'overview' ? 'page' : undefined} to={base} className={style(activeTab === 'overview')}>Overview</Link><Link aria-current={activeTab === 'attempts' ? 'page' : undefined} to={`${base}?tab=attempts`} className={style(activeTab === 'attempts')}>Attempts</Link></nav>
}
