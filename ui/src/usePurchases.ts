import { useEffect, useState } from 'react'
import { backend, type Action } from './backend/backend.ts'

export interface Purchases {
  /** Empty when only a plain purchase is possible. */
  actions: Action[]
  isBusy: boolean
  notice: string
  /** The last one that was started. */
  active: Action | null
  start: (action?: Action) => void
}

/** Starts purchases. "onStart" gets their orders: one, or ten for "10 buyers, 1 key". */
export function usePurchases(onStart: (orderIds: string[]) => void): Purchases {
  const [actions, setActions] = useState<Action[]>([])
  const [isBusy, setIsBusy] = useState(false)
  const [active, setActive] = useState<Action | null>(null)
  const [notice, setNotice] = useState('')

  useEffect(() => {
    backend.loadActions().then(setActions, () => undefined)
  }, [])

  const start = (action?: Action) => {
    setIsBusy(true)
    setNotice('')
    setActive(action ?? null)
    backend
      .start(action)
      .then(
        (answers) => {
          onStart([...new Set(answers)])
          setNotice(noticeFor(action, answers))
        },
        (error: unknown) => {
          setNotice(error instanceof Error ? error.message : 'Something went wrong.')
        },
      )
      .finally(() => {
        setIsBusy(false)
      })
  }

  return { actions, isBusy, notice, active, start }
}

function noticeFor(action: Action | undefined, answers: string[]): string {
  if (action === 'compete') {
    return '10 buyers want the last key at the same moment. Exactly one of them gets it.'
  }
  if (action === 'sendTwice') {
    const [first = '', second] = answers
    return first === second
      ? `Two requests with the same Idempotency-Key, and both got order ${first.slice(0, 8)}. Only one purchase runs.`
      : 'The two requests created two orders. That is a bug.'
  }

  return ''
}
