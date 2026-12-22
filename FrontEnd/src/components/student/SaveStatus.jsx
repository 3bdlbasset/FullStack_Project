export default function SaveStatus({ online, allSaved, hasFailures = false }) {
  if (!online) return <span role="status" className="inline-flex items-center gap-2 text-xs font-semibold text-danger-ink"><span aria-hidden="true">!</span>Offline, answers will sync when you reconnect</span>
  if (hasFailures) return <span role="status" className="inline-flex items-center gap-2 text-xs font-semibold text-danger-ink"><span aria-hidden="true">!</span>Some answers need retry</span>
  return <span role="status" className="inline-flex items-center gap-2 text-xs font-semibold text-success-ink"><span aria-hidden="true">{allSaved ? '✓' : '•'}</span>{allSaved ? 'All answers saved' : 'Saving answers…'}</span>
}
