export function formatResultPercent(value) {
  if (value === null || value === undefined || Number.isNaN(Number(value))) return '—'
  return `${new Intl.NumberFormat(undefined, { maximumFractionDigits: 1 }).format(Number(value))}%`
}

export function formatResultScore(score, total) {
  if (score === null || score === undefined) return '—'
  return `${new Intl.NumberFormat(undefined, { maximumFractionDigits: 2 }).format(Number(score))} / ${new Intl.NumberFormat(undefined, { maximumFractionDigits: 2 }).format(Number(total) || 0)}`
}

export function formatDurationSeconds(value) {
  if (value === null || value === undefined || Number.isNaN(Number(value))) return '—'
  const seconds = Math.max(0, Math.floor(Number(value)))
  const hours = Math.floor(seconds / 3600)
  const minutes = Math.floor((seconds % 3600) / 60)
  const remainder = seconds % 60
  if (hours) return `${hours}h ${minutes}m`
  if (minutes) return `${minutes}m ${remainder}s`
  return `${remainder}s`
}

export function formatResultDate(value) {
  if (!value) return '—'
  const date = new Date(value)
  return Number.isNaN(date.getTime()) ? '—' : new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(date)
}
