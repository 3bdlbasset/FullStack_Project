import axios from 'axios'

export const AUTH_TOKEN_KEY = 'qcm-platform-token'
export const RETURN_TO_KEY = 'qcm-return-to'

const api = axios.create({
  baseURL: import.meta.env.VITE_API_URL || '/api',
  headers: { Accept: 'application/json' },
  timeout: 15000,
})

api.interceptors.request.use((config) => {
  const token = localStorage.getItem(AUTH_TOKEN_KEY)
  if (token) config.headers.Authorization = `Bearer ${token}`
  return config
})

api.interceptors.response.use(
  (response) => response,
  (error) => {
    if (error.response?.status === 401) {
      localStorage.removeItem(AUTH_TOKEN_KEY)
      window.dispatchEvent(new Event('auth:unauthorized'))
      if (!['/login', '/register'].includes(window.location.pathname)) {
        sessionStorage.setItem(RETURN_TO_KEY, `${window.location.pathname}${window.location.search}${window.location.hash}`)
        window.location.assign('/login')
      }
    }
    return Promise.reject(error)
  },
)

export default api
