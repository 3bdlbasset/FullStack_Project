import { useCallback, useEffect, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import ConfirmDialog from '../../components/ConfirmDialog'
import LoadingScreen from '../../components/LoadingScreen'
import { deleteQuestion, deleteQuiz, getQuiz, publishQuiz, unpublishQuiz } from '../../api/quizzes'
import { useToast } from '../../context/useToast'
import { formatDate } from '../../utils/dates'
import { getBusinessProblems, questionLockMessage } from '../../utils/errors'
import { isQuestionEditingLocked, markQuestionEditingLocked } from '../../utils/questionLocks'
import Alert from '../../components/ui/Alert'
import AnswerOption from '../../components/ui/AnswerOption'
import Badge from '../../components/ui/Badge'
import Button from '../../components/ui/Button'
import Card from '../../components/ui/Card'
import EmptyState from '../../components/ui/EmptyState'

export default function QuizDetailPage() {
  const { quizId } = useParams()
  const navigate = useNavigate()
  const showToast = useToast()
  const [quiz, setQuiz] = useState(null)
  const [loading, setLoading] = useState(true)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [locked, setLocked] = useState(() => isQuestionEditingLocked(quizId))
  const [questionToDelete, setQuestionToDelete] = useState(null)
  const [quizDeleteOpen, setQuizDeleteOpen] = useState(false)

  const load = useCallback(async () => {
    try { setQuiz(await getQuiz(quizId)); setError('') }
    catch (requestError) { setError(describeError(requestError)) }
    finally { setLoading(false) }
  }, [quizId])

  useEffect(() => {
    let active = true
    getQuiz(quizId)
      .then((result) => { if (active) { setQuiz(result); setError('') } })
      .catch((requestError) => { if (active) setError(describeError(requestError)) })
      .finally(() => { if (active) setLoading(false) })
    return () => { active = false }
  }, [quizId])

  const questionEditingLocked = Number(quiz?.attempts_count || 0) > 0 || locked || isQuestionEditingLocked(quizId)
  const togglePublish = async () => {
    setBusy(true); setError('')
    try {
      const result = quiz.status === 'published' ? await unpublishQuiz(quiz.id) : await publishQuiz(quiz.id)
      setQuiz((current) => ({ ...current, ...result }))
      showToast(quiz.status === 'published' ? 'Quiz moved back to draft.' : 'Quiz published successfully.')
    } catch (requestError) { setError(getBusinessProblems(requestError)) }
    finally { setBusy(false) }
  }

  const removeQuestion = async () => {
    if (!questionToDelete) return
    setBusy(true)
    try {
      await deleteQuestion(questionToDelete.id)
      showToast('Question removed.'); setQuestionToDelete(null); await load()
    } catch (requestError) {
      if (questionLockMessage(requestError)) { markQuestionEditingLocked(quizId); setLocked(true) }
      setError(getBusinessProblems(requestError))
    } finally { setBusy(false) }
  }

  const removeQuiz = async () => {
    setBusy(true)
    try { await deleteQuiz(quiz.id); showToast('Quiz deleted.'); navigate('/teacher/quizzes', { replace: true }) }
    catch (requestError) { setError(getBusinessProblems(requestError)); setQuizDeleteOpen(false) }
    finally { setBusy(false) }
  }

  if (loading) return <LoadingScreen label="Loading quiz" />
  if (!quiz) return <main className="mx-auto max-w-4xl space-y-4 px-4 py-10"><Alert tone="error">{error}</Alert><Button as={Link} variant="secondary" to="/teacher/quizzes">Back to quizzes</Button></main>

  return (
    <main className="mx-auto max-w-5xl px-4 py-8 sm:px-6 lg:px-8 lg:py-11">
      <Link to="/teacher/quizzes" className="text-sm font-semibold text-primary-700 no-underline hover:text-primary-900">← My quizzes</Link>
      <nav aria-label="Quiz sections" className="mt-4 inline-flex gap-1 rounded-2xl border border-border bg-card p-1.5 shadow-card"><span aria-current="page" className="rounded-xl bg-primary-500 px-3 py-2 text-sm font-bold text-white">Questions</span><Link to={`/teacher/quizzes/${quiz.id}/results`} className="rounded-xl px-3 py-2 text-sm font-bold text-muted no-underline transition hover:bg-primary-50 hover:text-primary-800">Results</Link></nav>
      <Card className="mt-5 p-5 sm:p-8">
        <div className="flex flex-col justify-between gap-5 md:flex-row md:items-start">
          <div className="min-w-0"><div className="flex flex-wrap items-center gap-3"><Badge status={quiz.status} /><span className="text-xs text-muted">{quiz.questions?.length ?? quiz.questions_count ?? 0} questions</span></div>
            <h1 className="mt-4 break-words text-3xl font-extrabold tracking-tight text-ink">{quiz.title}</h1>
            <p className="mt-2 max-w-2xl whitespace-pre-line text-sm leading-6 text-muted">{quiz.description || 'No description added yet.'}</p>
          </div>
          <div className="flex flex-wrap gap-2"><Button as={Link} variant="secondary" to={`/teacher/quizzes/${quiz.id}/edit`}>Edit details</Button><Button loading={busy} onClick={togglePublish}>{busy ? 'Saving…' : quiz.status === 'published' ? 'Unpublish' : 'Publish quiz'}</Button><Button variant="danger" disabled={busy} onClick={() => setQuizDeleteOpen(true)}>Delete</Button></div>
        </div>
        {error && <Alert tone="error" className="mt-5">{error}</Alert>}
        <div className="mt-7 grid gap-3 border-t border-border pt-5 sm:grid-cols-2 lg:grid-cols-4"><Info label="Duration" value={`${quiz.duration} minutes`} /><Info label="Attempts per student" value={quiz.max_attempts} /><Info label="Opens" value={formatDate(quiz.start_date)} /><Info label="Closes" value={formatDate(quiz.end_date)} /></div>
      </Card>

      <div className="mb-4 mt-9 flex flex-col justify-between gap-4 sm:flex-row sm:items-end"><div><p className="text-xs font-extrabold uppercase tracking-[.2em] text-primary-700">Question bank</p><h2 className="mt-2 text-2xl font-extrabold tracking-tight text-ink">Questions</h2></div>
        <Button className="self-start sm:self-auto" disabled={questionEditingLocked} title={questionEditingLocked ? 'Question editing is locked because this quiz has attempts.' : undefined} onClick={() => navigate(`/teacher/quizzes/${quiz.id}/questions/new`)}>＋ Add question</Button>
      </div>
      {questionEditingLocked && <Alert tone="warning" className="mb-4">This quiz already has attempts, so its questions are locked. Quiz details remain editable.</Alert>}
      {quiz.questions?.length ? <div className="space-y-4">{quiz.questions.map((question, index) => (
        <Card key={question.id} className="p-5 sm:p-6">
          <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-start"><div className="flex min-w-0 gap-3"><span className="grid h-8 w-8 shrink-0 place-items-center rounded-xl bg-primary-50 text-xs font-bold text-primary-800">{String(index + 1).padStart(2, '0')}</span><div className="min-w-0"><h3 className="font-bold leading-6 text-ink">{question.question_text}</h3><p className="mt-1 text-xs text-muted">{question.points} points</p></div></div>
            <div className="flex gap-2 pl-11 sm:pl-0"><Button size="sm" variant="secondary" disabled={questionEditingLocked} onClick={() => navigate(`/teacher/quizzes/${quiz.id}/questions/${question.id}/edit`)}>Edit</Button><Button size="sm" variant="danger" disabled={questionEditingLocked} onClick={() => setQuestionToDelete(question)}>Delete</Button></div>
          </div>
          <div className="mt-5 grid gap-2 sm:grid-cols-2">{question.options?.map((option, optionIndex) => <AnswerOption key={option.id} index={optionIndex} correct={Boolean(option.is_correct)}>{option.option_text}</AnswerOption>)}</div>
        </Card>
      ))}</div> : <EmptyState title="No questions yet" description="Add at least one question before publishing this quiz." />}
      {questionToDelete && <ConfirmDialog title="Delete this question?" description="This question and its options will be removed from the quiz." confirmLabel="Delete question" busy={busy} onCancel={() => setQuestionToDelete(null)} onConfirm={removeQuestion} />}
      {quizDeleteOpen && <ConfirmDialog title="Delete this quiz?" description="The quiz will be permanently removed. The API will refuse deletion if students have attempts." confirmLabel="Delete quiz" busy={busy} onCancel={() => setQuizDeleteOpen(false)} onConfirm={removeQuiz} />}
    </main>
  )
}

function Info({ label, value }) { return <div className="rounded-xl bg-surface px-4 py-3"><p className="text-[10px] font-bold uppercase tracking-[.16em] text-muted">{label}</p><p className="mt-1 text-sm font-semibold tabular-nums text-ink">{value}</p></div> }
function describeError(error) { return error.response?.data?.message || 'Could not load this quiz. Check your connection and try again.' }
