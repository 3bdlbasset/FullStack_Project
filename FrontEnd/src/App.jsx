import { useEffect } from 'react'
import { BrowserRouter } from 'react-router-dom'
import { AuthProvider } from './context/AuthContext'
import { ToastProvider } from './context/ToastContext'
import AppRoutes from './routes/AppRoutes'
import { APP_NAME } from './config/brand'
import AppErrorBoundary from './components/AppErrorBoundary'
import { ThemeProvider } from './context/ThemeContext'

function App() {
  useEffect(() => { document.title = `${APP_NAME} — Evaluation workspace` }, [])
  return (
    <ThemeProvider>
      <BrowserRouter>
        <AuthProvider>
          <ToastProvider>
            <AppErrorBoundary><AppRoutes /></AppErrorBoundary>
          </ToastProvider>
        </AuthProvider>
      </BrowserRouter>
    </ThemeProvider>
  )
}

export default App
