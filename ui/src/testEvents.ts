import type { ProcessEvent } from './events.ts'

let id = 0

export function event(sequence: number, type: ProcessEvent['type'], more: Partial<ProcessEvent> = {}): ProcessEvent {
  return {
    id: `event-${++id}`,
    orderId: 'order-1',
    sequence,
    type,
    step: null,
    attempt: null,
    maxAttempts: null,
    status: null,
    durationMs: null,
    nextAttemptAt: null,
    occurredAt: '2026-12-24T12:00:00.000Z',
    ...more,
  }
}
