import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { getStudentResult } from '../../api/student'
import Alert from '../../components/ui/Alert'
import Button from '../../components/ui/Button'
import Card from '../../components/ui/Card'
import Spinner from '../../components/ui/Spinner'
import CorrectionList from '../../components/student/CorrectionList'
import ResultSummary from '../../components/student/ResultSummary'

export default function StudentResultPage() {
  const { attemptId } = useParams()
  const [result, setResult] = useState(null)
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(true)
  useEffect(() => {
    let live = true
    getStudentResult(attemptId)
      .then((data) => { if (live) setResult(data) })
      .catch((requestError) => { if (live) setError(requestError.response?.data?.message || 'Your result is not available yet.') })
      .finally(() => { if (live) setLoading(false) })
    return () => { live = false }
  }, [attemptId])

  if (loading) return <main className="grid min-h-screen place-items-center bg-surface"><Card className="flex items-center gap-3 px-6 py-5"><Spinner/><span className="text-sm font-semibold text-muted">Loading your result…</span></Card></main>
  return <main className="mx-auto max-w-4xl space-y-5 px-4 py-7 sm:px-6 lg:px-8 lg:py-10"><header><Link to="/student" className="text-sm font-semibold text-primary-700 no-underline">← Back to dashboard</Link><h1 className="mt-3 text-3xl font-extrabold tracking-tight text-ink">{result?.quiz?.title || 'Quiz result'}</h1></header>{error && <Alert tone="error">{error}</Alert>}{result && <><ResultSummary result={result}/><CorrectionList questions={Array.isArray(result.questions) ? result.questions : null}/><div className="flex flex-wrap gap-3"><Button as={Link} variant="secondary" to="/student">Back to dashboard</Button>{result.can_retry && <Button as={Link} to={`/student?retry=${result.quiz.id}`}>Retry quiz</Button>}</div></>}</main>
}
