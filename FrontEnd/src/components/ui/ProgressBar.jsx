export default function ProgressBar({ value = 0, max = 100, label, className = '' }) {
  const percentage = max > 0 ? Math.min(100, Math.max(0, (value / max) * 100)) : 0
  return <div className={className}><div className="mb-1.5 flex justify-between gap-3 text-xs text-muted"><span>{label}</span><span className="tabular-nums font-semibold text-ink">{Math.round(percentage)}%</span></div><div className="h-2 overflow-hidden rounded-full bg-primary-100" role="progressbar" aria-label={label} aria-valuenow={Math.round(percentage)} aria-valuemin="0" aria-valuemax="100"><span className="block h-full rounded-full bg-primary-500 transition-[width] duration-200" style={{ width: `${percentage}%` }} /></div></div>
}
