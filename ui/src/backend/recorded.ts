import type { ProcessEvent } from '../events.ts'
import type { Action, Backend } from './backend.ts'
import json from './recordings.json'

/** Written by scripts/record.mjs. Times are in milliseconds, "order" is the number of the buyer. */
export interface Recording {
  /** The order that each request got. Twice the same one for a repeated request. */
  requests: number[]
  events: (Omit<ProcessEvent, 'id' | 'orderId' | 'occurredAt' | 'nextAttemptAt'> & {
    at: number
    order: number | null
    nextAttemptIn: number | null
  })[]
}

export const recordings = json as unknown as Record<Action, Recording>

const newId = () => Array.from(crypto.getRandomValues(new Uint8Array(4)), (byte) => byte.toString(16).padStart(2, '0')).join('')

/** Turns a recording into events of a purchase that starts at this moment. */
export function replay({ requests, events }: Recording, startedAt: number, firstSystemSequence = 1) {
  const orderIds = [...new Set(requests)].map(newId)
  let systemSequence = firstSystemSequence

  return {
    orderIds: requests.map((order) => orderIds[order] ?? ''),
    events: events.map(({ at, order, nextAttemptIn, ...event }): ProcessEvent => {
      const occurredAt = startedAt + at
      return {
        ...event,
        id: newId() + newId(),
        orderId: order === null ? null : (orderIds[order] ?? null),
        // Breaker and worker events have one sequence for all purchases, so it has to go on.
        sequence: order === null ? systemSequence++ : event.sequence,
        occurredAt: new Date(occurredAt).toISOString(),
        nextAttemptAt: nextAttemptIn === null ? null : new Date(occurredAt + nextAttemptIn).toISOString(),
      }
    }),
  }
}

/** Replays recordings of real purchases, at the speed at which they happened. Needs no server. */
function createRecordedBackend(): Backend {
  const listeners = new Set<(event: ProcessEvent) => void>()
  const past: ProcessEvent[] = []
  let coming: ProcessEvent[] = []
  let timers: ReturnType<typeof setTimeout>[] = []
  let systemSequence = 1

  const emit = (event: ProcessEvent) => {
    past.push(event)
    listeners.forEach((listener) => {
      listener(event)
    })
  }

  /** Recordings know nothing of each other, so the running one has to end before the next. */
  const finish = () => {
    timers.forEach(clearTimeout)
    timers = []
    const rest = coming
    coming = []
    rest.forEach(emit)
  }

  return {
    isRecorded: true,
    listen(onEvent, onOpen) {
      listeners.add(onEvent)
      onOpen()
      return () => {
        listeners.delete(onEvent)
      }
    },
    loadOrderEvents: (orderId) => Promise.resolve(past.filter((event) => event.orderId === orderId)),
    loadSystemEvents: () => Promise.resolve([]),
    loadActions: () => Promise.resolve(Object.keys(recordings) as Action[]),
    start(action = 'success') {
      finish()
      const startedAt = Date.now()
      const purchase = replay(recordings[action], startedAt, systemSequence)
      systemSequence += purchase.events.filter((event) => event.orderId === null).length
      coming = purchase.events
      timers = purchase.events.map((event) =>
        setTimeout(() => {
          coming = coming.filter((other) => other !== event)
          emit(event)
        }, Date.parse(event.occurredAt) - startedAt),
      )

      return Promise.resolve(purchase.orderIds)
    },
  }
}

export const recordedBackend = /* @__PURE__ */ createRecordedBackend()
