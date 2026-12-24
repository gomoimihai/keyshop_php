import type { ProcessEvent } from './events.ts'

/**
 * Puts events into the order in which they happened. They can arrive twice (history and live),
 * and in the wrong order (several backend processes publish them).
 */
export interface EventLog {
  /** Ready to be shown. Only ever grows at the end. */
  readonly ready: readonly ProcessEvent[]
  /** Arrived before an event that must come first, by order. */
  readonly early: Readonly<Record<string, readonly ProcessEvent[]>>
  /** The last sequence in "ready", by order, or by type for the breaker and the worker. */
  readonly last: Readonly<Record<string, number>>
}

export const emptyLog: EventLog = { ready: [], early: {}, last: {} }

export function addEvents(log: EventLog, events: readonly ProcessEvent[]): EventLog {
  return events.reduce(addEvent, log)
}

/** Orders with a gap. Their history has to be loaded, because a live event got lost or is late. */
export function ordersWithGaps(log: EventLog): string[] {
  return Object.keys(log.early)
}

function addEvent(log: EventLog, event: ProcessEvent): EventLog {
  const stream = event.orderId ?? event.type
  const last = log.last[stream] ?? 0

  if (event.sequence <= last) {
    return log
  }

  // The breaker and the worker only matter in their current state, so gaps are fine there.
  if (event.orderId === null || event.sequence === last + 1) {
    return takeEarly(append(log, stream, event), stream)
  }

  const waiting = log.early[stream] ?? []
  if (waiting.some((other) => other.sequence === event.sequence)) {
    return log
  }

  return { ...log, early: { ...log.early, [stream]: [...waiting, event] } }
}

function append(log: EventLog, stream: string, event: ProcessEvent): EventLog {
  return { ...log, ready: [...log.ready, event], last: { ...log.last, [stream]: event.sequence } }
}

/** Continues with events that were waiting for the one that was just added. */
function takeEarly(log: EventLog, stream: string): EventLog {
  const { [stream]: waiting, ...early } = log.early
  if (waiting === undefined) {
    return log
  }

  const next = waiting.find((event) => event.sequence === (log.last[stream] ?? 0) + 1)
  const rest = waiting.filter((event) => event.sequence > (log.last[stream] ?? 0) && event !== next)
  const cleaned = { ...log, early: rest.length > 0 ? { ...early, [stream]: rest } : early }

  return next === undefined ? cleaned : takeEarly(append(cleaned, stream, next), stream)
}
