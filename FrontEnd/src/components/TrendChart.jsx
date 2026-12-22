import Card from './ui/Card'

export default function TrendChart({ title, description, points, className = '' }) {
  const values = points.map((point) => Number(point.value) || 0)
  const peak = Math.max(100, ...values)
  const chartPoints = points.map((point, index) => ({
    ...point,
    x: points.length === 1 ? 320 : 32 + (index / (points.length - 1)) * 576,
    y: 178 - ((Number(point.value) || 0) / peak) * 150,
  }))
  const path = chartPoints.map(({ x, y }) => `${x},${y}`).join(' ')

  return <Card className={`p-5 sm:p-6 ${className}`}>
    <div className="mb-4"><h2 className="text-base font-bold text-ink">{title}</h2>{description && <p className="mt-1 text-xs text-muted">{description}</p>}</div>
    {points.length ? <>
      <svg role="img" aria-label={`${title}: ${points.map((point) => `${point.label} ${point.value}%`).join(', ')}`} viewBox="0 0 640 220" className="h-auto w-full overflow-visible">
        <title>{title}</title>
        {[25, 75, 125, 175].map((y) => <line key={y} x1="28" x2="612" y1={y} y2={y} stroke="var(--qcm-border)" strokeDasharray="4 5"/>)}
        <polyline points={path} fill="none" stroke="var(--qcm-primary-500)" strokeWidth="4" strokeLinecap="round" strokeLinejoin="round"/>
        {chartPoints.map((point, index) => <g key={`${point.label}-${index}`}><circle cx={point.x} cy={point.y} r="5" fill="var(--qcm-card)" stroke="var(--qcm-primary-500)" strokeWidth="3"/><text x={point.x} y="207" textAnchor="middle" fill="var(--qcm-muted)" fontSize="11">{point.shortLabel || point.label}</text></g>)}
      </svg>
      <details className="mt-2 text-xs text-muted"><summary className="w-fit cursor-pointer font-semibold underline underline-offset-2">View chart data table</summary><div className="mt-3 overflow-x-auto"><table className="w-full text-left"><thead><tr><th className="px-2 py-1">Period</th><th className="px-2 py-1">Average score</th><th className="px-2 py-1">Attempts</th></tr></thead><tbody>{points.map((point, index) => <tr key={`${point.label}-${index}`} className="border-t border-border"><td className="px-2 py-1">{point.label}</td><td className="px-2 py-1 tabular-nums">{point.value}%</td><td className="px-2 py-1 tabular-nums">{point.count ?? '—'}</td></tr>)}</tbody></table></div></details>
    </> : <p className="py-12 text-center text-sm text-muted">No score data yet.</p>}
  </Card>
}
