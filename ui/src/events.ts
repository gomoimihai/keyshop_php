/** One process event, exactly as the backend stores and publishes it. */
export interface ProcessEvent {
  id: string
  /** Null for the circuit breaker and the worker, which serve all orders. */
  orderId: string | null
  sequence: number
  type: EventType
  step: string | null
  attempt: number | null
  /** Null means: retried without a limit. */
  maxAttempts: number | null
  status: string | null
  durationMs: number | null
  nextAttemptAt: string | null
  occurredAt: string
}

export type EventType =
  | 'request.accepted'
  | 'request.repeated'
  | 'workflow.started'
  | 'workflow.completed'
  | 'workflow.failed'
  | 'step.started'
  | 'step.succeeded'
  | 'step.failed'
  | 'step.retrying'
  | 'compensation.started'
  | 'compensation.succeeded'
  | 'key.locked'
  | 'charge.recognised'
  | 'outbox.delivered'
  | 'breaker.changed'
  | 'worker.changed'
  | 'read_model.updated'

export const FORWARD = ['createOrder', 'reserveKey', 'charge', 'completeOrder'] as const
export const UNDO = ['refund', 'releaseKey', 'cancelOrder'] as const
export type Forward = (typeof FORWARD)[number]
export type Undo = (typeof UNDO)[number]
export type Step = Forward | Undo

export const isUndo = (step: string): step is Undo => (UNDO as readonly string[]).includes(step)

export const isStep = (step: string | null): step is Step =>
  step !== null && ([...FORWARD, ...UNDO] as readonly string[]).includes(step)
