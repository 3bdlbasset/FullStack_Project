import { useEffect, useRef } from 'react'

export default function Modal({ title, children, footer, onClose, className = '' }) {
  const dialogRef = useRef(null)
  const closeRef = useRef(onClose)
  useEffect(() => { closeRef.current = onClose }, [onClose])
  useEffect(() => {
    const previouslyFocused = document.activeElement
    const dialog = dialogRef.current
    const focusable = () => [...(dialog?.querySelectorAll('button:not([disabled]), input:not([disabled]), textarea:not([disabled]), select:not([disabled]), a[href]') || [])]
    focusable()[0]?.focus()
    const onKeyDown = (event) => {
      if (event.key === 'Escape') { closeRef.current?.(); return }
      if (event.key !== 'Tab') return
      const items = focusable()
      if (!items.length) { event.preventDefault(); return }
      if (event.shiftKey && document.activeElement === items[0]) { event.preventDefault(); items.at(-1).focus() }
      else if (!event.shiftKey && document.activeElement === items.at(-1)) { event.preventDefault(); items[0].focus() }
    }
    document.addEventListener('keydown', onKeyDown)
    return () => {
      document.removeEventListener('keydown', onKeyDown)
      if (previouslyFocused instanceof HTMLElement) previouslyFocused.focus()
    }
  }, [])
  return <div className="fixed inset-0 z-50 grid place-items-center bg-ink/45 p-4" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget) onClose?.() }}><section ref={dialogRef} role="dialog" aria-modal="true" aria-label={title} className={`w-full max-w-md rounded-2xl border border-border bg-card p-6 shadow-pop ${className}`}><h2 className="text-lg font-bold text-ink">{title}</h2><div className="mt-3 text-sm leading-6 text-muted">{children}</div>{footer && <div className="mt-6 flex justify-end gap-2">{footer}</div>}</section></div>
}
