import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { archiveClassroom, createClassroom, listClassrooms, regenerateClassCode, unarchiveClassroom, updateClassroom } from '../../api/classrooms'
import Alert from '../../components/ui/Alert'
import Button from '../../components/ui/Button'
import Card from '../../components/ui/Card'
import EmptyState from '../../components/ui/EmptyState'
import Input from '../../components/ui/Input'
import Modal from '../../components/ui/Modal'
import Skeleton from '../../components/ui/Skeleton'
import ConfirmDialog from '../../components/ConfirmDialog'
import { pluralize } from '../../utils/plurals'

export default function TeacherClassesPage() {
  const [classes, setClasses] = useState([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [editing, setEditing] = useState(null)
  const [modalOpen, setModalOpen] = useState(false)
  const [values, setValues] = useState({ name: '', description: '' })
  const [saving, setSaving] = useState(false)
  const [pending, setPending] = useState(null)
  const [busy, setBusy] = useState(false)
  const [notice, setNotice] = useState('')

  const refresh = () => listClassrooms().then(setClasses).catch((requestError) => setError(requestError.response?.data?.message || 'Could not load classes.')).finally(() => setLoading(false))
  useEffect(() => { refresh() }, [])
  const openForm = (classroom = null) => { setEditing(classroom); setValues({ name: classroom?.name || '', description: classroom?.description || '' }); setModalOpen(true) }
  const save = async (event) => {
    event.preventDefault(); setSaving(true); setError('')
    try {
      if (editing) await updateClassroom(editing.id, values)
      else await createClassroom(values)
      setModalOpen(false); setEditing(null); await refresh()
    } catch (requestError) { setError(requestError.response?.data?.message || 'Could not save this class.') }
    finally { setSaving(false) }
  }
  const confirmAction = async () => {
    if (!pending) return
    setBusy(true); setError('')
    try {
      if (pending.type === 'archive') await archiveClassroom(pending.item.id)
      if (pending.type === 'unarchive') await unarchiveClassroom(pending.item.id)
      if (pending.type === 'regenerate') { const result = await regenerateClassCode(pending.item.id); setNotice(`New class code: ${result.join_code}`) }
      setPending(null); await refresh()
    } catch (requestError) { setError(requestError.response?.data?.message || 'That action could not be completed.') }
    finally { setBusy(false) }
  }
  const copy = async (code) => {
    try { await navigator.clipboard.writeText(code); setNotice('Class code copied.') }
    catch { setNotice(`Copy this class code: ${code}`) }
  }

  return <main className="mx-auto max-w-7xl space-y-5 px-4 py-7 sm:px-6 lg:px-8 lg:py-9">
    <section className="flex flex-wrap items-end justify-between gap-4"><div><p className="text-xs font-extrabold uppercase tracking-[.16em] text-primary-700">Teaching workspace</p><h2 className="mt-2 text-2xl font-extrabold text-ink sm:text-3xl">Classes</h2><p className="mt-2 text-sm text-muted">Organize students and share quizzes with the right groups.</p></div><Button onClick={() => openForm()}>＋ Create class</Button></section>
    {error && <Alert tone="error">{error}</Alert>}{notice && <Alert tone="success">{notice}</Alert>}
    {loading ? <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">{[1, 2, 3].map((item) => <Skeleton key={item} className="h-56" />)}</div> : classes.length ? <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">{classes.map((item) => <Card key={item.id} className="flex flex-col p-5 sm:p-6"><div className="flex items-start justify-between gap-3"><div className="min-w-0"><h3 className="truncate text-lg font-extrabold text-ink">{item.name}</h3><p className="mt-1 line-clamp-2 min-h-10 text-sm text-muted">{item.description || 'A focused space for your learners.'}</p></div>{item.archived_at && <span className="rounded-full bg-surface px-2.5 py-1 text-xs font-bold text-muted">Archived</span>}</div><div className="mt-5 grid grid-cols-2 gap-3 text-sm"><div className="rounded-xl bg-surface p-3"><strong className="block tabular-nums text-ink">{item.students_count}</strong><span className="text-xs text-muted">{pluralize(item.students_count, 'student')}</span></div><div className="rounded-xl bg-surface p-3"><strong className="block tabular-nums text-ink">{item.quizzes_count}</strong><span className="text-xs text-muted">{pluralize(item.quizzes_count, 'quiz')}</span></div></div><div className="mt-4 flex items-center justify-between gap-2 rounded-xl border border-border px-3 py-2"><div><span className="block text-[10px] font-bold uppercase tracking-wide text-muted">Join code</span><code className="font-bold tracking-[.12em] text-ink">{item.join_code}</code></div><Button variant="secondary" size="sm" onClick={() => copy(item.join_code)}>Copy</Button></div><div className="mt-auto flex flex-wrap gap-2 pt-5"><Button as={Link} to={`/teacher/classes/${item.id}`} size="sm">Manage class</Button><Button variant="ghost" size="sm" onClick={() => openForm(item)}>Edit</Button><Button variant="ghost" size="sm" onClick={() => setPending({ type: 'regenerate', item })}>New code</Button><Button variant="ghost" size="sm" onClick={() => setPending({ type: item.archived_at ? 'unarchive' : 'archive', item })}>{item.archived_at ? 'Unarchive' : 'Archive'}</Button></div></Card>)}</div> : <Card className="p-6 sm:p-8"><EmptyState title="Create your first class" description="Create a class and share its code with your students. You can assign quizzes to a class at any time." action={<Button onClick={() => openForm()}>Create a class</Button>} /></Card>}
    {modalOpen && <Modal title={editing ? 'Edit class' : 'Create class'} onClose={() => { setModalOpen(false); setEditing(null); setValues({ name: '', description: '' }) }} footer={<><Button variant="secondary" onClick={() => setModalOpen(false)}>Cancel</Button><Button type="submit" form="class-form" loading={saving}>{editing ? 'Save changes' : 'Create class'}</Button></>}><form id="class-form" onSubmit={save} className="space-y-4"><Input label="Class name" id="class-name" required maxLength={255} value={values.name} onChange={(event) => setValues((current) => ({ ...current, name: event.target.value }))} /><label className="block text-xs font-bold text-muted" htmlFor="class-description">Description <span className="font-normal">(optional)</span><textarea id="class-description" maxLength={2000} rows="3" value={values.description} onChange={(event) => setValues((current) => ({ ...current, description: event.target.value }))} className="mt-1 min-h-24 w-full rounded-xl border border-border bg-card px-3 py-2.5 text-sm text-ink outline-none focus:border-primary-400 focus:ring-2 focus:ring-primary-100" /></label></form></Modal>}
    {pending && <ConfirmDialog title={pending.type === 'regenerate' ? 'Regenerate class code?' : `${pending.type === 'archive' ? 'Archive' : 'Unarchive'} this class?`} description={pending.type === 'regenerate' ? 'The current code will stop working immediately. Students already enrolled will stay in the class.' : pending.type === 'archive' ? 'Students will lose access to class-only quizzes through this class. Membership and result history are kept.' : 'Students can use the class code again, and class-only quizzes become available to current members.'} confirmLabel={pending.type === 'regenerate' ? 'Regenerate code' : pending.type === 'archive' ? 'Archive class' : 'Unarchive class'} busy={busy} onCancel={() => setPending(null)} onConfirm={confirmAction} />}
  </main>
}
