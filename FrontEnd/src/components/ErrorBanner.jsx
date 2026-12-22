import Alert from './ui/Alert'

export default function ErrorBanner({ children, tone = 'error' }) {
  return children ? <Alert tone={tone}>{children}</Alert> : null
}
