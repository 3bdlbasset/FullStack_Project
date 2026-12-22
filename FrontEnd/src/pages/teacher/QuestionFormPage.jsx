import { useEffect, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import Alert from '../../components/ui/Alert'
import Button from '../../components/ui/Button'
import Card from '../../components/ui/Card'
import FieldError from '../../components/FieldError'
import Input from '../../components/ui/Input'
import OptionLetter from '../../components/ui/OptionLetter'
import Radio from '../../components/ui/Radio'
import Textarea from '../../components/ui/Textarea'
import LoadingScreen from '../../components/LoadingScreen'
import { createQuestion, getQuiz, updateQuestion } from '../../api/quizzes'
import { useToast } from '../../context/useToast'
import { describeApiError, questionLockMessage, validationErrors } from '../../utils/errors'
import { isQuestionEditingLocked, markQuestionEditingLocked } from '../../utils/questionLocks'

const newOption = () => ({ option_text: '', is_correct: false })

export default function QuestionFormPage() {
  const { quizId, questionId } = useParams()
  const editing = Boolean(questionId)
  const navigate = useNavigate()
  const showToast = useToast()
  const [quiz, setQuiz] = useState(null)
  const [values, setValues] = useState({ question_text: '', points: '1', options: [{ ...newOption(), is_correct: true }, newOption()] })
  const [errors, setErrors] = useState({})
  const [message, setMessage] = useState('')
  const [loading, setLoading] = useState(true)
  const [submitting, setSubmitting] = useState(false)
  const [locked, setLocked] = useState(() => isQuestionEditingLocked(quizId))

  useEffect(() => {
    let alive = true
    getQuiz(quizId)
      .then((result) => {
        if (!alive) return
        setQuiz(result)
        if (editing) {
          const question = result.questions?.find((item) => String(item.id) === String(questionId))
          if (!question) {
            setMessage('That question is not part of this quiz.')
            return
          }
          setValues({
            question_text: question.question_text,
            points: String(question.points ?? 1),
            options: question.options.map((option) => ({ option_text: option.option_text, is_correct: Boolean(option.is_correct) })),
          })
        }
      })
      .catch((error) => alive && setMessage(describeApiError(error)))
      .finally(() => alive && setLoading(false))
    return () => { alive = false }
  }, [quizId, questionId, editing])

  const updateOption = (index, value) => setValues((current) => ({
    ...current,
    options: current.options.map((option, optionIndex) => ({ ...option, ...(optionIndex === index ? value : {}) })),
  }))

  const chooseCorrect = (index) => setValues((current) => ({
    ...current,
    options: current.options.map((option, optionIndex) => ({ ...option, is_correct: optionIndex === index })),
  }))

  const addOption = () => setValues((current) => ({ ...current, options: [...current.options, newOption()] }))
  const removeOption = (index) => setValues((current) => {
    const options = current.options.filter((_, optionIndex) => optionIndex !== index)
    if (!options.some((option) => option.is_correct)) options[0].is_correct = true
    return { ...current, options }
  })

  const submit = async (event) => {
    event.preventDefault()
    setErrors({})
    setMessage('')
    const clientErrors = {}
    if (values.options.length < 2 || values.options.length > 4) clientErrors.options = ['Add between 2 and 4 options.']
    if (values.options.some((option) => !option.option_text.trim())) clientErrors['options.0.option_text'] = ['Enter text for every option.']
    if (values.options.filter((option) => option.is_correct).length !== 1) clientErrors.options = ['Mark exactly one correct option.']
    if (Object.keys(clientErrors).length) {
      setErrors(clientErrors)
      return
    }

    setSubmitting(true)
    const payload = {
      question_text: values.question_text.trim(),
      points: Number(values.points),
      options: values.options.map((option) => ({ option_text: option.option_text.trim(), is_correct: option.is_correct })),
    }
    try {
      if (editing) await updateQuestion(questionId, payload)
      else await createQuestion(quizId, payload)
      showToast(editing ? 'Question updated.' : 'Question added.')
      navigate(`/teacher/quizzes/${quizId}`, { replace: true })
    } catch (error) {
      setErrors(validationErrors(error))
      setMessage(describeApiError(error))
      if (questionLockMessage(error)) {
        markQuestionEditingLocked(quizId)
        setLocked(true)
      }
    } finally {
      setSubmitting(false)
    }
  }

  if (loading) return <LoadingScreen label="Loading question" />

  return (
    <main className="mx-auto max-w-3xl px-4 py-8 sm:px-6 lg:px-8 lg:py-11">
      <Link to={`/teacher/quizzes/${quizId}`} className="text-sm font-semibold text-primary-700 no-underline hover:text-primary-900">← Back to {quiz?.title || 'quiz'}</Link>
      <div className="mb-7 mt-5"><p className="text-xs font-extrabold uppercase tracking-[.2em] text-primary-700">{editing ? 'Edit question' : 'Question builder'}</p><h1 className="mt-2 text-3xl font-extrabold tracking-tight text-ink">{editing ? 'Update question' : 'Add a question'}</h1><p className="mt-2 text-sm text-muted">Write the prompt, set its points, and choose one correct option.</p></div>
      {locked && <Alert tone="warning" className="mb-4">Question editing is locked because this quiz has attempts.</Alert>}
      <Card as="form" onSubmit={submit} className="space-y-6 p-5 sm:p-8">
        {message && <Alert tone="error">{message}</Alert>}
        <Textarea label="Question text" id="question_text" required rows={4} className="min-h-32 resize-y" value={values.question_text} onChange={(event) => setValues((current) => ({ ...current, question_text: event.target.value }))} error={errors.question_text} />
        <div className="max-w-xs"><Input label="Points" id="points" type="number" min="0.01" step="0.01" required value={values.points} onChange={(event) => setValues((current) => ({ ...current, points: event.target.value }))} error={errors.points} /></div>

        <section>
          <div className="mb-3 flex flex-wrap items-end justify-between gap-3">
            <div><h2 className="font-bold text-ink">Answer options</h2><p className="mt-1 text-xs text-muted">Choose exactly one correct answer. Add 2–4 options.</p></div>
            <Button variant="secondary" size="sm" disabled={values.options.length >= 4 || locked} onClick={addOption}>＋ Add option</Button>
          </div>
          <FieldError errors={errors} name="options" />
          <div className="space-y-3">
            {values.options.map((option, index) => (
              <div key={index} className={`rounded-xl border p-3 sm:p-4 ${option.is_correct ? 'border-success/30 bg-success-tint' : 'border-border bg-card'}`}>
                <div className="flex items-start gap-3">
                  <OptionLetter index={index} className={option.is_correct ? 'bg-success-ink text-white' : ''} />
                  <div className="min-w-0 flex-1">
                    <Input label={`Option ${index + 1}`} id={`option-${index}`} maxLength={500} value={option.option_text} placeholder={`Option ${index + 1}`} onChange={(event) => updateOption(index, { option_text: event.target.value })} error={errors[`options.${index}.option_text`]} />
                    <FieldError errors={errors} name={`options.${index}.option_text`} />
                    <FieldError errors={errors} name={`options.${index}.is_correct`} />
                  </div>
                  <Button variant="ghost" size="sm" className="px-2 text-lg" aria-label={`Remove option ${index + 1}`} disabled={values.options.length <= 2 || locked} onClick={() => removeOption(index)}>×</Button>
                </div>
                <Radio className="mt-3" name="correct_option" label="Correct answer" checked={option.is_correct} onChange={() => chooseCorrect(index)} disabled={locked} />
              </div>
            ))}
          </div>
        </section>

        <div className="flex flex-col-reverse justify-end gap-3 border-t border-border pt-5 sm:flex-row">
          <Button as={Link} variant="secondary" to={`/teacher/quizzes/${quizId}`}>Cancel</Button>
          <Button type="submit" loading={submitting} disabled={locked}>{submitting ? 'Saving…' : editing ? 'Save question' : 'Add question'}</Button>
        </div>
      </Card>
    </main>
  )
}
