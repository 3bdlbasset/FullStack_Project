import { useEffect, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { listStudentQuizzes, startStudentAttempt } from '../../api/student'
import Alert from '../../components/ui/Alert'
import Badge from '../../components/ui/Badge'
import Button from '../../components/ui/Button'
import Card from '../../components/ui/Card'
import EmptyState from '../../components/ui/EmptyState'
import Input from '../../components/ui/Input'
import Modal from '../../components/ui/Modal'
import Pagination from '../../components/ui/Pagination'
import Skeleton from '../../components/ui/Skeleton'
import useDebouncedValue from '../../hooks/useDebouncedValue'
import { formatDate } from '../../utils/dates'
import { pluralize } from '../../utils/plurals'

const tabs = [
  { label: 'All', value: '' }, { label: 'Open', value: 'open' }, { label: 'Upcoming', value: 'upcoming' },
  { label: 'Completed', value: 'completed' }, { label: 'Closed', value: 'closed' },
]

export default function StudentQuizzesPage() {
  const [page, setPage] = useState(1)
  const [availability, setAvailability] = useState('')
  const [search, setSearch] = useState('')
  const [payload, setPayload] = useState(null)
  const [selected, setSelected] = useState(null)
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(true)
  const [starting, setStarting] = useState(false)
  const navigate = useNavigate()
  const [searchParams] = useSearchParams()
  const debouncedSearch = useDebouncedValue(search)

  useEffect(() => {
    let active = true
    listStudentQuizzes(page, { search: debouncedSearch || undefined, availability: availability || undefined })
      .then((result) => {
        if (!active) return
        setPayload(result)
        const retryQuiz = (result.data || []).find((quiz) => String(quiz.id) === searchParams.get('retry'))
        if (retryQuiz?.can_start && !retryQuiz.active_attempt_id) setSelected(retryQuiz)
        setError('')
      })
      .catch((requestError) => { if (active) setError(requestError.response?.data?.message || 'Could not load quizzes. Check your connection and try again.') })
      .finally(() => { if (active) setLoading(false) })
    return () => { active = false }
  }, [page, availability, debouncedSearch, searchParams])

  const begin = async () => {
    if (!selected) return
    setStarting(true); setError('')
    try {
      const result = await startStudentAttempt(selected.id)
      navigate(`/student/attempts/${result.attempt.id}`, { state: { quizTitle: selected.title } })
    } catch (requestError) { setError(requestError.response?.data?.message || 'Could not start this attempt. Refresh and try again.') }
    finally { setStarting(false) }
  }

  const quizzes = payload?.data || []
  return <main className="mx-auto max-w-7xl space-y-5 px-4 py-7 sm:px-6 lg:px-8 lg:py-9">
    <section className="flex flex-wrap items-end justify-between gap-4"><div><p className="text-xs font-extrabold uppercase tracking-[.16em] text-primary-700">Your learning space</p><h2 className="mt-2 text-2xl font-extrabold text-ink sm:text-3xl">Available quizzes</h2><p className="mt-2 text-sm text-muted">Choose a quiz when you’re ready. Starting an attempt begins its timer.</p></div><div className="w-full sm:w-72"><Input label="Search quizzes" id="student-quiz-search" placeholder="Search by title" value={search} onChange={(event) => { setLoading(true); setSearch(event.target.value); setPage(1) }}/></div></section>
    <div className="flex gap-2 overflow-x-auto pb-1" role="group" aria-label="Filter quizzes">{tabs.map((tab) => <button key={tab.value || 'all'} type="button" aria-pressed={availability === tab.value} onClick={() => { setLoading(true); setAvailability(tab.value); setPage(1) }} className={`shrink-0 rounded-full border px-4 py-2 text-xs font-bold transition-colors ${availability === tab.value ? 'border-primary-500 bg-primary-500 text-white' : 'border-border bg-card text-muted hover:text-ink'}`}>{tab.label}</button>)}</div>
    {error && <Alert tone="error">{error}</Alert>}
    {loading && !payload ? <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">{[1, 2, 3].map((item) => <Skeleton key={item} className="h-64"/>)}</div> : quizzes.length === 0 ? <Card className="p-6"><EmptyState title={search ? 'No matching quizzes' : 'No quizzes in this view'} description={search ? 'Try a different title or clear your search.' : 'Published quizzes that match this filter will appear here.'}/></Card> : <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">{quizzes.map((quiz) => {
      const activeAttemptId = quiz.active_attempt_id
      const reason = quiz.availability === 'upcoming' ? `Opens ${formatDate(quiz.start_date)}` : quiz.availability === 'closed' ? 'This quiz is closed' : quiz.attempts_remaining <= 0 ? 'No attempts remaining' : 'Unavailable right now'
      return <Card key={quiz.id} className="flex min-h-64 flex-col p-5 sm:p-6"><div className="flex flex-wrap items-center justify-between gap-3"><Badge status={quiz.completed ? 'completed' : quiz.availability}/><span className="text-xs tabular-nums text-muted">{quiz.attempts_used} of {quiz.max_attempts} used</span></div><h3 className="mt-4 text-lg font-extrabold text-ink">{quiz.title}</h3>{quiz.classes?.length > 0 && <div className="mt-2 flex flex-wrap gap-1.5" aria-label="Available through classes">{quiz.classes.map((classItem) => <span key={classItem.id} className="rounded-full bg-primary-50 px-2.5 py-1 text-[10px] font-bold text-primary-800 dark:bg-primary-900/70 dark:text-primary-100">{classItem.name}</span>)}</div>}{quiz.description && <p className="mt-2 line-clamp-2 text-sm leading-6 text-muted">{quiz.description}</p>}<div className="mt-4 flex flex-wrap gap-x-4 gap-y-2 text-xs text-muted"><span><strong className="tabular-nums text-ink">{quiz.duration}</strong> min</span><span>{pluralize(quiz.question_count ?? 0, 'question')}</span><span>{pluralize(quiz.attempts_remaining, 'attempt')} remaining</span></div><div className="mt-auto flex items-end justify-between gap-3 pt-6">{activeAttemptId ? <><span className="text-xs font-semibold text-primary-700">Attempt in progress</span><Button onClick={() => navigate(`/student/attempts/${activeAttemptId}`, { state: { quizTitle: quiz.title } })}>Resume</Button></> : quiz.completed && quiz.last_attempt_id ? <><span className="text-xs font-semibold text-muted">Your latest attempt is ready.</span><Button as={Link} to={`/student/attempts/${quiz.last_attempt_id}/result`}>View result</Button></> : quiz.can_start ? <><span className="text-xs text-muted">Ready when you are.</span><Button onClick={() => setSelected(quiz)}>Start quiz</Button></> : <><span className="max-w-40 text-xs font-semibold text-muted">{reason}</span><Button disabled variant="secondary">Unavailable</Button></>}</div></Card>
    })}</div>}
    {payload?.meta && <Card><Pagination page={payload.meta.current_page || page} lastPage={payload.meta.last_page || 1} disabled={loading} onChange={(next) => { setLoading(true); setPage(next) }}/></Card>}
    {selected && <Modal title="Ready to begin?" onClose={() => !starting && setSelected(null)} footer={<><Button variant="secondary" disabled={starting} onClick={() => setSelected(null)}>Not yet</Button><Button loading={starting} onClick={begin}>Start attempt</Button></>}><p><strong className="text-ink">{selected.title}</strong> · {selected.duration} minutes.</p><p className="mt-2">You have {pluralize(selected.attempts_remaining, 'attempt')} remaining. The timer starts when your attempt begins.</p></Modal>}
  </main>
}
