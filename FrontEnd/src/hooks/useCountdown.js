import { useEffect, useRef, useState } from 'react'

export function formatCountdown(seconds) {
  const safe = Math.max(0, Math.floor(seconds))
  const hours = Math.floor(safe / 3600)
  const minutes = Math.floor((safe % 3600) / 60)
  const remaining = safe % 60
  return hours ? `${hours}:${String(minutes).padStart(2, '0')}:${String(remaining).padStart(2, '0')}` : `${String(minutes).padStart(2, '0')}:${String(remaining).padStart(2, '0')}`
}

export default function useCountdown(deadline) {
  const [now, setNow] = useState(() => Date.now())
  const [announcement, setAnnouncement] = useState('')
  const announced = useRef(new Set())
  const previousSeconds = useRef(null)
  const seconds = deadline ? Math.max(0, Math.ceil((deadline - now) / 1000)) : 0

  useEffect(() => {
    const timer = window.setInterval(() => setNow(Date.now()), 1000)
    return () => window.clearInterval(timer)
  }, [])

  useEffect(() => {
    if (!deadline) return
    const previous = previousSeconds.current
    previousSeconds.current = seconds
    if (previous === null || seconds === 0) return
    const thresholds = [[300, '5 minutes remaining'], [60, '1 minute remaining'], [10, '10 seconds remaining']]
    thresholds.some(([threshold, message]) => {
      if (previous > threshold && seconds <= threshold && !announced.current.has(threshold)) {
        announced.current.add(threshold)
        setAnnouncement(message)
        return true
      }
      return false
    })
  }, [deadline, seconds])

  return { seconds, announcement, formatted: formatCountdown(seconds) }
}
