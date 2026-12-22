import api from './client'

export async function listStudentQuizzes(page = 1, filters = {}) {
  const { data } = await api.get('/student/quizzes', { params: { page, ...filters } })
  return data
}

export async function getStudentDashboard() {
  const { data } = await api.get('/student/dashboard')
  return data.data
}

export async function getStudentQuiz(id) {
  const { data } = await api.get(`/student/quizzes/${id}`)
  return data.data
}

export async function startStudentAttempt(quizId) {
  const { data, status } = await api.post(`/student/quizzes/${quizId}/attempts`)
  return { attempt: data.data, resumed: status === 200 }
}

export async function listStudentAttempts(page = 1) {
  const { data } = await api.get('/student/attempts', { params: { page } })
  return data
}

export async function getStudentAttempt(id) {
  const { data } = await api.get(`/student/attempts/${id}`)
  return data.data
}

export async function saveStudentAnswer(id, answer) {
  const { data } = await api.put(`/student/attempts/${id}/answers`, answer)
  return data.data
}

export async function submitStudentAttempt(id, answers, timeout) {
  const { data } = await api.post(`/student/attempts/${id}/submit`, { answers }, timeout ? { timeout } : undefined)
  return data.data
}

export async function getStudentResult(id) {
  const { data } = await api.get(`/student/attempts/${id}/result`)
  return data.data
}
