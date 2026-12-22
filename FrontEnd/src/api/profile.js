import api from './client'

export async function updateProfile(payload) {
  const { data } = await api.patch('/me', payload)
  return data.data
}

export async function changePassword(payload) {
  const { data } = await api.put('/me/password', payload)
  return data
}
