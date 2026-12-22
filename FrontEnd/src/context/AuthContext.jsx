import { useCallback, useEffect, useMemo, useState } from 'react'
import { currentUserRequest, loginRequest, logoutRequest, registerRequest } from '../api/auth'
import { AUTH_TOKEN_KEY } from '../api/client'
import AuthContext from './auth-context'

export function AuthProvider({ children }) {
  const [token, setToken] = useState(() => localStorage.getItem(AUTH_TOKEN_KEY))
  const [user, setUser] = useState(null)
  const [loading, setLoading] = useState(Boolean(localStorage.getItem(AUTH_TOKEN_KEY)))

  useEffect(() => {
    let active = true
    const restore = async () => {
      const storedToken = localStorage.getItem(AUTH_TOKEN_KEY)
      if (!storedToken) {
        if (active) setLoading(false)
        return
      }
      try {
        const restoredUser = await currentUserRequest()
        if (active) {
          setToken(storedToken)
          setUser(restoredUser)
        }
      } catch {
        localStorage.removeItem(AUTH_TOKEN_KEY)
        if (active) {
          setToken(null)
          setUser(null)
        }
      } finally {
        if (active) setLoading(false)
      }
    }
    restore()
    return () => { active = false }
  }, [])

  useEffect(() => {
    const clearSession = () => {
      setToken(null)
      setUser(null)
    }
    window.addEventListener('auth:unauthorized', clearSession)
    return () => window.removeEventListener('auth:unauthorized', clearSession)
  }, [])

  const establishSession = useCallback((result) => {
    setToken(result.token)
    setUser(result.user)
    return result.user
  }, [])

  const updateUser = useCallback((updatedUser) => setUser(updatedUser), [])

  const login = useCallback(async (credentials) => establishSession(await loginRequest(credentials)), [establishSession])
  const register = useCallback(async (values) => establishSession(await registerRequest(values)), [establishSession])
  const logout = useCallback(async () => {
    try {
      await logoutRequest()
    } finally {
      localStorage.removeItem(AUTH_TOKEN_KEY)
      setToken(null)
      setUser(null)
    }
  }, [])

  const value = useMemo(() => ({ user, token, loading, login, register, logout, updateUser }), [user, token, loading, login, register, logout, updateUser])
  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}
