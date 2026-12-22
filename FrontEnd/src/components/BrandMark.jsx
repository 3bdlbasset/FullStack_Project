import { APP_NAME } from '../config/brand'

export function LogoMark({ className = '' }) {
  return (
    <span className={`grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-primary-500 text-white shadow-sm ${className}`} aria-hidden="true">
      <svg viewBox="0 0 32 32" className="h-7 w-7" fill="none">
        <path d="M7.5 7.5h13.25a4.75 4.75 0 0 1 4.75 4.75v7a4.75 4.75 0 0 1-4.75 4.75H15l-5.25 3v-3.25a4.75 4.75 0 0 1-2.25-4.5v-7A4.75 4.75 0 0 1 12.25 7.5Z" stroke="currentColor" strokeWidth="2" strokeLinejoin="round" />
        <path d="m12 15.8 2.6 2.6 5.6-6.1" stroke="currentColor" strokeWidth="2.3" strokeLinecap="round" strokeLinejoin="round" />
        <circle cx="24.5" cy="6.5" r="2.5" className="fill-accent" />
      </svg>
    </span>
  )
}

export default function BrandMark({ withName = true, className = '', markClassName = '' }) {
  return (
    <span className={`inline-flex items-center gap-3 ${className}`}>
      <LogoMark className={markClassName} />
      {withName && <span className="font-bold tracking-tight">{APP_NAME}</span>}
    </span>
  )
}
