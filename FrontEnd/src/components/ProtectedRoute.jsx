import { Navigate, Outlet } from 'react-router-dom'
import { useAuth } from '../context/useAuth'
import LoadingScreen from './LoadingScreen'

export default function ProtectedRoute({ role }) {
  const { user, loading } = useAuth()
  if (loading) return <LoadingScreen />
  if (!user) return <Navigate to="/login" replace />
  if (user.role !== role) return <Navigate to="/forbidden" replace />
  return <Outlet />
}
