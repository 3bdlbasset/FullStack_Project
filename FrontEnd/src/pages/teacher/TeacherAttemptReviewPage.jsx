import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { getQuizAttemptReview } from '../../api/teacherResults'
import Alert from '../../components/ui/Alert'
import AnswerOption from '../../components/ui/AnswerOption'
import Badge from '../../components/ui/Badge'
import Button from '../../components/ui/Button'
import Card from '../../components/ui/Card'
import EmptyState from '../../components/ui/EmptyState'
import Spinner from '../../components/ui/Spinner'
import { formatResultDate, formatResultPercent, formatResultScore } from '../../utils/resultFormatting'

function ReviewAnswer({ question }) {
  return <div className="grid gap-3 sm:grid-cols-2"><div><p className={`mb-1 text-xs font-bold ${question.is_correct ? 'text-success-ink' : 'text-danger-ink'}`}><span aria-hidden="true">{question.is_correct ? '✓' : '!'}</span> Your answer · {question.is_correct ? 'Correct' : 'Incorrect'}</p><AnswerOption index="Y" correct={question.is_correct}>{question.selected_option?.option_text || 'No answer selected'}</AnswerOption></div><div><p className="mb-1 text-xs font-bold text-success-ink"><span aria-hidden="true">✓</span> Correct option</p><AnswerOption index="C" correct>{question.correct_option?.option_text || 'No correct option provided'}</AnswerOption></div></div>
}

export default function TeacherAttemptReviewPage() {
  const { quizId, attemptId } = useParams()
  const [review, setReview] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [reloadKey, setReloadKey] = useState(0)
  useEffect(() => {
    let active = true
    getQuizAttemptReview(quizId, attemptId)
      .then((data) => { if (active) { setReview(data); setError('') } })
      .catch((requestError) => { if (active) setError(requestError.response?.data?.message || 'Could not load this attempt review.') })
      .finally(() => { if (active) setLoading(false) })
    return () => { active = false }
  }, [attemptId, quizId, reloadKey])

  if (loading && !review) return <main className="grid min-h-screen place-items-center bg-surface"><Card className="flex items-center gap-3 px-6 py-5"><Spinner/><span className="text-sm text-muted">Loading attempt review…</span></Card></main>
  if (!review) return <main className="mx-auto max-w-3xl space-y-4 px-4 py-10"><Alert tone="error">{error || 'Attempt review is unavailable.'}</Alert><div className="flex flex-wrap gap-2"><Button as={Link} variant="secondary" to={`/teacher/quizzes/${quizId}/results?tab=attempts`}>Back to attempts</Button><Button variant="ghost" onClick={() => { setLoading(true); setReloadKey((value) => value + 1) }}>Retry</Button></div></main>

  return <main className="mx-auto max-w-5xl space-y-5 px-4 py-7 sm:px-6 lg:px-8 lg:py-10"><header><Link to={`/teacher/quizzes/${quizId}/results?tab=attempts`} className="text-sm font-semibold text-primary-700 no-underline">← Back to attempts</Link><div className="mt-4 flex flex-wrap items-center gap-3"><Badge status={review.status}/><span className="text-xs text-muted">{formatResultDate(review.submitted_at)}</span></div><h1 className="mt-2 break-words text-3xl font-extrabold tracking-tight text-ink">{review.student.name}</h1><p className="mt-1 break-all text-sm text-muted">{review.student.email} · {review.quiz.title}</p><p className="mt-3 text-sm font-semibold tabular-nums text-ink">Score {formatResultScore(review.score, review.total_points)} · {formatResultPercent(review.percentage)}</p></header>{error && <Alert tone="error">{error}</Alert>}
    {review.questions.length ? <div className="space-y-4">{review.questions.map((question, index) => <Card key={question.question_id} className="space-y-4 p-5 sm:p-6"><div className="flex flex-wrap items-start justify-between gap-3"><div className="min-w-0"><p className="text-xs font-bold uppercase tracking-wider text-primary-700">Question {index + 1}</p><h2 className="mt-2 break-words font-bold leading-6 text-ink">{question.question_text}</h2></div><p className="shrink-0 rounded-lg bg-surface px-3 py-2 text-xs font-bold tabular-nums text-ink">{question.points_earned} / {question.points} points</p></div><ReviewAnswer question={question}/></Card>)}</div> : <EmptyState title="No questions in this attempt" description="This quiz did not contain any questions when the attempt was recorded."/>}
  </main>
}
