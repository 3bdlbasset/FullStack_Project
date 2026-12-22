import { useState } from 'react'
import { changePassword, updateProfile } from '../api/profile'
import Alert from '../components/ui/Alert'
import Badge from '../components/ui/Badge'
import Button from '../components/ui/Button'
import Card from '../components/ui/Card'
import Input from '../components/ui/Input'
import { useAuth } from '../context/useAuth'
import { useTheme } from '../context/useTheme'
import { describeApiError, validationErrors } from '../utils/errors'

export default function ProfilePage({ role }) {
  const { user, updateUser } = useAuth()
  const { theme, toggleTheme } = useTheme()
  const [profile, setProfile] = useState({ name: user?.name || '', email: user?.email || '', current_password: '' })
  const [password, setPassword] = useState({ current_password: '', password: '', password_confirmation: '' })
  const [profileErrors, setProfileErrors] = useState({})
  const [passwordErrors, setPasswordErrors] = useState({})
  const [profileMessage, setProfileMessage] = useState('')
  const [passwordMessage, setPasswordMessage] = useState('')
  const [savingProfile, setSavingProfile] = useState(false)
  const [savingPassword, setSavingPassword] = useState(false)

  const emailChanged = profile.email !== user?.email
  const updateField = (event) => setProfile((current) => ({ ...current, [event.target.name]: event.target.value }))
  const updatePasswordField = (event) => setPassword((current) => ({ ...current, [event.target.name]: event.target.value }))

  const saveProfile = async (event) => {
    event.preventDefault()
    setProfileErrors({}); setProfileMessage(''); setSavingProfile(true)
    const payload = { name: profile.name, email: profile.email }
    if (emailChanged) payload.current_password = profile.current_password
    try {
      const updated = await updateProfile(payload)
      updateUser(updated)
      setProfile((current) => ({ ...current, current_password: '' }))
      setProfileMessage('Profile updated.')
    } catch (error) {
      setProfileErrors(validationErrors(error))
      setProfileMessage(describeApiError(error))
    } finally { setSavingProfile(false) }
  }

  const savePassword = async (event) => {
    event.preventDefault()
    setPasswordErrors({}); setPasswordMessage(''); setSavingPassword(true)
    try {
      await changePassword(password)
      setPassword({ current_password: '', password: '', password_confirmation: '' })
      setPasswordMessage('Password updated. Other signed-in sessions have been logged out.')
    } catch (error) {
      setPasswordErrors(validationErrors(error))
      setPasswordMessage(describeApiError(error))
    } finally { setSavingPassword(false) }
  }

  return <main className="mx-auto max-w-5xl space-y-5 px-4 py-7 sm:px-6 lg:px-8 lg:py-9">
    <section><p className="text-xs font-extrabold uppercase tracking-[.16em] text-primary-700">Account</p><h2 className="mt-2 text-2xl font-extrabold text-ink sm:text-3xl">Your profile</h2><p className="mt-2 text-sm text-muted">Manage your personal details, security, and appearance.</p></section>
    <div className="grid gap-5 lg:grid-cols-[minmax(0,1fr)_300px]">
      <div className="space-y-5">
        <Card className="p-5 sm:p-7"><h3 className="text-base font-bold text-ink">Personal details</h3><p className="mt-1 text-sm text-muted">Your role is managed by the platform and cannot be changed here.</p>{profileMessage && <Alert tone={profileMessage === 'Profile updated.' ? 'success' : 'error'} className="mt-4">{profileMessage}</Alert>}
          <form onSubmit={saveProfile} className="mt-5 space-y-4"><Input label="Full name" id="profile-name" name="name" autoComplete="name" required value={profile.name} onChange={updateField} error={profileErrors.name?.[0]}/><Input label="Email address" id="profile-email" name="email" type="email" autoComplete="email" required value={profile.email} onChange={updateField} error={profileErrors.email?.[0]}/>{emailChanged && <Input label="Current password (to change email)" id="profile-current-password" name="current_password" type="password" autoComplete="current-password" required value={profile.current_password} onChange={updateField} error={profileErrors.current_password?.[0]}/>}<Button type="submit" loading={savingProfile}>Save profile</Button></form>
        </Card>
        <Card className="p-5 sm:p-7"><h3 className="text-base font-bold text-ink">Change password</h3><p className="mt-1 text-sm text-muted">Use at least 8 characters with letters and numbers.</p>{passwordMessage && <Alert tone={passwordMessage.startsWith('Password updated') ? 'success' : 'error'} className="mt-4">{passwordMessage}</Alert>}
          <form onSubmit={savePassword} className="mt-5 space-y-4"><Input label="Current password" id="current-password" name="current_password" type="password" autoComplete="current-password" required value={password.current_password} onChange={updatePasswordField} error={passwordErrors.current_password?.[0]}/><Input label="New password" id="new-password" name="password" type="password" autoComplete="new-password" minLength={8} required value={password.password} onChange={updatePasswordField} error={passwordErrors.password?.[0]}/><Input label="Confirm new password" id="confirm-new-password" name="password_confirmation" type="password" autoComplete="new-password" required value={password.password_confirmation} onChange={updatePasswordField} error={passwordErrors.password?.[0]}/><Button type="submit" variant="secondary" loading={savingPassword}>Update password</Button></form>
        </Card>
      </div>
      <aside className="space-y-5"><Card className="p-5 sm:p-6"><h3 className="text-sm font-bold text-ink">Account role</h3><Badge status={role} className="mt-3"/><p className="mt-3 text-xs leading-5 text-muted">Role access is assigned securely when your account is created.</p></Card><Card className="p-5 sm:p-6"><h3 className="text-sm font-bold text-ink">Appearance</h3><p className="mt-1 text-xs text-muted">Saved on this device.</p><div className="mt-4 flex items-center justify-between gap-3"><span className="text-sm font-semibold text-ink">{theme === 'dark' ? 'Dark theme' : 'Light theme'}</span><Button variant="secondary" size="sm" onClick={toggleTheme} aria-label={`Switch to ${theme === 'dark' ? 'light' : 'dark'} theme`}>Switch theme</Button></div></Card></aside>
    </div>
  </main>
}
