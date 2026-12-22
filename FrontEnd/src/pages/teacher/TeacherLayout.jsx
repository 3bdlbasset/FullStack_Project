import { Outlet } from 'react-router-dom'
import AppShell from '../../components/AppShell'

export default function TeacherLayout() {
  return <AppShell role="teacher"><Outlet /></AppShell>
}
