import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import AuthShell from './AuthShell'
import Alert from '../../components/ui/Alert'
import Button from '../../components/ui/Button'
import Input from '../../components/ui/Input'
import { useAuth } from '../../context/useAuth'
import { describeApiError, validationErrors } from '../../utils/errors'
import { RETURN_TO_KEY } from '../../api/client'
import { homeForRole } from '../../utils/roles'

function allowedReturnPath(path, role) {
  const prefix = role === 'teacher' ? '/teacher' : '/student'
  return typeof path === 'string' && path.startsWith(`${prefix}/`) || path === prefix
}

export default function LoginPage() {
  const { login } = useAuth()
  const navigate = useNavigate()
  const [values, setValues] = useState({ email: '', password: '' })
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
      const user = await login(values)
      const returnTo = sessionStorage.getItem(RETURN_TO_KEY)
      sessionStorage.removeItem(RETURN_TO_KEY)
      navigate(allowedReturnPath(returnTo, user.role) ? returnTo : homeForRole(user.role), { replace: true })
    } catch (error) {
      setErrors(validationErrors(error))
      setMessage(describeApiError(error))
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <AuthShell eyebrow="Welcome back" title="Sign in to your account" description="Pick up where your teaching or learning left off." footer={<>New here? <Link className="font-bold text-primary-700 underline decoration-primary-200 underline-offset-4 hover:text-primary-900" to="/register">Create an account</Link></>}>
      <form onSubmit={submit} className="space-y-5">
        {message && <Alert tone="error">{message}</Alert>}
        <Input label="Email address" id="email" name="email" type="email" autoComplete="email" required value={values.email} onChange={setField} error={errors.email} />
        <Input label="Password" id="password" name="password" type="password" autoComplete="current-password" required value={values.password} onChange={setField} error={errors.password} />
        <Button type="submit" size="lg" loading={submitting} className="w-full">{submitting ? 'Signing in…' : 'Sign in'}</Button>
      </form>
    </AuthShell>
  )
}
