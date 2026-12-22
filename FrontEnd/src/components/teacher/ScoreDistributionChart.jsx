export default function ScoreDistributionChart({ distribution }) {
  const maximum = Math.max(1, ...distribution.map((bucket) => Number(bucket.count) || 0))
  return <section aria-labelledby="distribution-title" className="rounded-2xl border border-border bg-card p-5 shadow-card sm:p-6">
    <h2 id="distribution-title" className="text-lg font-extrabold text-ink">Score distribution</h2>
    <p className="mt-1 text-sm text-muted">Finished attempts grouped by percentage score.</p>
    <div role="img" aria-label="Bar chart showing the number of attempts in each score range" className="mt-6 grid h-48 grid-cols-5 items-end gap-3 border-b border-border px-1 sm:gap-6">
      {distribution.map((bucket) => <div key={bucket.range} className="flex h-full flex-col items-center justify-end gap-2"><span className="text-xs font-bold tabular-nums text-ink">{bucket.count}</span><div className="flex w-full flex-1 items-end"><span className="block w-full rounded-t-lg bg-primary-500 transition-[height] duration-200" style={{ height: `${bucket.count ? Math.max(6, (bucket.count / maximum) * 100) : 0}%` }} /></div><span className="pb-2 text-[11px] font-semibold text-muted">{bucket.range}%</span></div>)}
    </div>
    <table className="mt-4 w-full text-left text-xs"><caption className="sr-only">Score distribution counts by percentage range</caption><thead><tr className="text-muted"><th className="py-1 font-semibold">Score range</th><th className="py-1 text-right font-semibold">Attempts</th></tr></thead><tbody>{distribution.map((bucket) => <tr key={bucket.range} className="border-t border-border"><th scope="row" className="py-1.5 font-medium text-ink">{bucket.range}%</th><td className="py-1.5 text-right tabular-nums text-ink">{bucket.count}</td></tr>)}</tbody></table>
  </section>
}
