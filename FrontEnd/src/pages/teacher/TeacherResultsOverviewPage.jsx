import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { getTeacherResultsOverview } from '../../api/quizzes'
import useDebouncedValue from '../../hooks/useDebouncedValue'
import Alert from '../../components/ui/Alert'
import Badge from '../../components/ui/Badge'
import Button from '../../components/ui/Button'
import Card from '../../components/ui/Card'
import EmptyState from '../../components/ui/EmptyState'
import Input from '../../components/ui/Input'
import Pagination from '../../components/ui/Pagination'
import Skeleton from '../../components/ui/Skeleton'
import { formatDate } from '../../utils/dates'

export default function TeacherResultsOverviewPage() {
  const [search, setSearch] = useState('')
  const [sort, setSort] = useState('updated_at')
  const [direction, setDirection] = useState('desc')
  const [page, setPage] = useState(1)
  const [payload, setPayload] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const debouncedSearch = useDebouncedValue(search)

  useEffect(() => {
    let active = true
    getTeacherResultsOverview({ search: debouncedSearch || undefined, sort, direction, page })
      .then((result) => { if (active) { setPayload(result); setError('') } })
      .catch((requestError) => { if (active) setError(requestError.response?.data?.message || 'Could not load quiz results.') })
      .finally(() => { if (active) setLoading(false) })
    return () => { active = false }
  }, [debouncedSearch, sort, direction, page])

  const changeSort = (event) => {
    const nextSort = event.target.value
    setLoading(true)
    if (nextSort !== sort) { setSort(nextSort); setDirection('desc') }
    setPage(1)
  }
  const rows = payload?.data || []

  return <main className="mx-auto max-w-7xl space-y-5 px-4 py-7 sm:px-6 lg:px-8 lg:py-9">
    <section className="flex flex-wrap items-end justify-between gap-4"><div><p className="text-xs font-extrabold uppercase tracking-[.16em] text-primary-700">Insights</p><h2 className="mt-2 text-2xl font-extrabold text-ink sm:text-3xl">Results overview</h2><p className="mt-2 text-sm text-muted">Compare activity and outcomes across your quizzes.</p></div><div className="w-full sm:w-72"><Input label="Search quizzes" id="results-search" value={search} onChange={(event) => { setLoading(true); setSearch(event.target.value); setPage(1) }} placeholder="Search by title"/></div></section>
    {error && <Alert tone="error">{error}</Alert>}
    {loading && !payload ? <div className="space-y-3">{[1, 2, 3].map((item) => <Skeleton key={item} className="h-24"/>)}</div> : rows.length === 0 ? <Card className="p-6"><EmptyState title={search ? 'No matching quizzes' : 'No quiz results yet'} description={search ? 'Try another title.' : 'Quiz results will appear here after students finish an attempt.'}/></Card> : <Card className="overflow-hidden">
      <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border px-4 py-3 sm:px-6"><p className="text-xs text-muted">{payload?.meta?.total ?? rows.length} quizzes</p><div className="flex items-center gap-2"><label className="flex items-center gap-2 text-xs font-semibold text-muted">Sort by<select value={sort} onChange={changeSort} className="min-h-9 rounded-lg border border-border bg-card px-2 text-xs text-ink"><option value="updated_at">Recently updated</option><option value="title">Title</option><option value="attempts_count">Attempts</option><option value="average_percentage">Average score</option><option value="pass_rate">Pass rate</option><option value="last_attempt_at">Latest attempt</option></select></label><Button variant="secondary" size="sm" onClick={() => { setLoading(true); setDirection((current) => current === 'asc' ? 'desc' : 'asc') }} aria-label={`Sort ${direction === 'asc' ? 'descending' : 'ascending'}`}>{direction === 'asc' ? 'Ascending' : 'Descending'}</Button></div></div>
      <div className="hidden overflow-x-auto md:block"><table className="w-full min-w-[760px] text-left"><thead className="bg-surface text-[10px] font-extrabold uppercase tracking-wider text-muted"><tr><th className="px-6 py-3">Quiz</th><th className="px-4 py-3">Status</th><th className="px-4 py-3">Attempts</th><th className="px-4 py-3">Average</th><th className="px-4 py-3">Pass rate</th><th className="px-4 py-3">Last attempt</th><th className="px-4 py-3"></th></tr></thead><tbody className="divide-y divide-border">{rows.map((row) => <tr key={row.id} className="text-sm"><td className="px-6 py-4 font-bold text-ink">{row.title}</td><td className="px-4 py-4"><Badge status={row.status}/></td><td className="px-4 py-4 tabular-nums">{row.attempts_count}</td><td className="px-4 py-4 tabular-nums">{row.average_percentage === null ? '—' : `${row.average_percentage}%`}</td><td className="px-4 py-4 tabular-nums">{row.pass_rate === null ? '—' : `${row.pass_rate}%`}</td><td className="px-4 py-4 text-muted">{row.last_attempt_at ? formatDate(row.last_attempt_at) : '—'}</td><td className="px-4 py-4 text-right"><Button as={Link} variant="secondary" size="sm" to={`/teacher/quizzes/${row.id}/results`}>Open results</Button></td></tr>)}</tbody></table></div>
      <ul className="divide-y divide-border md:hidden">{rows.map((row) => <li key={row.id} className="space-y-3 p-4"><div className="flex items-start justify-between gap-3"><div className="min-w-0"><h3 className="truncate font-bold text-ink">{row.title}</h3><p className="mt-1 text-xs text-muted">{row.last_attempt_at ? `Last attempt ${formatDate(row.last_attempt_at)}` : 'No attempts yet'}</p></div><Badge status={row.status}/></div><div className="grid grid-cols-3 gap-2 text-xs"><div><span className="block text-muted">Attempts</span><strong className="tabular-nums text-ink">{row.attempts_count}</strong></div><div><span className="block text-muted">Average</span><strong className="tabular-nums text-ink">{row.average_percentage === null ? '—' : `${row.average_percentage}%`}</strong></div><div><span className="block text-muted">Pass rate</span><strong className="tabular-nums text-ink">{row.pass_rate === null ? '—' : `${row.pass_rate}%`}</strong></div></div><Button as={Link} variant="secondary" size="sm" to={`/teacher/quizzes/${row.id}/results`}>Open results</Button></li>)}</ul>
      <Pagination page={payload?.meta?.current_page || page} lastPage={payload?.meta?.last_page || 1} disabled={loading} onChange={(next) => { setPage(next); setLoading(true) }}/>
    </Card>}
  </main>
}
