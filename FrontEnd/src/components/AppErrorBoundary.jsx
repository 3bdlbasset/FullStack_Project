import { Component } from 'react'
import { useNavigate } from 'react-router-dom'
import { useAuth } from '../context/useAuth'
import BrandMark from './BrandMark'
import Button from './ui/Button'
import Card from './ui/Card'

function RecoveryScreen() {
  const navigate = useNavigate()
  const { user } = useAuth()
  const dashboard = user?.role === 'teacher' ? '/teacher/quizzes' : '/student'

  return (
    <main className="grid min-h-screen place-items-center bg-surface px-4 py-10">
      <Card className="w-full max-w-lg p-7 text-center sm:p-10">
        <div className="mb-8 flex justify-center"><BrandMark /></div>
        <p className="text-sm font-extrabold uppercase tracking-[.2em] text-primary-700">Something went wrong</p>
        <h1 className="mt-3 text-2xl font-bold text-ink">Your work is still safe on this device</h1>
        <p className="mt-3 text-sm leading-6 text-muted">Reload the page to try again. Any saved exam answers in this tab remain available.</p>
        <div className="mt-6 flex flex-wrap justify-center gap-3">
          <Button onClick={() => window.location.reload()}>Reload page</Button>
          <Button variant="secondary" onClick={() => navigate(dashboard, { replace: true })}>Back to dashboard</Button>
        </div>
      </Card>
    </main>
  )
}

export default class AppErrorBoundary extends Component {
  state = { hasError: false }

  static getDerivedStateFromError() {
    return { hasError: true }
  }

  componentDidCatch(error, info) {
    console.error('Application render error', error, info)
  }

  render() {
    return this.state.hasError ? <RecoveryScreen /> : this.props.children
  }
}
