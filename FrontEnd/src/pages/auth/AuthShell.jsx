import { Link } from 'react-router-dom'
import BrandMark from '../../components/BrandMark'
import { APP_TAGLINE } from '../../config/brand'

function AnswerGridPattern() {
  return <svg aria-hidden="true" viewBox="0 0 360 300" className="pointer-events-none absolute -right-6 top-1/2 hidden w-[min(48%,360px)] -translate-y-1/2 text-white/20 md:block"><defs><pattern id="answer-grid" width="48" height="48" patternUnits="userSpaceOnUse"><rect x="5" y="5" width="30" height="30" rx="9" fill="none" stroke="currentColor" strokeWidth="1.5" /><path d="m12 20 5 5 11-12" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" /></pattern></defs><rect width="360" height="300" fill="url(#answer-grid)" /><circle cx="280" cy="45" r="5" className="fill-accent"/><circle cx="48" cy="244" r="4" className="fill-accent"/></svg>
}

export default function AuthShell({ eyebrow, title, description, children, footer }) {
  return (
    <main className="grid min-h-screen bg-surface lg:grid-cols-[1.02fr_.98fr]">
      <section className="relative hidden min-h-screen overflow-hidden bg-gradient-to-br from-ink via-primary-900 to-primary-700 px-10 py-10 text-white lg:flex lg:flex-col lg:justify-between xl:px-16">
        <Link to="/" aria-label="Go to home" className="relative z-10 inline-flex w-fit text-white no-underline"><BrandMark className="text-white" /></Link>
        <AnswerGridPattern />
        <div className="relative z-10 max-w-lg pb-8">
          <p className="text-xs font-extrabold uppercase tracking-[.24em] text-primary-200">Learn · Teach · Evaluate</p>
          <h2 className="mt-5 text-4xl font-bold leading-[1.1] tracking-tight xl:text-5xl">{APP_TAGLINE}</h2>
          <p className="mt-5 max-w-md text-base leading-7 text-white/75">Build clear assessments, keep your classroom organized, and give every learner a focused place to grow.</p>
          <div className="mt-8 flex items-center gap-3 text-sm font-semibold text-white/80"><span className="grid h-7 w-7 place-items-center rounded-lg bg-accent text-ink" aria-hidden="true">✓</span>One calm place for better evaluation</div>
        </div>
        <p className="relative z-10 text-xs text-white/55">Secure workspace · Made for learning</p>
      </section>

      <section className="flex items-center justify-center px-4 py-8 sm:px-8 sm:py-12">
        <div className="w-full max-w-md">
          <Link to="/" aria-label="Go to home" className="mb-8 inline-flex text-ink no-underline lg:hidden"><BrandMark /></Link>
          <div className="mb-6">
            <p className="text-xs font-extrabold uppercase tracking-[.2em] text-primary-700">{eyebrow}</p>
            <h1 className="mt-2 text-3xl font-bold tracking-tight text-ink">{title}</h1>
            <p className="mt-2 text-sm leading-6 text-muted">{description}</p>
          </div>
          <div className="rounded-2xl border border-border bg-card p-5 shadow-card sm:p-8">{children}</div>
          {footer && <p className="mt-5 text-center text-sm text-muted">{footer}</p>}
        </div>
      </section>
    </main>
  )
}
