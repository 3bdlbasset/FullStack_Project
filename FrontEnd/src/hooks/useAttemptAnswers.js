import { useCallback, useEffect, useRef, useState } from 'react'
import { saveStudentAnswer } from '../api/student'

const storageKey = (attemptId) => `qcm-attempt-${attemptId}-answers`

export default function useAttemptAnswers(attemptId) {
  const [initial] = useState(() => {
    const persisted = readPersisted(attemptId)
    return { answers: persisted.answers || {}, states: Object.fromEntries(Object.keys(persisted.unsynced || {}).map((questionId) => [questionId, 'failed'])) }
  })
  const [answers, setAnswers] = useState(initial.answers)
  const [states, setStates] = useState(initial.states)
  const [online, setOnline] = useState(navigator.onLine)
  const queues = useRef(new Map())
  const latest = useRef(initial.answers)
  const retryLatest = useRef(null)


  const persist = useCallback((nextAnswers, nextStates) => {
    const unsynced = Object.fromEntries(Object.entries(nextStates).filter(([, status]) => status === 'failed' || status === 'saving').map(([questionId, status]) => [questionId, status]))
    sessionStorage.setItem(storageKey(attemptId), JSON.stringify({ answers: nextAnswers, unsynced }))
  }, [attemptId])

  const setAnswer = useCallback((questionId, optionId) => {
    const questionKey = String(questionId)
    const next = { ...latest.current, [questionKey]: optionId }
    latest.current = next
    setAnswers(next)
    setStates((current) => {
      const updated = { ...current, [questionKey]: online ? 'saving' : 'failed' }
      persist(next, updated)
      return updated
    })
    if (!online) return Promise.resolve()

    const previous = queues.current.get(questionKey) || Promise.resolve()
    const request = previous.catch(() => undefined).then(async () => {
      const finalOption = latest.current[questionKey]
      await saveStudentAnswer(attemptId, { question_id: Number(questionId), option_id: finalOption })
      setStates((current) => {
        const updated = { ...current, [questionKey]: 'saved' }
        persist(latest.current, updated)
        return updated
      })
    }).catch((error) => {
      setStates((current) => {
        const updated = { ...current, [questionKey]: 'failed' }
        persist(latest.current, updated)
        return updated
      })
      throw error
    })
    queues.current.set(questionKey, request)
    request.finally(() => { if (queues.current.get(questionKey) === request) queues.current.delete(questionKey) }).catch(() => undefined)
    return request
  }, [attemptId, online, persist])

  const retryFailed = useCallback(() => {
    Object.entries(states).filter(([, status]) => status === 'failed').forEach(([questionId]) => setAnswer(questionId, latest.current[questionId]))
  }, [setAnswer, states])
  const hydrate = useCallback((serverAnswers) => {
    const server = (serverAnswers || []).reduce((acc, answer) => ({ ...acc, [answer.question_id]: answer.option_id }), {})
    const persisted = readPersisted(attemptId)
    const pending = persisted.unsynced || {}
    const merged = { ...server, ...Object.fromEntries(Object.keys(pending).map((questionId) => [questionId, latest.current[questionId]])) }
    latest.current = merged
    setAnswers(merged)
    setStates((current) => ({ ...Object.fromEntries(Object.keys(server).map((questionId) => [questionId, 'saved'])), ...current }))
  }, [attemptId])
  useEffect(() => { retryLatest.current = retryFailed }, [retryFailed])

  const flush = useCallback(async () => { await Promise.allSettled([...queues.current.values()]) }, [])
  useEffect(() => {
    const onlineNow = () => setOnline(true)
    const offlineNow = () => setOnline(false)
    window.addEventListener('online', onlineNow)
    window.addEventListener('offline', offlineNow)
    return () => { window.removeEventListener('online', onlineNow); window.removeEventListener('offline', offlineNow) }
  }, [])
  useEffect(() => { if (online) retryLatest.current?.() }, [online])

  return { answers, states, online, setAnswer, retryFailed, hydrate, flush, allSaved: online && Object.values(states).every((status) => status === 'saved' || status === undefined) }
}

function readPersisted(attemptId) {
  try { return JSON.parse(sessionStorage.getItem(storageKey(attemptId)) || '{}') }
  catch { return {} }
}
