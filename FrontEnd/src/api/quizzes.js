import api from './client'

export async function listQuizzes(page = 1, filters = {}) {
  const { data } = await api.get('/quizzes', { params: { page, ...filters } })
  return data
}

export async function duplicateQuiz(id) {
  const { data } = await api.post(`/quizzes/${id}/duplicate`)
  return data.data
}

export async function getTeacherDashboard() {
  const { data } = await api.get('/teacher/dashboard')
  return data.data
}

export async function getTeacherResultsOverview(params = {}) {
  const { data } = await api.get('/teacher/results-overview', { params })
  return data
}

export async function getQuiz(id) {
  const { data } = await api.get(`/quizzes/${id}`)
  return data.data
}

export async function createQuiz(payload) {
  const { data } = await api.post('/quizzes', payload)
  return data.data
}

export async function updateQuiz(id, payload) {
  const { data } = await api.patch(`/quizzes/${id}`, payload)
  return data.data
}

export async function deleteQuiz(id) {
  const { data } = await api.delete(`/quizzes/${id}`)
  return data
}

export async function publishQuiz(id) {
  const { data } = await api.post(`/quizzes/${id}/publish`)
  return data.data
}

export async function unpublishQuiz(id) {
  const { data } = await api.post(`/quizzes/${id}/unpublish`)
  return data.data
}

export async function createQuestion(quizId, payload) {
  const { data } = await api.post(`/quizzes/${quizId}/questions`, payload)
  return data.data
}

export async function updateQuestion(questionId, payload) {
  const { data } = await api.put(`/questions/${questionId}`, payload)
  return data.data
}

export async function deleteQuestion(questionId) {
  const { data } = await api.delete(`/questions/${questionId}`)
  return data
}
