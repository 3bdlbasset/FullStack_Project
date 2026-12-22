import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { downloadQuizAttempts, listQuizAttempts } from '../../api/teacherResults'
import Alert from '../ui/Alert'
import Badge from '../ui/Badge'
import Button from '../ui/Button'
import Card from '../ui/Card'
import EmptyState from '../ui/EmptyState'
import Input from '../ui/Input'
import Pagination from '../ui/Pagination'
import Select from '../ui/Select'
import Spinner from '../ui/Spinner'
import { formatDurationSeconds, formatResultDate, formatResultPercent, formatResultScore } from '../../utils/resultFormatting'

function AttemptActions({ attempt, quizId }) {
  return <Button as={Link} size="sm" variant="secondary" to={`/teacher/quizzes/${quizId}/results/${attempt.id}`}>Review</Button>
}

export default function TeacherAttemptsTable() {
  const { quizId } = useParams()
  const [payload, setPayload] = useState(null)
  const [page, setPage] = useState(1)
  const [status, setStatus] = useState('')
  const [search, setSearch] = useState('')
  const [loading, setLoading] = useState(true)
  const [csvLoading, setCsvLoading] = useState(false)
  const [error, setError] = useState('')
  const [csvError, setCsvError] = useState('')
  const [reloadKey, setReloadKey] = useState(0)

  useEffect(() => {
    let active = true
    const timer = window.setTimeout(() => {
      listQuizAttempts(quizId, { page, status, search: search.trim() })
        .then((data) => { if (active) { setPayload(data); setError('') } })
        .catch((requestError) => { if (active) setError(requestError.response?.data?.message || 'Could not load attempt results.') })
        .finally(() => { if (active) setLoading(false) })
    }, search ? 300 : 0)
    return () => { active = false; window.clearTimeout(timer) }
  }, [page, quizId, reloadKey, search, status])

  const changeStatus = (event) => { setLoading(true); setPage(1); setStatus(event.target.value) }
  const changeSearch = (event) => { setLoading(true); setPage(1); setSearch(event.target.value) }
  const exportCsv = async () => {
    setCsvLoading(true); setCsvError('')
    try { await downloadQuizAttempts(quizId) }
    catch (requestError) { setCsvError(requestError.response?.data?.message || 'Could not download the CSV. Please try again.') }
    finally { setCsvLoading(false) }
  }
  const attempts = payload?.data || []

  return <section className="space-y-4" aria-labelledby="attempts-heading">
    <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-end"><div><h2 id="attempts-heading" className="text-xl font-extrabold text-ink">Student attempts</h2><p className="mt-1 text-sm text-muted">{payload?.meta?.total ?? 'All'} recorded attempts</p></div><Button variant="secondary" loading={csvLoading} disabled={csvLoading} onClick={exportCsv}>Download CSV</Button></div>
    {error && <Alert tone="error">{error}<Button variant="ghost" size="sm" className="ml-2" onClick={() => { setLoading(true); setReloadKey((value) => value + 1) }}>Retry</Button></Alert>}
    {csvError && <Alert tone="error">{csvError}</Alert>}
    <Card className="p-4 sm:p-5"><div className="grid gap-4 sm:grid-cols-[minmax(0,1fr)_220px]"><Input id="attempt-search" label="Search students" hint="Name or email" type="search" value={search} onChange={changeSearch} placeholder="Search name or email"/><Select id="attempt-status" label="Status" value={status} onChange={changeStatus}><option value="">All statuses</option><option value="submitted">Submitted</option><option value="expired">Expired</option><option value="in_progress">In progress</option></Select></div></Card>
    {loading && !payload ? <Card className="flex items-center justify-center gap-3 p-10"><Spinner/><span className="text-sm text-muted">Loading attempts…</span></Card> : attempts.length === 0 ? <EmptyState title={search || status ? 'No matching attempts' : 'No attempts yet'} description={search || status ? 'Try changing the search or status filter.' : 'Student attempts will appear here after someone starts the quiz.'} action={search || status ? <Button variant="secondary" onClick={() => { setSearch(''); setStatus(''); setPage(1); setLoading(true) }}>Clear filters</Button> : undefined}/> : <>
      {loading && <div className="flex items-center gap-2 text-xs text-muted"><Spinner size="sm"/>Updating results…</div>}
      <Card className="hidden overflow-hidden md:block"><div className="overflow-x-auto"><table className="w-full min-w-[850px] text-left text-sm"><thead className="bg-surface text-[11px] font-extrabold uppercase tracking-wider text-muted"><tr><th className="px-5 py-3">Student</th><th className="px-4 py-3">Status</th><th className="px-4 py-3">Score</th><th className="px-4 py-3">Submitted</th><th className="px-4 py-3">Duration</th><th className="px-5 py-3 text-right">Action</th></tr></thead><tbody className="divide-y divide-border">{attempts.map((attempt) => <tr key={attempt.id}><td className="px-5 py-4"><p className="font-bold text-ink">{attempt.student.name}</p><p className="mt-0.5 text-xs text-muted">{attempt.student.email}</p></td><td className="px-4 py-4"><Badge status={attempt.status}/></td><td className="px-4 py-4"><p className="font-semibold tabular-nums text-ink">{formatResultScore(attempt.score, attempt.total_points)}</p><p className="text-xs tabular-nums text-muted">{formatResultPercent(attempt.percentage)}</p></td><td className="px-4 py-4 text-muted">{formatResultDate(attempt.submitted_at)}</td><td className="px-4 py-4 tabular-nums text-muted">{formatDurationSeconds(attempt.duration_seconds)}</td><td className="px-5 py-4 text-right"><AttemptActions attempt={attempt} quizId={quizId}/></td></tr>)}</tbody></table></div><Pagination page={payload.meta?.current_page || page} lastPage={payload.meta?.last_page || 1} disabled={loading} onChange={(next) => { setLoading(true); setPage(next) }}/></Card>
      <div className="space-y-3 md:hidden">{attempts.map((attempt) => <Card key={attempt.id} className="p-4"><div className="flex items-start justify-between gap-3"><div className="min-w-0"><h3 className="break-words font-bold text-ink">{attempt.student.name}</h3><p className="break-all text-xs text-muted">{attempt.student.email}</p></div><Badge status={attempt.status}/></div><div className="mt-4 grid grid-cols-2 gap-3 text-sm"><div><p className="text-xs text-muted">Score</p><p className="font-semibold tabular-nums text-ink">{formatResultScore(attempt.score, attempt.total_points)}</p><p className="text-xs tabular-nums text-muted">{formatResultPercent(attempt.percentage)}</p></div><div><p className="text-xs text-muted">Duration</p><p className="font-semibold tabular-nums text-ink">{formatDurationSeconds(attempt.duration_seconds)}</p></div><div className="col-span-2"><p className="text-xs text-muted">Submitted</p><p className="font-medium text-ink">{formatResultDate(attempt.submitted_at)}</p></div></div><div className="mt-4 flex justify-end"><AttemptActions attempt={attempt} quizId={quizId}/></div></Card>)}<Card><Pagination page={payload.meta?.current_page || page} lastPage={payload.meta?.last_page || 1} disabled={loading} onChange={(next) => { setLoading(true); setPage(next) }}/></Card></div>
    </>}
  </section>
}
