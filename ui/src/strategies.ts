import type { ProcessEvent } from './events.ts'
import type { Scene } from './scene.ts'

export const STRATEGIES = [
  'request',
  'durable',
  'key',
  'payment',
  'retry',
  'breaker',
  'saga',
  'outbox',
  'readModel',
] as const
export type Strategy = (typeof STRATEGIES)[number]

/**
 * Which strategies an event proves to be at work. Only facts from the backend count: for example,
 * a retry alone does not show that the provider recognised the charge, so it says nothing about that.
 *
 * @param before the scene just before the event
 */
export function strategiesShownBy(event: ProcessEvent, before: Scene): Strategy[] {
  switch (event.type) {
    case 'request.repeated':
      return ['request']
    case 'key.locked':
      return ['key']
    case 'charge.recognised':
      return ['payment']
    case 'outbox.delivered':
      return ['outbox']
    case 'read_model.updated':
      return ['readModel']
    case 'step.failed':
      return event.status === 'out_of_stock' ? ['key'] : []
    case 'step.retrying':
      return event.status === 'circuit_open' ? ['retry', 'breaker'] : ['retry']
    case 'compensation.started':
      return before.hasLostWorker ? ['saga', 'durable'] : ['saga']
    case 'step.started':
      return before.hasLostWorker ? ['durable'] : []
    case 'breaker.changed':
      // The breaker serves all orders. It only belongs to this purchase while it runs.
      return before.current !== null && before.outcome === null ? ['breaker'] : []
    default:
      return []
  }
}
