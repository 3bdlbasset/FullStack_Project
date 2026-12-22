export default function Card({ as: Element = 'section', className = '', children, ...props }) {
  return <Element className={`rounded-2xl border border-border bg-card shadow-card ${className}`} {...props}>{children}</Element>
}
