import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { useLocation, useNavigate, useParams } from 'react-router-dom'
import { getStudentAttempt, getStudentResult, listStudentAttempts, submitStudentAttempt } from '../../api/student'
import Alert from '../../components/ui/Alert'
import Button from '../../components/ui/Button'
import Card from '../../components/ui/Card'
import Spinner from '../../components/ui/Spinner'
import ExamHeader from '../../components/student/ExamHeader'
import QuestionNavigator from '../../components/student/QuestionNavigator'
import QuestionView from '../../components/student/QuestionView'
import SaveStatus from '../../components/student/SaveStatus'
import SubmitDialog from '../../components/student/SubmitDialog'
import useAttemptAnswers from '../../hooks/useAttemptAnswers'
import useCountdown from '../../hooks/useCountdown'

const wait = (ms) => new Promise((resolve) => window.setTimeout(resolve, ms))

export default function StudentExamPage() {
  const { attemptId } = useParams()
  const navigate = useNavigate()
  const location = useLocation()
  const [attempt, setAttempt] = useState(null)
  const [quizTitle, setQuizTitle] = useState(location.state?.quizTitle || '')
  const [deadline, setDeadline] = useState(null)
  const [current, setCurrent] = useState(0)
  const [flags, setFlags] = useState({})
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(true)
  const [submitOpen, setSubmitOpen] = useState(false)
  const [submitting, setSubmitting] = useState(false)
  const [submitFailure, setSubmitFailure] = useState(false)
  const autoSubmitStarted = useRef(false)
  const { seconds, announcement, formatted } = useCountdown(deadline)
  const answerSync = useAttemptAnswers(attemptId)
  const { hydrate } = answerSync

  const refresh = useCallback(async () => {
    const fresh = await getStudentAttempt(attemptId)
    if (fresh.status !== 'in_progress') {
      navigate(`/student/attempts/${attemptId}/result`, { replace: true })
      return null
    }
    hydrate(fresh.answers)
    setAttempt(fresh)
    setDeadline(Date.now() + Math.max(0, Number(fresh.remaining_seconds) || 0) * 1000)
    return fresh
  }, [attemptId, hydrate, navigate])

  useEffect(() => {
    let live = true
    getStudentAttempt(attemptId).then(async (fresh) => {
      if (!live) return
      if (fresh.status !== 'in_progress') { navigate(`/student/attempts/${attemptId}/result`, { replace: true }); return }
      hydrate(fresh.answers)
      setAttempt(fresh)
      setDeadline(Date.now() + Math.max(0, Number(fresh.remaining_seconds) || 0) * 1000)
      if (!location.state?.quizTitle) listStudentAttempts(1).then((history) => { const found = history.data?.find((item) => String(item.id) === String(attemptId)); if (live && found) setQuizTitle(found.quiz.title) }).catch(() => undefined)
    }).catch((requestError) => { if (live) setError(requestError.response?.data?.message || 'Could not resume this attempt.') }).finally(() => { if (live) setLoading(false) })
    return () => { live = false }
  }, [attemptId, hydrate, location.state?.quizTitle, navigate])

  useEffect(() => {
    if (!attempt || !deadline) return undefined
    const sync = () => { if (document.visibilityState === 'visible') refresh().catch(() => setError('Could not sync the timer. Your local countdown continues.')) }
    const timer = window.setInterval(() => { if (navigator.onLine) refresh().catch(() => setError('Could not sync the timer. Your local countdown continues.')) }, 60000)
    document.addEventListener('visibilitychange', sync)
    return () => { window.clearInterval(timer); document.removeEventListener('visibilitychange', sync) }
  }, [attempt, deadline, refresh])

  const questions = useMemo(() => attempt?.questions || [], [attempt?.questions])
  const question = questions[current]
  const answered = useMemo(() => questions.filter((item) => answerSync.answers[item.id] !== undefined && answerSync.answers[item.id] !== null).length, [questions, answerSync.answers])

  const routeToResult = useCallback(async () => {
    try { await getStudentResult(attemptId) } catch { /* The result screen will show a recoverable error if it is not ready. */ }
    navigate(`/student/attempts/${attemptId}/result`, { replace: true, state: { quizTitle } })
  }, [attemptId, navigate, quizTitle])

  const submit = useCallback(async (automatic = false) => {
    if (submitting) return
    setSubmitting(true); setSubmitFailure(false); setError('')
    await answerSync.flush()
    const payload = questions.map((item) => ({ question_id: Number(item.id), option_id: answerSync.answers[item.id] ?? null }))
    const retries = automatic ? 4 : 1
    for (let attemptNumber = 0; attemptNumber < retries; attemptNumber += 1) {
      try {
        await submitStudentAttempt(attemptId, payload, automatic ? 750 : undefined)
        await routeToResult()
        return
      } catch (requestError) {
        if ([409, 422].includes(requestError.response?.status)) {
          await routeToResult()
          return
        }
        if (attemptNumber + 1 < retries) { await wait(250); continue }
        setSubmitFailure(true)
        setError(automatic ? 'We could not reach the server to submit automatically. Reconnect and retry now.' : requestError.response?.data?.message || 'Could not submit. Your answers are still here; please retry.')
      }
    }
    setSubmitting(false)
  }, [answerSync, attemptId, routeToResult, submitting, questions])

  useEffect(() => {
    if (seconds === 0 && attempt?.status === 'in_progress' && !autoSubmitStarted.current) {
      autoSubmitStarted.current = true
      submit(true)
    }
  }, [attempt?.status, seconds, submit])

  useEffect(() => {
    if (!attempt || attempt.status !== 'in_progress') return undefined
    const warn = (event) => { event.preventDefault(); event.returnValue = '' }
    window.addEventListener('beforeunload', warn)
    return () => window.removeEventListener('beforeunload', warn)
  }, [attempt])

  const selectAnswer = (optionId) => { if (!question) return; answerSync.setAnswer(question.id, optionId).catch((requestError) => {
    if ([409, 422].includes(requestError.response?.status)) refresh().catch(() => setError('Could not refresh this attempt.'))
    else if (!navigator.onLine) setError('You are offline. Your answer is stored on this device and will sync when you reconnect.')
  }) }

  if (loading) return <main className="grid min-h-screen place-items-center bg-surface"><Card className="flex items-center gap-3 px-6 py-5"><Spinner/><span className="text-sm font-semibold text-muted">Loading your attempt…</span></Card></main>
  if (!attempt) return <main className="mx-auto max-w-xl px-4 py-12"><Alert tone="error">{error || 'This attempt could not be loaded.'}</Alert><Button className="mt-5" onClick={() => navigate('/student')}>Back to dashboard</Button></main>

  return <div className="min-h-screen bg-surface pb-24 sm:pb-10"><ExamHeader title={quizTitle || 'Quiz attempt'} formatted={formatted} seconds={seconds} answered={answered} total={questions.length} announcement={announcement}/>
    <main className="mx-auto grid max-w-5xl gap-5 px-4 py-5 sm:px-6 lg:grid-cols-[minmax(0,1fr)_220px] lg:py-8">
      <div className="min-w-0 space-y-4"><div className="lg:hidden"><QuestionNavigator questions={questions} answers={answerSync.answers} current={current} flags={flags} onGo={setCurrent}/></div>{error && <Alert tone="error">{error}</Alert>}{!answerSync.online && <Alert tone="warning">Offline, answers will sync when you reconnect.</Alert>}{submitFailure && <Button variant="secondary" onClick={() => submit(true)}>Retry auto-submit</Button>}
        {question ? <QuestionView question={question} index={current} selected={answerSync.answers[question.id]} onSelect={selectAnswer} onClear={() => selectAnswer(null)} flag={Boolean(flags[question.id])} onFlag={() => setFlags((value) => ({ ...value, [question.id]: !value[question.id] }))} saveState={answerSync.states[question.id]} onRetry={() => answerSync.retryFailed()}/> : <Card className="p-6 text-sm text-muted">This attempt has no questions available.</Card>}
        <div className="hidden items-center justify-between sm:flex"><Button variant="secondary" disabled={current <= 0} onClick={() => setCurrent((value) => value - 1)}>← Previous</Button><SaveStatus online={answerSync.online} allSaved={answerSync.allSaved} hasFailures={Object.values(answerSync.states).includes('failed')}/><Button variant="secondary" disabled={current >= questions.length - 1} onClick={() => setCurrent((value) => value + 1)}>Next →</Button></div>
      </div>
      <aside className="hidden lg:block"><div className="sticky top-44 space-y-4"><QuestionNavigator questions={questions} answers={answerSync.answers} current={current} flags={flags} onGo={setCurrent}/><SaveStatus online={answerSync.online} allSaved={answerSync.allSaved} hasFailures={Object.values(answerSync.states).includes('failed')}/></div></aside>
    </main>
    <div className="fixed inset-x-0 bottom-0 z-20 border-t border-border bg-card/95 px-3 py-3 pb-[max(env(safe-area-inset-bottom),.75rem)] shadow-pop backdrop-blur sm:hidden"><div className="mx-auto flex max-w-lg items-center justify-between gap-2"><Button variant="secondary" size="sm" disabled={current <= 0} onClick={() => setCurrent((value) => value - 1)}>Previous</Button><span className="text-xs font-semibold tabular-nums text-muted">{current + 1} / {questions.length}</span><Button variant="secondary" size="sm" disabled={current >= questions.length - 1} onClick={() => setCurrent((value) => value + 1)}>Next</Button><Button size="sm" onClick={() => setSubmitOpen(true)}>Submit</Button></div><div className="mt-2 text-center"><SaveStatus online={answerSync.online} allSaved={answerSync.allSaved} hasFailures={Object.values(answerSync.states).includes('failed')}/></div></div>
    <div className="mx-auto hidden max-w-5xl justify-end px-6 sm:flex"><Button onClick={() => setSubmitOpen(true)}>Submit attempt</Button></div>
    <SubmitDialog open={submitOpen} answered={answered} total={questions.length} busy={submitting} onCancel={() => setSubmitOpen(false)} onSubmit={() => submit(false)}/>
  </div>
}
