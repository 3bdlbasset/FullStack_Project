import { useCallback, useState } from 'react'
import ToastContext from './toast-context'
import Toast from '../components/ui/Toast'

export function ToastProvider({ children }) {
  const [toast, setToast] = useState(null)
  const showToast = useCallback((message, tone = 'success') => {
    const id = Date.now()
    setToast({ message, tone, id })
    window.setTimeout(() => setToast((current) => current?.id === id ? null : current), 5000)
  }, [])

  return (
    <ToastContext.Provider value={showToast}>
      {children}
      {toast && <div className="fixed bottom-5 right-5 z-50 px-4"><Toast message={toast.message} tone={toast.tone} onDismiss={() => setToast(null)} /></div>}
    </ToastContext.Provider>
  )
}
