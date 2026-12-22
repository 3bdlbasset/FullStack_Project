import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { getStudentDashboard } from '../../api/student'
import TrendChart from '../../components/TrendChart'
import Alert from '../../components/ui/Alert'
import Badge from '../../components/ui/Badge'
import Button from '../../components/ui/Button'
import Card from '../../components/ui/Card'
import EmptyState from '../../components/ui/EmptyState'
import Skeleton from '../../components/ui/Skeleton'
import { useAuth } from '../../context/useAuth'
import useCountdown, { formatCountdown } from '../../hooks/useCountdown'
import { formatDate } from '../../utils/dates'

function greeting() {
  const hour = new Date().getHours()
  return hour < 12 ? 'Good morning' : hour < 18 ? 'Good afternoon' : 'Good evening'
}

function ResumeCard({ attempt }) {
  const [deadline] = useState(() => Date.now() + Math.max(0, Number(attempt.remaining_seconds) || 0) * 1000)
  const { seconds } = useCountdown(deadline)

  return <Card className="overflow-hidden border-primary-300 bg-gradient-to-br from-primary-50 to-card p-5 sm:p-7 dark:from-primary-900/40 dark:to-card"><div className="flex flex-wrap items-center justify-between gap-4"><div><Badge status="in_progress">In progress</Badge><h2 className="mt-3 text-xl font-extrabold text-ink">Pick up where you left off</h2><p className="mt-1 text-sm text-muted">{attempt.quiz.title}</p>{attempt.classes?.length > 0 && <p className="mt-1 text-xs font-semibold text-primary-700">{attempt.classes.map((item) => item.name).join(', ')}</p>}<p className="mt-3 text-xs text-muted">Time remaining <strong className="ml-1 font-extrabold tabular-nums text-ink">{formatCountdown(seconds)}</strong></p></div><Button as={Link} to={`/student/attempts/${attempt.id}`}>Resume quiz</Button></div></Card>
}

function Metric({ label, value, detail }) {
  return <Card className="p-5"><p className="text-xs font-bold text-muted">{label}</p><p className="mt-2 text-3xl font-extrabold tabular-nums text-ink">{value}</p>{detail && <p className="mt-1 text-xs text-muted">{detail}</p>}</Card>
}

export default function StudentDashboardPage() {
  const { user } = useAuth()
  const [data, setData] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  useEffect(() => {
    let active = true
    getStudentDashboard().then((result) => { if (active) setData(result) })
      .catch((requestError) => { if (active) setError(requestError.response?.data?.message || 'Could not load your dashboard.') })
      .finally(() => { if (active) setLoading(false) })
    return () => { active = false }
  }, [])

  if (loading) return <main className="mx-auto grid max-w-7xl gap-5 px-4 py-7 sm:px-6 lg:px-8"><Skeleton className="h-20"/><Skeleton className="h-32"/><div className="grid gap-4 sm:grid-cols-3">{[1, 2, 3].map((item) => <Skeleton key={item} className="h-28"/>)}</div><Skeleton className="h-64"/></main>
  if (error) return <main className="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8"><Alert tone="error">{error}</Alert></main>

  const inProgress = data?.in_progress_attempts || []
  const noActivity = !data?.finished_attempts_count && !inProgress.length
  const trend = (data?.score_trend || []).map((item) => ({
    label: formatDate(item.date),
    shortLabel: new Date(item.date).toLocaleDateString(undefined, { month: 'numeric', day: 'numeric' }),
    value: item.percentage,
  }))

  return <main className="mx-auto max-w-7xl space-y-6 px-4 py-7 sm:px-6 lg:px-8 lg:py-9">
    <section><p className="text-xs font-extrabold uppercase tracking-[.16em] text-primary-700">Your learning space</p><h2 className="mt-2 text-2xl font-extrabold text-ink sm:text-3xl">{greeting()}, {user?.name?.split(' ')[0]}</h2><p className="mt-2 text-sm text-muted">A clear view of your progress and what’s next.</p></section>
    {inProgress[0] && <ResumeCard attempt={inProgress[0]}/>}
    <section className="grid gap-3 sm:grid-cols-3"><Metric label="Finished attempts" value={data.finished_attempts_count}/><Metric label="Average score" value={data.average_percentage === null ? '—' : `${data.average_percentage}%`}/><Metric label="Best score" value={data.best_percentage === null ? '—' : `${data.best_percentage}%`} detail={`${data.open_quizzes_count} quizzes currently open`}/></section>
    {noActivity && <Card className="p-5 sm:p-8"><EmptyState title="Your first quiz is waiting" description="Browse open quizzes and start when you’re ready. Your timer begins when you begin an attempt." action={<Button as={Link} to="/student/quizzes">Browse quizzes</Button>}/></Card>}
    <section className="grid gap-5 xl:grid-cols-2"><Card className="overflow-hidden"><div className="flex items-center justify-between gap-3 border-b border-border px-5 py-4"><div><h3 className="text-base font-bold text-ink">Closing soon</h3><p className="mt-1 text-xs text-muted">Open quizzes that close in the next seven days.</p></div><Button as={Link} variant="ghost" size="sm" to="/student/quizzes">All quizzes →</Button></div>{data.closing_soon.length ? <ul className="divide-y divide-border">{data.closing_soon.map((quiz) => <li key={quiz.id} className="flex items-center justify-between gap-3 px-5 py-4"><div className="min-w-0"><p className="truncate text-sm font-bold text-ink">{quiz.title}</p>{quiz.classes?.length > 0 && <p className="mt-1 truncate text-[11px] font-semibold text-primary-700">{quiz.classes.map((item) => item.name).join(', ')}</p>}<p className="mt-1 text-xs text-muted">Closes {formatDate(quiz.end_date)}</p></div><Button as={Link} variant="secondary" size="sm" to="/student/quizzes">View</Button></li>)}</ul> : <p className="px-5 py-8 text-center text-sm text-muted">No quizzes are closing soon.</p>}</Card>
      <Card className="overflow-hidden"><div className="flex items-center justify-between gap-3 border-b border-border px-5 py-4"><div><h3 className="text-base font-bold text-ink">Recent results</h3><p className="mt-1 text-xs text-muted">Your latest finished attempts.</p></div><Button as={Link} variant="ghost" size="sm" to="/student/attempts">My attempts →</Button></div>{data.recent_results.length ? <ul className="divide-y divide-border">{data.recent_results.map((result) => <li key={result.attempt_id} className="flex items-center justify-between gap-3 px-5 py-4"><div className="min-w-0"><p className="truncate text-sm font-bold text-ink">{result.quiz.title}</p>{result.classes?.length > 0 && <p className="mt-1 truncate text-[11px] font-semibold text-primary-700">{result.classes.map((item) => item.name).join(', ')}</p>}<p className="mt-1 text-xs text-muted">{formatDate(result.date)}</p></div><div className="flex items-center gap-3"><span className="text-sm font-extrabold tabular-nums text-ink">{result.percentage}%</span><Button as={Link} variant="secondary" size="sm" to={`/student/attempts/${result.attempt_id}/result`}>Result</Button></div></li>)}</ul> : <p className="px-5 py-8 text-center text-sm text-muted">Your completed results will appear here.</p>}</Card></section>
    <TrendChart title="Your score trend" description="Percentage from your ten most recent finished attempts, in date order" points={trend}/>
  </main>
}
