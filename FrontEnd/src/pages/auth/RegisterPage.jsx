import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import AuthShell from './AuthShell'
import Alert from '../../components/ui/Alert'
import Button from '../../components/ui/Button'
import Input from '../../components/ui/Input'
import Select from '../../components/ui/Select'
import { useAuth } from '../../context/useAuth'
import { describeApiError, validationErrors } from '../../utils/errors'

export default function RegisterPage() {
  const { register } = useAuth()
  const navigate = useNavigate()
  const [values, setValues] = useState({ name: '', email: '', password: '', password_confirmation: '', role: 'student', invite_code: '' })
  const [errors, setErrors] = useState({})
  const [message, setMessage] = useState('')
  const [submitting, setSubmitting] = useState(false)
  const setField = (event) => setValues((current) => ({ ...current, [event.target.name]: event.target.value }))

  const submit = async (event) => {
    event.preventDefault()
    setErrors({})
    setMessage('')
    setSubmitting(true)
    try {
      const studentValues = { ...values }
      delete studentValues.invite_code
      const user = await register(values.role === 'teacher' ? values : studentValues)
      navigate(user.role === 'teacher' ? '/teacher/quizzes' : '/student', { replace: true })
    } catch (error) {
      setErrors(validationErrors(error))
      setMessage(describeApiError(error))
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <AuthShell eyebrow="Get started" title="Create your account" description="Choose how you’ll use the evaluation platform." footer={<>Already have an account? <Link className="font-bold text-primary-700 underline decoration-primary-200 underline-offset-4 hover:text-primary-900" to="/login">Sign in</Link></>}>
      <form onSubmit={submit} className="space-y-4">
        {message && <Alert tone="error">{message}</Alert>}
        <Input label="Full name" id="name" name="name" autoComplete="name" required maxLength={255} value={values.name} onChange={setField} error={errors.name} />
        <Input label="Email address" id="email" name="email" type="email" autoComplete="email" required value={values.email} onChange={setField} error={errors.email} />
        <Select label="I’m joining as a" id="role" name="role" value={values.role} onChange={setField} error={errors.role}><option value="student">Student</option><option value="teacher">Teacher</option></Select>
        {values.role === 'teacher' && <Input label="Invitation code" id="invite_code" name="invite_code" type="password" autoComplete="off" required value={values.invite_code} onChange={setField} error={errors.invite_code} />}
        <Input label="Password" id="password" name="password" type="password" autoComplete="new-password" minLength={8} required value={values.password} onChange={setField} error={errors.password} />
        <Input label="Confirm password" id="password_confirmation" name="password_confirmation" type="password" autoComplete="new-password" required value={values.password_confirmation} onChange={setField} error={errors.password_confirmation} />
        <Button type="submit" size="lg" loading={submitting} className="w-full">{submitting ? 'Creating account…' : 'Create account'}</Button>
      </form>
    </AuthShell>
  )
}
