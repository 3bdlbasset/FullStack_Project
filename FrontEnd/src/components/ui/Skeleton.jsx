export default function Skeleton({ className = '' }) {
  return <span className={`block animate-pulse rounded-lg bg-primary-100 ${className}`} aria-hidden="true" />
}
