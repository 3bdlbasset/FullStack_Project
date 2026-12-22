import { useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import ConfirmDialog from '../../components/ConfirmDialog'
import Alert from '../../components/ui/Alert'
import Badge from '../../components/ui/Badge'
import Button from '../../components/ui/Button'
import Card from '../../components/ui/Card'
import EmptyState from '../../components/ui/EmptyState'
import Input from '../../components/ui/Input'
import Pagination from '../../components/ui/Pagination'
import Skeleton from '../../components/ui/Skeleton'
import { useToast } from '../../context/useToast'
import { deleteQuiz, duplicateQuiz, listQuizzes, publishQuiz, unpublishQuiz } from '../../api/quizzes'
import useDebouncedValue from '../../hooks/useDebouncedValue'
import { getBusinessProblems } from '../../utils/errors'
import { pluralize } from '../../utils/plurals'

const statusFilters = [{ label: 'All quizzes', value: '' }, { label: 'Draft', value: 'draft' }, { label: 'Published', value: 'published' }]

export default function QuizListPage() {
  const [page, setPage] = useState(1)
  const [payload, setPayload] = useState(null)
  const [loading, setLoading] = useState(true)
  const [busyId, setBusyId] = useState(null)
  const [pendingDelete, setPendingDelete] = useState(null)
  const [deleting, setDeleting] = useState(false)
  const [status, setStatus] = useState('')
  const [search, setSearch] = useState('')
  const [sort, setSort] = useState('updated_at')
  const [direction, setDirection] = useState('desc')
  const [reloadKey, setReloadKey] = useState(0)
  const [error, setError] = useState('')
  const debouncedSearch = useDebouncedValue(search)
  const showToast = useToast()
  const navigate = useNavigate()

  useEffect(() => {
    let active = true
    listQuizzes(page, { search: debouncedSearch || undefined, status: status || undefined, sort, direction })
      .then((result) => { if (active) { setPayload(result); setError('') } })
      .catch((requestError) => { if (active) setError(getBusinessProblems(requestError)) })
      .finally(() => { if (active) setLoading(false) })
    return () => { active = false }
  }, [page, debouncedSearch, status, sort, direction, reloadKey])

  const changeVisibility = async (quiz) => {
    setBusyId(quiz.id)
    try {
      const updated = quiz.status === 'published' ? await unpublishQuiz(quiz.id) : await publishQuiz(quiz.id)
      setPayload((current) => ({ ...current, data: current.data.map((item) => item.id === quiz.id ? { ...item, ...updated } : item) }))
      showToast(quiz.status === 'published' ? 'Quiz moved back to draft.' : 'Quiz published successfully.')
    } catch (requestError) { showToast(getBusinessProblems(requestError), 'error') }
    finally { setBusyId(null) }
  }

  const copyQuiz = async (quiz) => {
    setBusyId(quiz.id)
    try {
      const duplicate = await duplicateQuiz(quiz.id)
      showToast('Quiz duplicated as a draft.')
      navigate(`/teacher/quizzes/${duplicate.id}/edit`)
    } catch (requestError) { showToast(getBusinessProblems(requestError), 'error') }
    finally { setBusyId(null) }
  }

  const confirmDelete = async () => {
    if (!pendingDelete) return
    setDeleting(true)
    try {
      await deleteQuiz(pendingDelete.id)
      showToast('Quiz deleted.')
      setPendingDelete(null)
      setReloadKey((current) => current + 1)
    } catch (requestError) { showToast(getBusinessProblems(requestError), 'error') }
    finally { setDeleting(false) }
  }

  const quizzes = payload?.data || []
  const meta = payload?.meta
  return <main className="mx-auto max-w-7xl space-y-5 px-4 py-7 sm:px-6 lg:px-8 lg:py-9">
    <section className="flex flex-wrap items-end justify-between gap-4"><div><p className="text-xs font-extrabold uppercase tracking-[.16em] text-primary-700">Workspace</p><h2 className="mt-2 text-2xl font-extrabold text-ink sm:text-3xl">My quizzes</h2><p className="mt-2 text-sm text-muted">Create, organize, and publish your evaluations.</p></div><Button as={Link} to="/teacher/quizzes/new">＋ Create quiz</Button></section>
    <Card className="space-y-4 p-4 sm:p-5"><div className="grid gap-3 sm:grid-cols-[minmax(0,1fr)_220px_auto] sm:items-end"><Input label="Search quizzes" id="quiz-search" placeholder="Search by title" value={search} onChange={(event) => { setLoading(true); setSearch(event.target.value); setPage(1) }}/><label className="block text-xs font-bold text-muted" htmlFor="quiz-sort">Sort by<select id="quiz-sort" className="mt-1 min-h-11 w-full rounded-xl border border-border bg-card px-3 text-sm text-ink" value={sort} onChange={(event) => { setLoading(true); setSort(event.target.value); setPage(1) }}><option value="updated_at">Recently updated</option><option value="title">Title</option><option value="attempts_count">Attempts</option></select></label><Button variant="secondary" size="sm" className="w-fit" onClick={() => { setLoading(true); setDirection((current) => current === 'asc' ? 'desc' : 'asc') }} aria-label={`Sort ${direction === 'asc' ? 'descending' : 'ascending'}`}>Order: {direction === 'asc' ? 'A–Z' : 'Z–A'}</Button></div><div className="flex flex-wrap gap-2" role="group" aria-label="Filter quiz status">{statusFilters.map((filter) => <button key={filter.value || 'all'} type="button" aria-pressed={status === filter.value} onClick={() => { setLoading(true); setStatus(filter.value); setPage(1) }} className={`rounded-full border px-4 py-2 text-xs font-bold transition-colors ${status === filter.value ? 'border-primary-500 bg-primary-500 text-white' : 'border-border bg-card text-muted hover:text-ink'}`}>{filter.label}</button>)}</div></Card>
    {error && <Alert tone="error">{error}</Alert>}
    {loading && !payload ? <div className="space-y-3">{[1, 2, 3].map((item) => <Skeleton key={item} className="h-28"/>)}</div> : quizzes.length === 0 ? <Card className="p-6"><EmptyState icon="＋" title={search || status ? 'No quizzes match these filters' : 'Create your first quiz'} description={search || status ? 'Adjust the search or status filter.' : 'Draft a quiz, add questions, then publish when it’s ready for students.'} action={!search && !status && <Button as={Link} to="/teacher/quizzes/new">Create your first quiz</Button>}/></Card> : <Card className="overflow-hidden">
      <div className="hidden grid-cols-[minmax(0,1fr)_130px_140px_100px_100px] gap-4 border-b border-border bg-surface px-6 py-3 text-[10px] font-extrabold uppercase tracking-[.15em] text-muted md:grid"><span>Quiz</span><span>Status</span><span>Questions</span><span>Duration</span><span className="text-right">Actions</span></div>
      <div className="divide-y divide-border">{quizzes.map((quiz) => <article key={quiz.id} className="grid gap-4 px-4 py-5 md:grid-cols-[minmax(0,1fr)_130px_140px_100px_100px] md:items-center md:px-6"><div className="min-w-0"><Link to={`/teacher/quizzes/${quiz.id}`} className="block truncate font-bold text-ink no-underline hover:text-primary-700">{quiz.title}</Link><p className="mt-1 line-clamp-1 text-sm text-muted">{quiz.description || 'No description added'}</p></div><div><span className="mb-1 block text-[10px] font-extrabold uppercase tracking-wider text-muted md:hidden">Status</span><Badge status={quiz.status}/></div><div className="text-sm text-muted"><span className="mb-1 block text-[10px] font-extrabold uppercase tracking-wider text-muted md:hidden">Questions</span>{pluralize(quiz.questions_count ?? 0, 'question')}</div><div className="text-sm text-muted"><span className="mb-1 block text-[10px] font-extrabold uppercase tracking-wider text-muted md:hidden">Duration</span>{quiz.duration} min</div><div className="flex justify-start md:justify-end"><details className="relative"><summary className="flex min-h-10 cursor-pointer list-none items-center gap-2 rounded-lg border border-border px-3 text-xs font-bold text-ink focus-visible:ring-2 focus-visible:ring-primary-400" aria-label={`Actions for ${quiz.title}`}>Actions <span aria-hidden="true">⌄</span></summary><div className="absolute right-0 z-20 mt-1 grid w-44 gap-1 rounded-xl border border-border bg-card p-2 shadow-pop"><Link className="rounded-lg px-3 py-2 text-sm text-ink no-underline hover:bg-surface" to={`/teacher/quizzes/${quiz.id}/edit`}>Edit</Link><Link className="rounded-lg px-3 py-2 text-sm text-ink no-underline hover:bg-surface" to={`/teacher/quizzes/${quiz.id}`}>Open</Link><Link className="rounded-lg px-3 py-2 text-sm text-ink no-underline hover:bg-surface" to={`/teacher/quizzes/${quiz.id}/results`}>Results</Link><button type="button" disabled={busyId === quiz.id} onClick={() => copyQuiz(quiz)} className="rounded-lg px-3 py-2 text-left text-sm text-ink hover:bg-surface disabled:opacity-50">{busyId === quiz.id ? 'Working…' : 'Duplicate'}</button><button type="button" disabled={busyId === quiz.id} onClick={() => changeVisibility(quiz)} className="rounded-lg px-3 py-2 text-left text-sm text-ink hover:bg-surface disabled:opacity-50">{quiz.status === 'published' ? 'Unpublish' : 'Publish'}</button><button type="button" onClick={() => setPendingDelete(quiz)} className="rounded-lg px-3 py-2 text-left text-sm text-danger-ink hover:bg-danger-tint">Delete</button></div></details></div></article>)}</div>
      <Pagination page={meta?.current_page || page} lastPage={meta?.last_page || 1} disabled={loading} onChange={(next) => { setLoading(true); setPage(next) }}/>
    </Card>}
    {pendingDelete && <ConfirmDialog title="Delete this quiz?" description={`“${pendingDelete.title}” will be deleted permanently. Quizzes with attempts cannot be deleted.`} confirmLabel="Delete quiz" busy={deleting} onCancel={() => setPendingDelete(null)} onConfirm={confirmDelete}/>}
  </main>
}
