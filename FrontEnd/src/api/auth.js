import api, { AUTH_TOKEN_KEY } from './client'

export async function loginRequest(credentials) {
  const { data } = await api.post('/login', credentials)
  localStorage.setItem(AUTH_TOKEN_KEY, data.token)
  return data
}

export async function registerRequest(values) {
  const { data } = await api.post('/register', values)
  localStorage.setItem(AUTH_TOKEN_KEY, data.token)
  return data
}

export async function currentUserRequest() {
  const { data } = await api.get('/me')
  return data.data
}

export async function logoutRequest() {
  try {
    await api.post('/logout')
  } finally {
    localStorage.removeItem(AUTH_TOKEN_KEY)
  }
}
