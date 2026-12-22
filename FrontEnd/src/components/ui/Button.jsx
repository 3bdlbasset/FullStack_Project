import Spinner from './Spinner'

const variants = {
  primary: 'bg-primary-500 text-white shadow-sm hover:bg-primary-600 focus-visible:outline-primary-400',
  secondary: 'border border-border bg-card text-ink hover:bg-primary-50 hover:border-primary-200',
  ghost: 'text-muted hover:bg-primary-50 hover:text-primary-700',
  danger: 'bg-danger-tint text-danger-ink hover:brightness-95',
}

const sizes = { sm: 'min-h-9 px-3 text-xs', md: 'min-h-11 px-4 text-sm', lg: 'min-h-12 px-5 text-sm' }

export default function Button({ as: Element = 'button', variant = 'primary', size = 'md', loading = false, disabled = false, type = 'button', className = '', children, ...props }) {
  return (
    <Element {...(Element === 'button' ? { type, disabled: disabled || loading } : {})} aria-disabled={Element !== 'button' && (disabled || loading) ? true : undefined} className={`inline-flex items-center justify-center gap-2 rounded-xl font-semibold transition duration-200 focus-visible:outline-2 focus-visible:outline-offset-2 disabled:opacity-55 ${variants[variant]} ${sizes[size]} ${className}`} {...props}>
      {loading && <Spinner size="sm" tone={variant === 'primary' ? 'light' : 'primary'} />}
      {children}
    </Element>
  )
}
