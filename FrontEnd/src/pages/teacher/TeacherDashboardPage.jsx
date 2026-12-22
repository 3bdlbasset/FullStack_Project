import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { getTeacherDashboard } from '../../api/quizzes'
import TrendChart from '../../components/TrendChart'
import Alert from '../../components/ui/Alert'
import Badge from '../../components/ui/Badge'
import Button from '../../components/ui/Button'
import Card from '../../components/ui/Card'
import EmptyState from '../../components/ui/EmptyState'
import Skeleton from '../../components/ui/Skeleton'
import { useAuth } from '../../context/useAuth'
import { formatDate } from '../../utils/dates'

function greeting() {
  const hour = new Date().getHours()
  return hour < 12 ? 'Good morning' : hour < 18 ? 'Good afternoon' : 'Good evening'
}

function Metric({ label, value, detail }) {
  return <Card className="p-5"><p className="text-xs font-bold text-muted">{label}</p><p className="mt-2 text-3xl font-extrabold tabular-nums text-ink">{value}</p>{detail && <p className="mt-1 text-xs text-muted">{detail}</p>}</Card>
}

export default function TeacherDashboardPage() {
  const { user } = useAuth()
  const [data, setData] = useState(null)
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    let active = true
    getTeacherDashboard().then((result) => { if (active) setData(result) }).catch((requestError) => {
      if (active) setError(requestError.response?.data?.message || 'Could not load your dashboard.')
    }).finally(() => { if (active) setLoading(false) })
    return () => { active = false }
  }, [])

  if (loading) return <main className="mx-auto grid max-w-7xl gap-5 px-4 py-7 sm:px-6 lg:px-8"><Skeleton className="h-24"/><div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">{[1, 2, 3, 4].map((item) => <Skeleton key={item} className="h-28"/>)}</div><Skeleton className="h-72"/></main>
  if (error) return <main className="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8"><Alert tone="error">{error}</Alert></main>

  const trend = (data?.weekly_trend || []).map((item) => ({ label: new Date(`${item.week_start}T00:00:00`).toLocaleDateString(undefined, { month: 'short', day: 'numeric' }), shortLabel: new Date(`${item.week_start}T00:00:00`).toLocaleDateString(undefined, { month: 'numeric', day: 'numeric' }), value: item.average_percentage ?? 0, count: item.attempts_count }))
  const needs = data?.needs_attention || { drafts_without_questions: [], closing_within_7_days: [] }
  const hasQuizzes = (data?.quizzes?.total || 0) > 0

  return <main className="mx-auto max-w-7xl space-y-6 px-4 py-7 sm:px-6 lg:px-8 lg:py-9">
    <section className="flex flex-wrap items-end justify-between gap-4"><div><p className="text-xs font-extrabold uppercase tracking-[.16em] text-primary-700">Your teaching workspace</p><h2 className="mt-2 text-2xl font-extrabold tracking-tight text-ink sm:text-3xl">{greeting()}, {user?.name?.split(' ')[0]}</h2><p className="mt-2 text-sm text-muted">Here’s how your quizzes and learners are doing.</p></div><div className="flex gap-2"><Button as={Link} variant="secondary" to="/teacher/results">View results</Button><Button as={Link} to="/teacher/quizzes/new">＋ Create quiz</Button></div></section>
    {!hasQuizzes ? <Card className="p-5 sm:p-8"><EmptyState title="Create your first quiz" description="Build your first assessment, add questions, and publish it when you’re ready." action={<Button as={Link} to="/teacher/quizzes/new">Create your first quiz</Button>}/></Card> : <>
      <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4"><Metric label="Total quizzes" value={data.quizzes.total} detail={`${data.quizzes.published} published · ${data.quizzes.draft} drafts`}/><Metric label="Finished attempts" value={data.finished_attempts} detail={`${data.attempts_last_7_days} started in the last 7 days`}/><Metric label="Students reached" value={data.distinct_students}/><Metric label="Average score" value={data.average_percentage === null ? '—' : `${data.average_percentage}%`} detail="Across finished attempts"/></section>
      <section className="grid gap-5 xl:grid-cols-[minmax(0,1.3fr)_minmax(320px,.7fr)]"><TrendChart title="Weekly score trend" description="Average percentage and completed attempts over the last eight weeks" points={trend}/><Card className="p-5 sm:p-6"><div className="flex items-start justify-between gap-3"><div><h2 className="text-base font-bold text-ink">Needs attention</h2><p className="mt-1 text-xs text-muted">Small steps to keep quizzes ready.</p></div><span className="grid h-9 w-9 place-items-center rounded-xl bg-accent/20 text-ink" aria-hidden="true">!</span></div>
        <div className="mt-5 space-y-4"><div><h3 className="text-xs font-extrabold uppercase tracking-wide text-muted">Drafts without questions</h3>{needs.drafts_without_questions.length ? <ul className="mt-2 space-y-2">{needs.drafts_without_questions.map((quiz) => <li key={quiz.id} className="flex items-center justify-between gap-3 rounded-xl bg-surface p-3"><span className="min-w-0 truncate text-sm font-semibold text-ink">{quiz.title}</span><Button as={Link} variant="secondary" size="sm" to={`/teacher/quizzes/${quiz.id}`}>Add questions</Button></li>)}</ul> : <p className="mt-2 text-sm text-muted">All drafts have questions.</p>}</div>
        <div><h3 className="text-xs font-extrabold uppercase tracking-wide text-muted">Closing within 7 days</h3>{needs.closing_within_7_days.length ? <ul className="mt-2 space-y-2">{needs.closing_within_7_days.map((quiz) => <li key={quiz.id} className="flex items-center justify-between gap-3 rounded-xl bg-surface p-3"><span className="min-w-0"><span className="block truncate text-sm font-semibold text-ink">{quiz.title}</span><span className="text-xs text-muted">Closes {formatDate(quiz.end_date)}</span></span><Button as={Link} variant="ghost" size="sm" to={`/teacher/quizzes/${quiz.id}`}>Open</Button></li>)}</ul> : <p className="mt-2 text-sm text-muted">No quizzes are closing soon.</p>}</div></div>
      </Card></section>
      <Card className="overflow-hidden"><div className="flex items-center justify-between gap-3 border-b border-border px-5 py-4 sm:px-6"><div><h2 className="text-base font-bold text-ink">Recent attempts</h2><p className="mt-1 text-xs text-muted">Latest finished student work</p></div><Button as={Link} variant="ghost" size="sm" to="/teacher/results">All results →</Button></div>
        {data.recent_attempts.length ? <ul className="divide-y divide-border">{data.recent_attempts.map((attempt) => <li key={attempt.id} className="flex flex-wrap items-center justify-between gap-3 px-5 py-4 sm:px-6"><div className="min-w-0"><p className="truncate text-sm font-bold text-ink">{attempt.student.name}</p><p className="mt-1 truncate text-xs text-muted">{attempt.quiz.title} · {formatDate(attempt.date)}</p></div><div className="flex items-center gap-3"><Badge status={attempt.status}/><span className="text-sm font-extrabold tabular-nums text-ink">{attempt.percentage}%</span><Button as={Link} variant="ghost" size="sm" to={`/teacher/quizzes/${attempt.quiz.id}/results`}>Review</Button></div></li>)}</ul> : <p className="p-6 text-center text-sm text-muted">No finished attempts yet. Share a published quiz to see results here.</p>}
      </Card>
    </>}
  </main>
}
