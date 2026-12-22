export default function Spinner({ size = 'md', tone = 'primary', className = '' }) {
  const sizes = { sm: 'h-4 w-4', md: 'h-6 w-6', lg: 'h-8 w-8' }
  const tones = { primary: 'border-primary-200 border-t-primary-600', light: 'border-white/40 border-t-white', muted: 'border-border border-t-muted' }
  return <span className={`inline-block animate-spin rounded-full border-2 ${sizes[size]} ${tones[tone]} ${className}`} role="status"><span className="sr-only">Loading</span></span>
}
