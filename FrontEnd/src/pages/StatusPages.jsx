import { Link } from 'react-router-dom'
import { useAuth } from '../context/useAuth'
import BrandMark from '../components/BrandMark'
import Button from '../components/ui/Button'
import Card from '../components/ui/Card'

function StatusPage({ code, title, description }) {
  const { user } = useAuth()
  const home = user?.role === 'teacher' ? '/teacher/quizzes' : user ? '/student' : '/login'
  return (
    <main className="grid min-h-screen place-items-center bg-surface px-4 py-10">
      <Card className="w-full max-w-lg p-7 text-center sm:p-10">
        <div className="mb-8 flex justify-center"><BrandMark /></div>
        <p className="text-sm font-extrabold uppercase tracking-[.25em] text-primary-700">{code}</p>
        <h1 className="mt-4 text-3xl font-extrabold tracking-tight text-ink sm:text-4xl">{title}</h1>
        <p className="mt-3 leading-7 text-muted">{description}</p>
        <Button as={Link} className="mt-7" to={home}>Return to your workspace</Button>
      </Card>
    </main>
  )
}

export function ForbiddenPage() {
  return <StatusPage code="403" title="That area is restricted" description="Your account does not have access to this workspace." />
}

export function NotFoundPage() {
  return <StatusPage code="404" title="Page not found" description="The page may have moved, or the link may be incorrect." />
}
