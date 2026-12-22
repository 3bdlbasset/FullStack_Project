export function describeApiError(error) {
  if (!error.response) {
    return 'Cannot reach the API right now. Check that the backend is running and try again.'
  }
  if (error.response.status === 429) return 'Too many requests. Please wait a minute and try again.'
  return error.response.data?.message || 'Something went wrong. Please try again.'
}

export function validationErrors(error) {
  return error.response?.status === 422 ? error.response.data?.errors || {} : {}
}

export function getBusinessProblems(error) {
  const body = error.response?.data
  if (Array.isArray(body?.problems)) return [body.message, ...body.problems].filter(Boolean).join('\n')
  return describeApiError(error)
}

export function questionLockMessage(error) {
  const message = error.response?.data?.message || ''
  return error.response?.status === 409 && /attempt/i.test(message)
}
