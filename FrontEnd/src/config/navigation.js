export const navigationByRole = {
  teacher: [
    { label: 'Dashboard', to: '/teacher/dashboard', group: 'Workspace', icon: 'dashboard' },
    { label: 'Quizzes', to: '/teacher/quizzes', group: 'Workspace', icon: 'quiz', end: true },
    { label: 'Classes', to: '/teacher/classes', group: 'Workspace', icon: 'classes' },
    { label: 'Results', to: '/teacher/results', group: 'Insights', icon: 'chart' },
    { label: 'Profile', to: '/teacher/profile', group: 'Account', icon: 'user' },
  ],
  student: [
    { label: 'Dashboard', to: '/student', group: 'Workspace', icon: 'dashboard', end: true },
    { label: 'Quizzes', to: '/student/quizzes', group: 'Workspace', icon: 'quiz' },
    { label: 'My classes', to: '/student/classes', group: 'Learning', icon: 'classes' },
    { label: 'My attempts', to: '/student/attempts', group: 'Learning', icon: 'clock' },
    { label: 'Profile', to: '/student/profile', group: 'Account', icon: 'user' },
  ],
}
