import BrandMark from './BrandMark'
import Card from './ui/Card'
import Spinner from './ui/Spinner'

export default function LoadingScreen({ label = 'Loading your workspace' }) {
  return <main className="grid min-h-screen place-items-center bg-surface px-5 py-10"><Card className="flex items-center gap-4 px-6 py-5"><BrandMark withName={false} markClassName="h-9 w-9" /><Spinner /><span className="text-sm font-semibold text-muted">{label}</span></Card></main>
}
