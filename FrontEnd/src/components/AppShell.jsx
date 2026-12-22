import { useEffect, useMemo, useRef, useState } from 'react'
import { Link, NavLink, useLocation, useNavigate } from 'react-router-dom'
import { APP_NAME } from '../config/brand'
import { navigationByRole } from '../config/navigation'
import { useAuth } from '../context/useAuth'
import { useTheme } from '../context/useTheme'
import BrandMark from './BrandMark'
import Badge from './ui/Badge'
import Button from './ui/Button'

const iconPaths = {
  dashboard: <><rect x="3" y="3" width="8" height="8" rx="2"/><rect x="13" y="3" width="8" height="5" rx="2"/><rect x="13" y="10" width="8" height="11" rx="2"/><rect x="3" y="13" width="8" height="8" rx="2"/></>,
  quiz: <><path d="M5 4.5A2.5 2.5 0 0 1 7.5 2H20v17H7.5A2.5 2.5 0 0 0 5 21.5z"/><path d="M5 4.5v17M9 7h7M9 11h7"/></>,
  chart: <><path d="M3 3v18h18"/><path d="m7 14 4-4 3 3 6-7"/><path d="M16 6h4v4"/></>,
  user: <><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></>,
  clock: <><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></>,
  classes: <><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v15H6.5A2.5 2.5 0 0 0 4 20.5z"/><path d="M4 5.5v15M8 7h8M8 11h8"/><path d="M17 21h3"/></>,
  menu: <><path d="M4 7h16M4 12h16M4 17h16"/></>,
  chevron: <path d="m9 18 6-6-6-6"/>,
  sun: <><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M2 12h2m16 0h2M4.93 19.07l1.42-1.42m11.3-11.3 1.42-1.42"/></>,
  moon: <path d="M20.9 13A9 9 0 0 1 11 3.1 9 9 0 1 0 20.9 13Z"/>,
  logout: <><path d="M10 17l5-5-5-5m5 5H3"/><path d="M12 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"/></>,
}

function Icon({ name, className = '' }) {
  return <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" className={className}>{iconPaths[name]}</svg>
}

function safeStoredCollapsed() {
  try { return localStorage.getItem('qcm-sidebar-collapsed') === 'true' } catch { return false }
}

function pageHeading(pathname, role) {
  if (pathname.includes('/profile')) return 'Profile'
  if (pathname.includes('/classes/')) return 'Class details'
  if (pathname.includes('/classes')) return role === 'teacher' ? 'Classes' : 'My classes'
  if (pathname.includes('/results')) return pathname.includes('/quizzes/') ? 'Quiz results' : 'Results overview'
  if (pathname.includes('/quizzes/new')) return 'Create quiz'
  if (pathname.includes('/quizzes/') && pathname.includes('/questions')) return 'Question editor'
  if (pathname.includes('/quizzes/') && pathname.endsWith('/edit')) return 'Edit quiz'
  if (pathname.includes('/quizzes/') && role === 'teacher') return 'Quiz details'
  if (pathname.includes('/attempts/') && pathname.endsWith('/result')) return 'Quiz result'
  if (pathname.includes('/attempts')) return 'My attempts'
  if (pathname.includes('/quizzes')) return 'Quizzes'
  return 'Dashboard'
}

export default function AppShell({ role, children }) {
  const { user, logout } = useAuth()
  const { theme, toggleTheme } = useTheme()
  const navigate = useNavigate()
  const location = useLocation()
  const [collapsed, setCollapsed] = useState(safeStoredCollapsed)
  const [drawerOpen, setDrawerOpen] = useState(false)
  const [desktop, setDesktop] = useState(() => window.matchMedia('(min-width: 1024px)').matches)
  const sidebarRef = useRef(null)
  const hamburgerRef = useRef(null)
  const navItems = navigationByRole[role]
  const heading = pageHeading(location.pathname, role)
  const groupedNavigation = useMemo(() => navItems.reduce((groups, item) => {
    groups[item.group] ||= []
    groups[item.group].push(item)
    return groups
  }, {}), [navItems])

  useEffect(() => {
    const media = window.matchMedia('(min-width: 1024px)')
    const update = () => { setDesktop(media.matches); if (media.matches) setDrawerOpen(false) }
    update()
    media.addEventListener?.('change', update)
    return () => media.removeEventListener?.('change', update)
  }, [])

  useEffect(() => {
    try { localStorage.setItem('qcm-sidebar-collapsed', String(collapsed)) } catch { /* Keep this choice for the current page. */ }
  }, [collapsed])

  useEffect(() => {
    if (!drawerOpen || desktop) return undefined
    const focusable = () => [...(sidebarRef.current?.querySelectorAll('a[href], button:not([disabled])') || [])]
    focusable()[0]?.focus()
    const onKeyDown = (event) => {
      if (event.key === 'Escape') { setDrawerOpen(false); hamburgerRef.current?.focus(); return }
      if (event.key !== 'Tab') return
      const items = focusable()
      if (!items.length) return
      if (event.shiftKey && document.activeElement === items[0]) { event.preventDefault(); items.at(-1).focus() }
      else if (!event.shiftKey && document.activeElement === items.at(-1)) { event.preventDefault(); items[0].focus() }
    }
    document.addEventListener('keydown', onKeyDown)
    return () => document.removeEventListener('keydown', onKeyDown)
  }, [drawerOpen, desktop])

  const signOut = async () => {
    try { await logout() } catch { /* Clear the local session even if the request fails. */ }
    navigate('/login', { replace: true })
  }
  const isSectionActive = (item) => item.label === 'Results'
    ? location.pathname === item.to || /^\/teacher\/quizzes\/[^/]+\/results(?:\/|$)/.test(location.pathname)
    : item.end ? location.pathname === item.to : location.pathname === item.to || location.pathname.startsWith(`${item.to}/`)
  const desktopCollapsed = desktop && collapsed

  return (
    <div className="min-h-screen bg-surface text-ink lg:flex">
      {drawerOpen && !desktop && <button type="button" aria-label="Close navigation" className="fixed inset-0 z-40 cursor-default bg-ink/50 lg:hidden" onClick={() => setDrawerOpen(false)} />}
      <aside ref={sidebarRef} id="app-sidebar" aria-label="Main navigation" aria-hidden={!desktop && !drawerOpen} inert={!desktop && !drawerOpen} className={`fixed inset-y-0 left-0 z-50 flex w-72 flex-col border-r border-border bg-card transition-[width,transform] duration-200 lg:sticky lg:top-0 lg:z-20 lg:h-screen lg:translate-x-0 ${desktopCollapsed ? 'lg:w-[84px]' : 'lg:w-64'} ${drawerOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'}`}>
        <div className={`flex h-[72px] shrink-0 items-center border-b border-border px-5 ${desktopCollapsed ? 'lg:justify-center lg:px-2' : 'justify-between'}`}>
          <Link to={role === 'teacher' ? '/teacher/dashboard' : '/student'} aria-label={APP_NAME} className="overflow-hidden text-ink no-underline"><BrandMark withName={!desktopCollapsed} /></Link>
          <button type="button" className="hidden h-9 w-9 place-items-center rounded-lg text-muted hover:bg-surface hover:text-ink lg:grid" aria-label={collapsed ? 'Expand sidebar' : 'Collapse sidebar'} aria-expanded={!collapsed} onClick={() => setCollapsed((current) => !current)}><Icon name="chevron" className={`h-4 w-4 transition-transform ${collapsed ? '' : 'rotate-180'}`} /></button>
          <button type="button" className="grid h-9 w-9 place-items-center rounded-lg text-muted hover:bg-surface lg:hidden" aria-label="Close navigation" onClick={() => { setDrawerOpen(false); hamburgerRef.current?.focus() }}>×</button>
        </div>
        <nav className="flex-1 space-y-7 overflow-y-auto px-3 py-6" aria-label={`${role} navigation`}>
          {Object.entries(groupedNavigation).map(([group, items]) => <section key={group} aria-label={group}>
            {!desktopCollapsed && <h2 className="mb-2 px-3 text-[10px] font-extrabold uppercase tracking-[.16em] text-muted">{group}</h2>}
            <ul className="space-y-1">{items.map((item) => {
              const active = isSectionActive(item)
              return <li key={item.to}><NavLink to={item.to} end={item.end} aria-current={active ? 'page' : undefined} title={desktopCollapsed ? item.label : undefined} onClick={() => setDrawerOpen(false)} className={`flex min-h-11 items-center gap-3 rounded-xl px-3 text-sm font-semibold no-underline transition-colors ${active ? 'bg-primary-50 text-primary-800 dark:bg-primary-900/50 dark:text-primary-200' : 'text-muted hover:bg-surface hover:text-ink'} ${desktopCollapsed ? 'lg:justify-center lg:px-0' : ''}`}><Icon name={item.icon} className="h-5 w-5 shrink-0"/><span className={desktopCollapsed ? 'lg:sr-only' : ''}>{item.label}</span></NavLink></li>
            })}</ul>
          </section>)}
        </nav>
        <div className={`border-t border-border p-4 ${desktopCollapsed ? 'lg:px-2' : ''}`}><div className={`flex items-center gap-3 rounded-xl bg-surface p-3 ${desktopCollapsed ? 'lg:justify-center lg:px-0' : ''}`}><span className="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-primary-100 text-sm font-extrabold text-primary-800 dark:bg-primary-900 dark:text-primary-100" aria-hidden="true">{user?.name?.slice(0, 1)?.toUpperCase()}</span><div className={desktopCollapsed ? 'lg:sr-only' : ''}><p className="max-w-40 truncate text-xs font-bold text-ink">{user?.name}</p><p className="mt-0.5 text-[10px] capitalize text-muted">{role}</p></div></div></div>
      </aside>

      <div className="min-w-0 flex-1">
        <header className="sticky top-0 z-30 flex min-h-[72px] items-center justify-between gap-3 border-b border-border bg-card/90 px-4 backdrop-blur sm:px-6 lg:px-8">
          <div className="flex min-w-0 items-center gap-3">
            <button ref={hamburgerRef} type="button" className="grid h-10 w-10 shrink-0 place-items-center rounded-xl border border-border text-ink lg:hidden" aria-label="Open navigation" aria-expanded={drawerOpen} aria-controls="app-sidebar" onClick={() => setDrawerOpen(true)}><Icon name="menu" className="h-5 w-5"/></button>
            <div className="min-w-0"><p className="hidden truncate text-[11px] font-semibold text-muted sm:block">{role === 'teacher' ? 'Teacher workspace' : 'Student workspace'} <span aria-hidden="true">/</span> {heading}</p><h1 className="truncate text-base font-bold text-ink sm:mt-0.5 sm:text-lg">{heading}</h1></div>
          </div>
          <div className="flex shrink-0 items-center gap-1.5 sm:gap-3">
            {role === 'teacher' && <Button as={Link} to="/teacher/quizzes/new" size="sm" className="hidden sm:inline-flex">＋ <span className="hidden md:inline">Create quiz</span><span className="md:hidden">Create</span></Button>}
            <button type="button" className="grid h-10 w-10 place-items-center rounded-xl text-muted hover:bg-surface hover:text-ink" onClick={toggleTheme} aria-label={`Switch to ${theme === 'dark' ? 'light' : 'dark'} theme`} title={`Switch to ${theme === 'dark' ? 'light' : 'dark'} theme`}><Icon name={theme === 'dark' ? 'sun' : 'moon'} className="h-5 w-5"/></button>
            <details className="relative">
              <summary className="flex min-h-10 cursor-pointer list-none items-center gap-2 rounded-xl border border-border px-2.5 text-sm font-semibold text-ink outline-none focus-visible:ring-2 focus-visible:ring-primary-400"><span className="grid h-7 w-7 place-items-center rounded-lg bg-primary-100 text-xs font-extrabold text-primary-800 dark:bg-primary-900 dark:text-primary-100">{user?.name?.slice(0, 1)?.toUpperCase()}</span><span className="hidden max-w-28 truncate sm:inline">{user?.name}</span></summary>
              <div className="absolute right-0 z-40 mt-2 w-56 rounded-xl border border-border bg-card p-2 shadow-pop"><div className="border-b border-border px-3 py-2"><p className="truncate text-sm font-bold text-ink">{user?.name}</p><Badge status={role} className="mt-2"/></div><Link to={`/${role}/profile`} className="mt-1 block rounded-lg px-3 py-2 text-sm text-ink no-underline hover:bg-surface" onClick={(event) => event.currentTarget.closest('details')?.removeAttribute('open')}>Profile</Link><button type="button" className="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm text-muted hover:bg-surface hover:text-ink" onClick={signOut}><Icon name="logout" className="h-4 w-4"/>Log out</button></div>
            </details>
          </div>
        </header>
        {children}
      </div>
    </div>
  )
}
