const variants = {
  draft: 'bg-primary-50 text-primary-800',
  published: 'bg-success-tint text-success-ink',
  open: 'bg-success-tint text-success-ink',
  upcoming: 'bg-primary-50 text-primary-800',
  closed: 'bg-surface text-muted',
  completed: 'bg-primary-100 text-primary-800 dark:bg-primary-900/70 dark:text-primary-100',
  teacher: 'bg-primary-100 text-primary-800 dark:bg-primary-900/70 dark:text-primary-100',
  student: 'bg-primary-100 text-primary-800 dark:bg-primary-900/70 dark:text-primary-100',
  in_progress: 'bg-primary-50 text-primary-800',
  submitted: 'bg-success-tint text-success-ink',
  expired: 'bg-surface text-muted',
}

const labels = { in_progress: 'In progress' }

export default function Badge({ status, children, className = '' }) {
  const key = status?.toLowerCase()
  return <span className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-bold ${variants[key] || 'bg-surface text-muted'} ${className}`}><span className="h-1.5 w-1.5 rounded-full bg-current" aria-hidden="true" />{children || labels[key] || status}</span>
}
