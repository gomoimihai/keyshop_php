import { useEffect, useMemo, useState } from 'react'
import type { ProcessEvent } from './events.ts'
import { applyEvent, emptyScene, type Scene } from './scene.ts'

export const MOVE_SECONDS = 0.6

/** How long an event stays on screen before the next one. A purchase takes half a second, too fast to see. */
function beat(event: ProcessEvent | undefined): number {
  switch (event?.type) {
    case undefined:
    case 'request.accepted':
    case 'request.repeated':
    case 'key.locked':
    case 'charge.recognised':
    case 'outbox.delivered':
    case 'read_model.updated':
    case 'worker.changed':
    case 'breaker.changed':
      return 0
    case 'step.succeeded':
      return 250
    default:
      return MOVE_SECONDS * 1000 + 100
  }
}

/**
 * Shows the events one after the other. This only delays the picture: every change still needs a
 * real event, and without a new one nothing moves.
 */
export function usePlayback(events: readonly ProcessEvent[], speed: number, startAtEnd: boolean): Scene {
  const [shown, setShown] = useState(() => (startAtEnd ? events.length : 0))
  const hasNext = shown < events.length
  const delay = beat(events[shown - 1]) / speed

  useEffect(() => {
    if (!hasNext) {
      return
    }
    const timer = setTimeout(() => {
      setShown((n) => n + 1)
    }, delay)

    return () => {
      clearTimeout(timer)
    }
  }, [shown, hasNext, delay])

  return useMemo(() => events.slice(0, shown).reduce(applyEvent, emptyScene), [events, shown])
}
