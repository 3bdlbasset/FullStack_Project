const styles = {
  info: 'border-primary-200 bg-primary-50 text-primary-900',
  success: 'border-success/25 bg-success-tint text-success-ink',
  error: 'border-danger/25 bg-danger-tint text-danger-ink',
  warning: 'border-accent/50 bg-accent/10 text-ink',
}
const icons = { info: 'i', success: '✓', error: '!', warning: '!' }

export default function Alert({ tone = 'info', title, children, className = '', ...props }) {
  if (!children && !title) return null
  return <div role={tone === 'error' ? 'alert' : 'status'} className={`flex gap-3 rounded-xl border px-4 py-3 text-sm ${styles[tone]} ${className}`} {...props}><span className="grid h-5 w-5 shrink-0 place-items-center rounded-full border border-current text-xs font-extrabold" aria-hidden="true">{icons[tone]}</span><span className="min-w-0 whitespace-pre-line">{title && <strong className="mb-0.5 block">{title}</strong>}{children}</span></div>
}
