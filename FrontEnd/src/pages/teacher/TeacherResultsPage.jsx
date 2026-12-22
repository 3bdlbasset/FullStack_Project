import { useEffect, useState } from 'react'
import { Link, useParams, useSearchParams } from 'react-router-dom'
import { getQuiz } from '../../api/quizzes'
import { getQuizStats } from '../../api/teacherResults'
import LoadingScreen from '../../components/LoadingScreen'
import Alert from '../../components/ui/Alert'
import Button from '../../components/ui/Button'
import EmptyState from '../../components/ui/EmptyState'
import ResultsTabs from '../../components/teacher/ResultsTabs'
import ScoreDistributionChart from '../../components/teacher/ScoreDistributionChart'
import QuestionStatistics from '../../components/teacher/QuestionStatistics'
import StatCard from '../../components/teacher/StatCard'
import TeacherAttemptsTable from '../../components/teacher/TeacherAttemptsTable'
import { formatResultPercent, formatResultScore } from '../../utils/resultFormatting'

export default function TeacherResultsPage() {
  const { quizId } = useParams()
  const [searchParams] = useSearchParams()
  const [quiz, setQuiz] = useState(null)
  const [stats, setStats] = useState(null)
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(true)
  const [reloadKey, setReloadKey] = useState(0)
  const reload = () => { setLoading(true); setError(''); setStats(null); setQuiz(null); setReloadKey((value) => value + 1) }

  useEffect(() => {
    let active = true
    const load = () => {
      Promise.all([getQuizStats(quizId), getQuiz(quizId)])
        .then(([nextStats, nextQuiz]) => { if (active) { setStats(nextStats); setQuiz(nextQuiz); setError('') } })
        .catch((requestError) => { if (active) setError(requestError.response?.data?.message || 'Could not load quiz results.') })
        .finally(() => { if (active) setLoading(false) })
    }
    load()
    return () => { active = false }
  }, [quizId, reloadKey])

  if (loading && !stats) return <LoadingScreen label="Loading quiz results" />
  const counts = stats?.counts || {}
  const scores = stats?.scores || {}
  const finishedCount = (counts.submitted || 0) + (counts.expired || 0)
  const passRate = finishedCount > 0 ? (scores.pass_count / finishedCount) * 100 : null
  const attemptsTab = searchParams.get('tab') === 'attempts'

  return <main className="mx-auto max-w-7xl space-y-6 px-4 py-7 sm:px-6 lg:px-8 lg:py-10">
    <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-end"><div><Link to={`/teacher/quizzes/${quizId}`} className="text-sm font-semibold text-primary-700 no-underline">← {quiz?.title || 'Quiz details'}</Link><p className="mt-4 text-xs font-extrabold uppercase tracking-[.2em] text-primary-700">Teacher workspace</p><h1 className="mt-2 text-3xl font-extrabold tracking-tight text-ink sm:text-4xl">Results & statistics</h1><p className="mt-2 text-sm text-muted">{quiz?.title || 'Quiz results'}</p></div><ResultsTabs/></header>
    {error && <Alert tone="error">{error}<Button variant="ghost" size="sm" className="ml-2" onClick={reload}>Retry</Button></Alert>}
    {!attemptsTab && stats && <>
      {counts.total_attempts === 0 && <Alert tone="info">No students have attempted this quiz yet. Statistics will appear when attempts are submitted.</Alert>}
      <section aria-label="Quiz performance summary" className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-7">
        <StatCard label="Total attempts" value={counts.total_attempts ?? 0}/>
        <StatCard label="Students" value={counts.distinct_students ?? 0}/>
        <StatCard label="Average score" value={formatResultScore(scores.average, stats.total_points)} detail={`${finishedCount} finished attempts`}/>
        <StatCard label="Average percentage" value={formatResultPercent(scores.average_percentage)}/>
        <StatCard label="Highest score" value={formatResultScore(scores.max, stats.total_points)}/>
        <StatCard label="Lowest score" value={formatResultScore(scores.min, stats.total_points)}/>
        <StatCard label="Pass rate" value={formatResultPercent(passRate)} detail={`${scores.pass_count ?? 0} passed · threshold ${formatResultPercent(scores.pass_percentage_threshold)}`}/>
      </section>
      <ScoreDistributionChart distribution={stats.score_distribution || []}/>
      {stats.questions?.length ? <QuestionStatistics questions={stats.questions} quizQuestions={quiz?.questions}/> : <EmptyState title="No questions to report" description="Add questions to this quiz to see their performance here."/>}
      <div className="flex justify-end"><Button as={Link} to={`/teacher/quizzes/${quizId}/results?tab=attempts`}>View attempts</Button></div>
    </>}
    {attemptsTab && <TeacherAttemptsTable/>}
  </main>
}
