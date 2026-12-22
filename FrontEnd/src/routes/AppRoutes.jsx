import { Navigate, Route, Routes } from 'react-router-dom'
import { useAuth } from '../context/useAuth'
import LoadingScreen from '../components/LoadingScreen'
import ProtectedRoute from '../components/ProtectedRoute'
import { homeForRole } from '../utils/roles'
import LoginPage from '../pages/auth/LoginPage'
import RegisterPage from '../pages/auth/RegisterPage'
import TeacherLayout from '../pages/teacher/TeacherLayout'
import QuizListPage from '../pages/teacher/QuizListPage'
import QuizFormPage from '../pages/teacher/QuizFormPage'
import QuizDetailPage from '../pages/teacher/QuizDetailPage'
import QuestionFormPage from '../pages/teacher/QuestionFormPage'
import TeacherResultsPage from '../pages/teacher/TeacherResultsPage'
import TeacherAttemptReviewPage from '../pages/teacher/TeacherAttemptReviewPage'
import TeacherDashboardPage from '../pages/teacher/TeacherDashboardPage'
import TeacherResultsOverviewPage from '../pages/teacher/TeacherResultsOverviewPage'
import ProfilePage from '../pages/ProfilePage'
import StudentDashboardPage from '../pages/student/StudentDashboardPage'
import StudentQuizzesPage from '../pages/student/StudentQuizzesPage'
import StudentLayout from '../pages/student/StudentLayout'
import StudentHistoryPage from '../pages/student/StudentHistoryPage'
import StudentExamPage from '../pages/student/StudentExamPage'
import StudentResultPage from '../pages/student/StudentResultPage'
import TeacherClassesPage from '../pages/teacher/TeacherClassesPage'
import TeacherClassroomDetailPage from '../pages/teacher/TeacherClassroomDetailPage'
import StudentClassesPage from '../pages/student/StudentClassesPage'
import { ForbiddenPage, NotFoundPage } from '../pages/StatusPages'

function PublicOnly({ children }) {
  const { user, loading } = useAuth()
  if (loading) return <LoadingScreen />
  return user ? <Navigate to={homeForRole(user.role)} replace /> : children
}

function HomeRedirect() {
  const { user, loading } = useAuth()
  if (loading) return <LoadingScreen />
  return <Navigate to={user ? homeForRole(user.role) : '/login'} replace />
}

export default function AppRoutes() {
  return (
    <Routes>
      <Route path="/" element={<HomeRedirect />} />
      <Route path="/login" element={<PublicOnly><LoginPage /></PublicOnly>} />
      <Route path="/register" element={<PublicOnly><RegisterPage /></PublicOnly>} />
      <Route element={<ProtectedRoute role="teacher" />}>
        <Route path="/teacher" element={<TeacherLayout />}>
          <Route index element={<Navigate to="dashboard" replace />} />
          <Route path="dashboard" element={<TeacherDashboardPage />} />
          <Route path="quizzes" element={<QuizListPage />} />
          <Route path="quizzes/new" element={<QuizFormPage />} />
          <Route path="quizzes/:quizId" element={<QuizDetailPage />} />
          <Route path="quizzes/:quizId/results" element={<TeacherResultsPage />} />
          <Route path="quizzes/:quizId/results/:attemptId" element={<TeacherAttemptReviewPage />} />
          <Route path="results" element={<TeacherResultsOverviewPage />} />
          <Route path="classes" element={<TeacherClassesPage />} />
          <Route path="classes/:classroomId" element={<TeacherClassroomDetailPage />} />
          <Route path="profile" element={<ProfilePage role="teacher" />} />
          <Route path="quizzes/:quizId/edit" element={<QuizFormPage />} />
          <Route path="quizzes/:quizId/questions/new" element={<QuestionFormPage />} />
          <Route path="quizzes/:quizId/questions/:questionId/edit" element={<QuestionFormPage />} />
        </Route>
      </Route>
      <Route element={<ProtectedRoute role="student" />}>
        <Route path="/student/attempts/:attemptId" element={<StudentExamPage />} />
        <Route path="/student" element={<StudentLayout />}>
          <Route index element={<StudentDashboardPage />} />
          <Route path="quizzes" element={<StudentQuizzesPage />} />
          <Route path="attempts" element={<StudentHistoryPage />} />
          <Route path="classes" element={<StudentClassesPage />} />
          <Route path="attempts/:attemptId/result" element={<StudentResultPage />} />
          <Route path="profile" element={<ProfilePage role="student" />} />
        </Route>
      </Route>
      <Route path="/forbidden" element={<ForbiddenPage />} />
      <Route path="*" element={<NotFoundPage />} />
    </Routes>
  )
}
