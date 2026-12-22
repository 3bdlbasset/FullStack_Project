import Card from '../ui/Card'

export default function StatCard({ label, value, detail }) {
  return <Card className="min-w-0 p-4 sm:p-5"><p className="text-xs font-bold uppercase tracking-wider text-muted">{label}</p><p className="mt-2 break-words text-2xl font-extrabold tabular-nums tracking-tight text-ink sm:text-3xl">{value}</p>{detail && <p className="mt-1 text-xs leading-5 text-muted">{detail}</p>}</Card>
}
