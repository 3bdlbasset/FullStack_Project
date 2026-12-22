import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { listStudentAttempts } from '../../api/student'
import Alert from '../../components/ui/Alert'
import Badge from '../../components/ui/Badge'
import Button from '../../components/ui/Button'
import Card from '../../components/ui/Card'
import EmptyState from '../../components/ui/EmptyState'
import Pagination from '../../components/ui/Pagination'
import { formatDate } from '../../utils/dates'

export default function StudentHistoryPage() {
  const [page, setPage] = useState(1)
  const [payload, setPayload] = useState(null)
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(true)
  useEffect(() => {
    let live = true
    listStudentAttempts(page).then((data) => { if (live) setPayload(data) }).catch((requestError) => { if (live) setError(requestError.response?.data?.message || 'Could not load your attempts.') }).finally(() => { if (live) setLoading(false) })
    return () => { live = false }
  }, [page])
  return <main className="mx-auto max-w-5xl px-4 py-7 sm:px-6 lg:px-8 lg:py-10"><div className="mb-6 flex flex-wrap items-center justify-between gap-3"><div><Link to="/student" className="text-sm font-semibold text-primary-700 no-underline">← Dashboard</Link><h1 className="mt-3 text-3xl font-extrabold tracking-tight text-ink">My attempts</h1></div><Button as={Link} variant="secondary" to="/student">Browse quizzes</Button></div>{error && <Alert tone="error" className="mb-4">{error}</Alert>}
    {loading && !payload ? <Card className="p-8 text-center text-sm text-muted">Loading attempt history…</Card> : payload?.data?.length ? <Card className="overflow-hidden"><ul className="divide-y divide-border">{payload.data.map((attempt) => <li key={attempt.id} className="flex flex-col justify-between gap-4 p-4 sm:flex-row sm:items-center sm:p-5"><div className="min-w-0"><h2 className="truncate font-bold text-ink">{attempt.quiz.title}</h2><p className="mt-1 text-sm text-muted">Started {formatDate(attempt.started_at)}{attempt.submitted_at ? ` · Submitted ${formatDate(attempt.submitted_at)}` : ''}</p></div><div className="flex flex-wrap items-center gap-3"><Badge status={attempt.status}/>{attempt.score !== null && <span className="text-sm font-semibold tabular-nums text-ink">Score {attempt.score}</span>}{attempt.status === 'in_progress' ? <Button as={Link} size="sm" to={`/student/attempts/${attempt.id}`}>Resume</Button> : <Button as={Link} variant="secondary" size="sm" to={`/student/attempts/${attempt.id}/result`}>View result</Button>}</div></li>)}</ul><Pagination page={payload.meta?.current_page || page} lastPage={payload.meta?.last_page || 1} disabled={loading} onChange={(next) => { setLoading(true); setPage(next)}}/></Card> : <EmptyState title="No attempts yet" description="Your submitted and in-progress quizzes will appear here." action={<Button as={Link} to="/student">Browse quizzes</Button>}/>}
  </main>
}
