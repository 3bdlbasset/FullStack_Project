export default function EmptyState({ icon = '✦', title, description, action, className = '' }) {
  return <section className={`rounded-2xl border border-dashed border-primary-200 bg-card px-6 py-12 text-center ${className}`}><div className="mx-auto grid h-12 w-12 place-items-center rounded-xl bg-primary-50 text-xl font-bold text-primary-700" aria-hidden="true">{icon}</div><h2 className="mt-4 text-lg font-bold text-ink">{title}</h2><p className="mx-auto mt-1.5 max-w-md text-sm leading-6 text-muted">{description}</p>{action && <div className="mt-5">{action}</div>}</section>
}
