import { useEffect, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import LoadingScreen from '../../components/LoadingScreen'
import { useToast } from '../../context/useToast'
import { createQuiz, getQuiz, updateQuiz } from '../../api/quizzes'
import { listClassrooms } from '../../api/classrooms'
import { describeApiError, validationErrors } from '../../utils/errors'
import { toDateTimeLocal, toUtcIso } from '../../utils/dates'
import Alert from '../../components/ui/Alert'
import Button from '../../components/ui/Button'
import Card from '../../components/ui/Card'
import Checkbox from '../../components/ui/Checkbox'
import Input from '../../components/ui/Input'
import Textarea from '../../components/ui/Textarea'

const emptyQuiz = { title: '', description: '', duration: '30', start_date: '', end_date: '', max_attempts: '1', show_corrections: true }

export default function QuizFormPage() {
  const { quizId } = useParams()
  const editing = Boolean(quizId)
  const navigate = useNavigate()
  const showToast = useToast()
  const [values, setValues] = useState(emptyQuiz)
  const [errors, setErrors] = useState({})
  const [message, setMessage] = useState('')
  const [loading, setLoading] = useState(editing)
  const [submitting, setSubmitting] = useState(false)
  const [visibility, setVisibility] = useState('all_students')
  const [classroomIds, setClassroomIds] = useState([])
  const [classrooms, setClassrooms] = useState([])
  const [classError, setClassError] = useState('')

  useEffect(() => {
    let alive = true
    listClassrooms().then((rows) => { if (alive) setClassrooms(rows) }).catch(() => { if (alive) setClassError('Could not load your classes. Create a class or refresh before assigning this quiz.') })
    return () => { alive = false }
  }, [])

  useEffect(() => {
    let alive = true
    if (!editing) return undefined
    getQuiz(quizId)
      .then((quiz) => {
        if (alive) setValues({
          title: quiz.title || '',
          description: quiz.description || '',
          duration: String(quiz.duration ?? 30),
          start_date: toDateTimeLocal(quiz.start_date),
          end_date: toDateTimeLocal(quiz.end_date),
          max_attempts: String(quiz.max_attempts ?? 1),
          show_corrections: Boolean(quiz.show_corrections),
          visibility: quiz.visibility || 'all_students',
        })
        if (alive) { setVisibility(quiz.visibility || 'all_students'); setClassroomIds(quiz.classroom_ids || []) }
      })
      .catch((error) => alive && setMessage(describeApiError(error)))
      .finally(() => alive && setLoading(false))
    return () => { alive = false }
  }, [editing, quizId])

  const change = (event) => {
    const { name, value, type, checked } = event.target
    setValues((current) => ({ ...current, [name]: type === 'checkbox' ? checked : value }))
  }

  const submit = async (event) => {
    event.preventDefault()
    setErrors({})
    setMessage('')
    if (values.start_date && values.end_date && new Date(values.end_date) <= new Date(values.start_date)) {
      setErrors({ end_date: ['End date must be later than the start date.'] })
      return
    }
    setSubmitting(true)
    const payload = {
      title: values.title.trim(),
      description: values.description.trim() || null,
      duration: Number(values.duration),
      start_date: toUtcIso(values.start_date),
      end_date: toUtcIso(values.end_date),
      max_attempts: Number(values.max_attempts),
      show_corrections: values.show_corrections,
      visibility,
      classroom_ids: classroomIds,
    }
    try {
      const quiz = editing ? await updateQuiz(quizId, payload) : await createQuiz(payload)
      showToast(editing ? 'Quiz details saved.' : 'Draft quiz created.')
      navigate(`/teacher/quizzes/${quiz.id}`, { replace: true })
    } catch (error) {
      setErrors(validationErrors(error))
      setMessage(describeApiError(error))
    } finally {
      setSubmitting(false)
    }
  }

  if (loading) return <LoadingScreen label="Loading quiz details" />

  return (
    <main className="mx-auto max-w-3xl px-4 py-8 sm:px-6 lg:px-8 lg:py-11">
      <Link to={editing ? `/teacher/quizzes/${quizId}` : '/teacher/quizzes'} className="text-sm font-bold text-primary-700 no-underline hover:text-primary-900">← Back to quizzes</Link>
      <div className="mb-7 mt-5">
        <p className="text-xs font-extrabold uppercase tracking-[.2em] text-primary-700">Quiz setup</p>
        <h1 className="mt-2 text-3xl font-extrabold tracking-tight text-ink">{editing ? 'Edit quiz' : 'Create a quiz'}</h1>
        <p className="mt-2 text-sm text-muted">Set the details and timing. You can add questions before publishing.</p>
      </div>
      <form onSubmit={submit}>
       <Card className="space-y-6 p-5 sm:p-8">
        {message && <Alert tone="error">{message}</Alert>}
        <Input label="Title" id="title" name="title" maxLength={255} required value={values.title} onChange={change} error={errors.title} />
        <Textarea label="Description" id="description" name="description" optional rows="3" className="min-h-28 resize-y" value={values.description} onChange={change} error={errors.description} />
        <div className="grid gap-5 sm:grid-cols-2">
          <Input label="Duration (minutes)" id="duration" name="duration" type="number" min="1" max="600" required value={values.duration} onChange={change} error={errors.duration} />
          <Input label="Attempts per student" id="max_attempts" name="max_attempts" type="number" min="1" max="20" required value={values.max_attempts} onChange={change} error={errors.max_attempts} />
        </div>
        <div className="grid gap-5 sm:grid-cols-2">
          <Input label="Opens at" hint="Optional · your local time" id="start_date" name="start_date" type="datetime-local" value={values.start_date} onChange={change} error={errors.start_date} />
          <Input label="Closes at" hint="Optional · your local time" id="end_date" name="end_date" type="datetime-local" value={values.end_date} onChange={change} error={errors.end_date} />
        </div>
        <div className="rounded-xl bg-surface p-4">
          <Checkbox id="show_corrections" name="show_corrections" checked={values.show_corrections} onChange={change} label="Show corrections after submission" hint="Students can review their answers and correct options when results are released." />
        </div>
        <fieldset className="space-y-3 rounded-xl border border-border p-4"><legend className="px-1 text-sm font-bold text-ink">Who can take this quiz?</legend><label className="flex cursor-pointer items-start gap-3 rounded-lg p-2 hover:bg-surface"><input type="radio" name="visibility" value="all_students" checked={visibility === 'all_students'} onChange={() => setVisibility('all_students')} className="mt-1 accent-primary-600"/><span><span className="block text-sm font-semibold text-ink">All students</span><span className="text-xs text-muted">Anyone with a student account can access it.</span></span></label><label className="flex cursor-pointer items-start gap-3 rounded-lg p-2 hover:bg-surface"><input type="radio" name="visibility" value="classes_only" checked={visibility === 'classes_only'} onChange={() => setVisibility('classes_only')} className="mt-1 accent-primary-600"/><span><span className="block text-sm font-semibold text-ink">Selected classes</span><span className="text-xs text-muted">Only students in an assigned active class can access it.</span></span></label>{visibility === 'classes_only' && <div className="space-y-2 pl-2"><p className="text-xs font-bold text-muted">Assign to classes</p>{classError && <Alert tone="error">{classError}</Alert>}{classrooms.length ? <div className="max-h-48 space-y-2 overflow-y-auto">{classrooms.map((classroom) => <label key={classroom.id} className={`flex items-center gap-3 rounded-lg border border-border p-3 ${classroom.archived_at ? 'opacity-60' : ''}`}><input type="checkbox" disabled={Boolean(classroom.archived_at)} checked={classroomIds.includes(classroom.id)} onChange={(event) => setClassroomIds((current) => event.target.checked ? [...current, classroom.id] : current.filter((id) => id !== classroom.id))} className="h-4 w-4 accent-primary-600"/><span className="flex-1 text-sm font-semibold text-ink">{classroom.name}</span>{classroom.archived_at && <span className="text-xs text-muted">Archived</span>}</label>)}</div> : !classError && <p className="text-sm text-muted">Create a class first to restrict this quiz.</p>}{classroomIds.length === 0 && <p className="rounded-lg bg-accent/15 p-3 text-xs font-semibold text-ink">No class is assigned. Students will not see this quiz until you assign it to a class.</p>}</div>}</fieldset>
        <div className="flex flex-col-reverse justify-end gap-2 border-t border-border pt-5 sm:flex-row">
          <Button as={Link} variant="secondary" to={editing ? `/teacher/quizzes/${quizId}` : '/teacher/quizzes'}>Cancel</Button>
          <Button type="submit" loading={submitting}>{submitting ? 'Saving…' : editing ? 'Save changes' : 'Create draft'}</Button>
        </div>
       </Card>
      </form>
    </main>
  )
}
