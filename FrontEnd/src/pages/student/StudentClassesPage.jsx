import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { joinStudentClass, leaveStudentClass, listStudentClasses } from '../../api/classrooms'
import ConfirmDialog from '../../components/ConfirmDialog'
import Alert from '../../components/ui/Alert'
import Button from '../../components/ui/Button'
import Card from '../../components/ui/Card'
import EmptyState from '../../components/ui/EmptyState'
import Input from '../../components/ui/Input'
import Skeleton from '../../components/ui/Skeleton'
import { pluralize } from '../../utils/plurals'

export default function StudentClassesPage() {
  const [classes, setClasses] = useState([])
  const [code, setCode] = useState('')
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [loading, setLoading] = useState(true)
  const [joining, setJoining] = useState(false)
  const [pending, setPending] = useState(null)
  const [leaving, setLeaving] = useState(false)
  const refresh = () => listStudentClasses().then(setClasses).catch((requestError) => setError(requestError.response?.data?.message || 'Could not load your classes.')).finally(() => setLoading(false))
  useEffect(() => { refresh() }, [])

  const submitCode = async (event) => {
    event.preventDefault(); setJoining(true); setError(''); setNotice('')
    try {
      const joined = await joinStudentClass(code.trim().toUpperCase())
      setNotice(`You joined ${joined.name}.`); setCode(''); await refresh()
    } catch (requestError) { setError(requestError.response?.data?.message || 'That class code is invalid or no longer active.') }
    finally { setJoining(false) }
  }
  const leave = async () => {
    if (!pending) return
    setLeaving(true)
    try { await leaveStudentClass(pending.id); setPending(null); setNotice(`You left ${pending.name}.`); await refresh() }
    catch (requestError) { setError(requestError.response?.data?.message || 'Could not leave this class.') }
    finally { setLeaving(false) }
  }

  return <main className="mx-auto max-w-7xl space-y-5 px-4 py-7 sm:px-6 lg:px-8 lg:py-9">
    <section><p className="text-xs font-extrabold uppercase tracking-[.16em] text-primary-700">Learning groups</p><h2 className="mt-2 text-2xl font-extrabold text-ink sm:text-3xl">My classes</h2><p className="mt-2 text-sm text-muted">Join a class to see quizzes shared by your teacher.</p></section>
    <Card className="p-5 sm:p-6"><form onSubmit={submitCode} className="grid gap-3 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-end"><Input label="Class join code" id="join-code" required minLength={8} maxLength={8} autoCapitalize="characters" placeholder="8-character code" value={code} onChange={(event) => setCode(event.target.value.toUpperCase().replace(/[^A-Z0-9]/g, ''))} hint="Ask your teacher for the code. It uses uppercase letters and numbers."/><Button type="submit" loading={joining}>Join class</Button></form></Card>
    {error && <Alert tone="error">{error}</Alert>}{notice && <Alert tone="success">{notice}</Alert>}
    {loading ? <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">{[1, 2, 3].map((item) => <Skeleton key={item} className="h-48" />)}</div> : classes.length ? <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">{classes.map((item) => <Card key={item.id} className="p-5 sm:p-6"><div className="flex items-start justify-between gap-3"><div><h3 className="text-lg font-extrabold text-ink">{item.name}</h3><p className="mt-1 text-sm text-muted">Teacher: {item.teacher.name}</p></div><span className="grid h-10 w-10 place-items-center rounded-xl bg-primary-100 text-primary-800 dark:bg-primary-900 dark:text-primary-100" aria-hidden="true">✓</span></div>{item.description && <p className="mt-3 line-clamp-2 text-sm text-muted">{item.description}</p>}<div className="mt-5 flex flex-wrap items-center justify-between gap-3"><div><p className="text-sm font-bold tabular-nums text-ink">{pluralize(item.member_count, 'member')}</p><p className="text-xs text-muted">{pluralize(item.assigned_open_quizzes_count, 'open quiz')}</p></div><div className="flex gap-2"><Button as={Link} variant="secondary" size="sm" to="/student/quizzes">Browse quizzes</Button><Button variant="ghost" size="sm" onClick={() => setPending(item)}>Leave</Button></div></div></Card>)}</div> : <Card className="p-6 sm:p-8"><EmptyState title="You haven’t joined a class" description="Enter the code from your teacher to unlock quizzes assigned to your class." /></Card>}
    {pending && <ConfirmDialog title="Leave this class?" description={`You will lose access to classes-only quizzes from ${pending.name}. Any existing attempt will remain available, and your result history is preserved.`} confirmLabel="Leave class" busy={leaving} onCancel={() => setPending(null)} onConfirm={leave}/>}
  </main>
}
