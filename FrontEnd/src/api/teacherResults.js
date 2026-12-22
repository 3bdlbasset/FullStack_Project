import api from './client'

export async function listQuizAttempts(quizId, { page = 1, status = '', search = '' } = {}) {
  const { data } = await api.get(`/quizzes/${quizId}/attempts`, {
    params: { page, ...(status ? { status } : {}), ...(search ? { search } : {}) },
  })
  return data
}

export async function getQuizStats(quizId) {
  const { data } = await api.get(`/quizzes/${quizId}/stats`)
  return data.data
}

export async function getQuizAttemptReview(quizId, attemptId) {
  const { data } = await api.get(`/quizzes/${quizId}/attempts/${attemptId}`)
  return data.data
}

export async function downloadQuizAttempts(quizId) {
  const response = await api.get(`/quizzes/${quizId}/attempts/export`, { responseType: 'blob' })
  const disposition = response.headers['content-disposition'] || ''
  const encodedName = disposition.match(/filename\*=UTF-8''([^;]+)/i)?.[1]
  const plainName = disposition.match(/filename="?([^";]+)"?/i)?.[1]
  const filename = encodedName ? decodeURIComponent(encodedName) : plainName || `quiz-${quizId}-attempts.csv`
  const url = URL.createObjectURL(response.data)
  const anchor = document.createElement('a')
  anchor.href = url
  anchor.download = filename
  document.body.append(anchor)
  anchor.click()
  anchor.remove()
  window.setTimeout(() => URL.revokeObjectURL(url), 1000)
}
