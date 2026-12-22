import { Outlet } from 'react-router-dom'
import AppShell from '../../components/AppShell'

export default function StudentLayout() {
  return <AppShell role="student"><Outlet /></AppShell>
}
