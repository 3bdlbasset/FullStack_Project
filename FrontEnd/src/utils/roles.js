export function homeForRole(role) {
  return role === 'teacher' ? '/teacher/quizzes' : '/student'
}
