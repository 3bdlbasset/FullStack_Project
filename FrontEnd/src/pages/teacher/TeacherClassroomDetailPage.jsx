import { useEffect, useMemo, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { getClassroom, getClassroomQuizzes, getClassroomStudents, removeClassroomStudent, syncClassroomQuizzes } from '../../api/classrooms'
import { listQuizzes } from '../../api/quizzes'
import ConfirmDialog from '../../components/ConfirmDialog'
import Alert from '../../components/ui/Alert'
import Badge from '../../components/ui/Badge'
import Button from '../../components/ui/Button'
import Card from '../../components/ui/Card'
import EmptyState from '../../components/ui/EmptyState'
import Input from '../../components/ui/Input'
import Pagination from '../../components/ui/Pagination'
import Skeleton from '../../components/ui/Skeleton'
import useDebouncedValue from '../../hooks/useDebouncedValue'
import { formatDate } from '../../utils/dates'
import { pluralize } from '../../utils/plurals'

const tabs = ['Students', 'Quizzes', 'Results']

export default function TeacherClassroomDetailPage() {
  const { classroomId } = useParams()
  const [classroom, setClassroom] = useState(null)
  const [tab, setTab] = useState('Students')
  const [students, setStudents] = useState(null)
  const [studentPage, setStudentPage] = useState(1)
  const [assigned, setAssigned] = useState([])
  const [allQuizzes, setAllQuizzes] = useState([])
  const [selected, setSelected] = useState([])
  const [search, setSearch] = useState('')
  const [saving, setSaving] = useState(false)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [pendingStudent, setPendingStudent] = useState(null)
  const [busy, setBusy] = useState(false)
  const debouncedSearch = useDebouncedValue(search)

  const refreshAssigned = async () => {
    const rows = await getClassroomQuizzes(classroomId)
    setAssigned(rows)
    setSelected(rows.map((quiz) => quiz.id))
  }
  useEffect(() => {
    let live = true
    Promise.all([getClassroom(classroomId), getClassroomStudents(classroomId), getClassroomQuizzes(classroomId), listQuizzes(1, { per_page: 100 })])
      .then(([room, members, quizzes, all]) => {
        if (!live) return
        setClassroom(room); setStudents(members); setAssigned(quizzes); setSelected(quizzes.map((quiz) => quiz.id)); setAllQuizzes(all.data || []); setError('')
      }).catch((requestError) => { if (live) setError(requestError.response?.data?.message || 'Could not load this class.') })
      .finally(() => { if (live) setLoading(false) })
    return () => { live = false }
  }, [classroomId])
  useEffect(() => {
    if (tab !== 'Students') return
    let live = true
    getClassroomStudents(classroomId, studentPage).then((data) => { if (live) setStudents(data) }).catch(() => {})
    return () => { live = false }
  }, [classroomId, studentPage, tab])

  const assignedIds = useMemo(() => new Set(assigned.map((quiz) => quiz.id)), [assigned])
  const visibleQuizzes = allQuizzes.filter((quiz) => quiz.title.toLowerCase().includes(debouncedSearch.toLowerCase()))
  const saveAssignments = async () => {
    setSaving(true); setError('')
    try { await syncClassroomQuizzes(classroomId, selected); await refreshAssigned() }
    catch (requestError) { setError(requestError.response?.data?.message || 'Could not update quiz assignments.') }
    finally { setSaving(false) }
  }
  const removeStudent = async () => {
    if (!pendingStudent) return
    setBusy(true)
    try { await removeClassroomStudent(classroomId, pendingStudent.id); setPendingStudent(null); setStudentPage(1); setStudents(await getClassroomStudents(classroomId, 1)) }
    catch (requestError) { setError(requestError.response?.data?.message || 'Could not remove this student.') }
    finally { setBusy(false) }
  }

  if (loading) return <main className="mx-auto max-w-7xl space-y-4 px-4 py-8 sm:px-6 lg:px-8"><Skeleton className="h-24"/><Skeleton className="h-72"/></main>
  if (error && !classroom) return <main className="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8"><Alert tone="error">{error}</Alert></main>
  return <main className="mx-auto max-w-7xl space-y-5 px-4 py-7 sm:px-6 lg:px-8 lg:py-9">
    <section className="flex flex-wrap items-end justify-between gap-4"><div><Link to="/teacher/classes" className="text-sm font-semibold text-primary-700 no-underline">← Classes</Link><h2 className="mt-3 text-2xl font-extrabold text-ink sm:text-3xl">{classroom?.name}</h2><p className="mt-1 text-sm text-muted">{classroom?.description || 'Manage members, quiz access, and class results.'}</p></div><div className="flex gap-2"><Badge status={classroom?.archived_at ? 'closed' : 'published'}>{classroom?.archived_at ? 'Archived' : 'Active'}</Badge><span className="rounded-lg border border-border px-3 py-1.5 font-mono font-bold tracking-wider text-ink">{classroom?.join_code}</span></div></section>
    {error && <Alert tone="error">{error}</Alert>}
    <div className="flex gap-2 border-b border-border" role="tablist" aria-label="Class sections">{tabs.map((item) => <button key={item} type="button" role="tab" aria-selected={tab === item} onClick={() => setTab(item)} className={`border-b-2 px-4 py-3 text-sm font-bold ${tab === item ? 'border-primary-500 text-primary-700' : 'border-transparent text-muted hover:text-ink'}`}>{item}</button>)}</div>
    {tab === 'Students' && <Card className="overflow-hidden">{students?.data?.length ? <><div className="hidden grid-cols-[minmax(0,1fr)_minmax(0,1fr)_120px_150px_90px] gap-3 border-b border-border bg-surface px-5 py-3 text-xs font-bold uppercase tracking-wider text-muted md:grid"><span>Student</span><span>Email</span><span>Attempts</span><span>Average</span><span></span></div><ul className="divide-y divide-border">{students.data.map((student) => <li key={student.id} className="grid gap-3 p-4 md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_120px_150px_90px] md:items-center md:px-5"><div><p className="font-bold text-ink">{student.name}</p><p className="text-xs text-muted md:hidden">{student.email}</p></div><span className="hidden truncate text-sm text-muted md:block">{student.email}</span><span className="text-sm tabular-nums text-ink">{pluralize(student.attempts_count, 'attempt')}</span><span className="text-sm tabular-nums text-ink">{student.average_percentage === null ? 'No finished attempts' : `${student.average_percentage}% average`}</span><Button variant="danger" size="sm" onClick={() => setPendingStudent(student)}>Remove</Button></li>)}</ul><Pagination page={students.meta?.current_page || studentPage} lastPage={students.meta?.last_page || 1} onChange={setStudentPage}/></> : <div className="p-6"><EmptyState title="No students yet" description={`Share join code ${classroom?.join_code} so students can join this class.`}/></div>}</Card>}
    {tab === 'Quizzes' && <Card className="space-y-4 p-4 sm:p-6"><div><h3 className="font-bold text-ink">Assigned quizzes</h3><p className="mt-1 text-sm text-muted">Only students in this class can access classes-only quizzes assigned here.</p></div><Input label="Search quizzes" id="class-quiz-search" value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Search by title"/><div className="max-h-[55vh] space-y-2 overflow-y-auto">{visibleQuizzes.map((quiz) => <label key={quiz.id} className="flex items-start gap-3 rounded-xl border border-border p-3"><input type="checkbox" checked={selected.includes(quiz.id)} onChange={(event) => setSelected((current) => event.target.checked ? [...current, quiz.id] : current.filter((id) => id !== quiz.id))} className="mt-1 h-4 w-4 accent-primary-600"/><span className="min-w-0 flex-1"><span className="block truncate text-sm font-bold text-ink">{quiz.title}</span><span className="text-xs text-muted">{quiz.visibility === 'classes_only' ? 'Selected classes' : 'All students'} · {quiz.status}</span></span>{assignedIds.has(quiz.id) && <span className="text-xs font-semibold text-success-ink">Assigned</span>}</label>)}{!visibleQuizzes.length && <p className="py-5 text-center text-sm text-muted">No quizzes match your search.</p>}</div><div className="flex justify-end"><Button loading={saving} onClick={saveAssignments}>Save assignments</Button></div></Card>}
    {tab === 'Results' && <Card className="overflow-hidden"><div className="border-b border-border p-5"><h3 className="font-bold text-ink">Class results</h3><p className="mt-1 text-sm text-muted">Average percentage across finished attempts from this class’s members.</p></div>{assigned.length ? <ul className="divide-y divide-border">{assigned.map((quiz) => <li key={quiz.id} className="flex flex-wrap items-center justify-between gap-3 p-4 sm:px-5"><div className="min-w-0"><p className="truncate font-bold text-ink">{quiz.title}</p><p className="text-xs text-muted">{pluralize(quiz.attempts_count, 'attempt')} overall · assigned {formatDate(quiz.assigned_at)}</p></div><div className="flex items-center gap-3"><span className="font-extrabold tabular-nums text-ink">{quiz.class_average === null ? '—' : `${quiz.class_average}%`}</span><Button as={Link} variant="secondary" size="sm" to={`/teacher/quizzes/${quiz.id}/results`}>Results</Button></div></li>)}</ul> : <div className="p-6"><EmptyState title="No assigned quizzes" description="Assign a quiz to this class to see its results here."/></div>}</Card>}
    {pendingStudent && <ConfirmDialog title="Remove this student?" description={`${pendingStudent.name} will lose access to classes-only quizzes from this class. Existing attempts and results will remain available.`} confirmLabel="Remove student" busy={busy} onCancel={() => setPendingStudent(null)} onConfirm={removeStudent}/>}
  </main>
}
