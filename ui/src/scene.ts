import { isStep, isUndo, type ProcessEvent, type Step } from './events.ts'
import { strategiesShownBy, type Strategy } from './strategies.ts'

/** Where the token can be. "breaker" is the place in front of the payment provider. */
export type Stop = 'buyer' | 'temporal' | 'breaker' | Step
export type Kind = 'go' | 'retry' | 'fail' | 'undo'
export type StepState = 'running' | 'waiting' | 'done' | 'failed'

export interface Row {
  key: string
  step: Step | 'breaker' | 'readModel' | 'request' | 'provider'
  kind: Kind | 'info'
  note: string
  durationMs: number | null
  /** In milliseconds, by the clock of the backend. */
  startedAt: number
}

/** Everything that the page shows about one purchase. Computed from events and nothing else. */
export interface Scene {
  /** "from" is where it was before, so that a view can choose its way. */
  token: { at: Stop; kind: Kind; from: Stop }
  steps: Partial<Record<Step, StepState>>
  current: ProcessEvent | null
  outcome: 'completed' | 'cancelled' | null
  breaker: string
  isWorkerOnline: boolean
  /** The worker was gone during this purchase, and no step has started since. */
  hasLostWorker: boolean
  readModel: string | null
  rows: Row[]
  /** How often each strategy was at work in this purchase. */
  strategies: Partial<Record<Strategy, number>>
}

export const emptyScene: Scene = {
  token: { at: 'buyer', kind: 'go', from: 'buyer' },
  steps: {},
  current: null,
  outcome: null,
  breaker: 'closed',
  isWorkerOnline: true,
  hasLostWorker: false,
  readModel: null,
  rows: [],
  strategies: {},
}

const REASONS: Record<string, string> = {
  card_declined: 'Card declined',
  out_of_stock: 'Sold out',
  payment_rejected: 'Payment rejected',
  provider_unavailable: 'No answer',
  circuit_open: 'Breaker is open',
}

export const reason = (status: string | null): string => REASONS[status ?? ''] ?? 'Error'

const BREAKER_KINDS: Record<string, Kind> = { closed: 'go', half_open: 'retry', open: 'fail' }

export function applyEvent(scene: Scene, event: ProcessEvent): Scene {
  const next = change(scene, event)
  const token = next.token.at === scene.token.at ? next.token : { ...next.token, from: scene.token.at }
  const strategies = { ...scene.strategies }
  for (const strategy of strategiesShownBy(event, scene)) {
    strategies[strategy] = (strategies[strategy] ?? 0) + 1
  }

  return { ...next, token, strategies }
}

function change(scene: Scene, event: ProcessEvent): Scene {
  const { from } = scene.token

  switch (event.type) {
    case 'breaker.changed':
      return {
        ...scene,
        breaker: event.status ?? 'closed',
        rows: isRunning(scene)
          ? [...scene.rows, row(event, 'breaker', BREAKER_KINDS[event.status ?? 'closed'] ?? 'go', breakerNote(event.status))]
          : scene.rows,
      }
    case 'worker.changed':
      return {
        ...scene,
        isWorkerOnline: event.status === 'online',
        hasLostWorker: scene.hasLostWorker || (event.status !== 'online' && isRunning(scene)),
      }
    case 'read_model.updated':
      return {
        ...scene,
        readModel: event.status,
        rows: [...scene.rows, row(event, 'readModel', 'info', `Now shows "${event.status ?? ''}"`)],
      }
    case 'request.repeated':
      return { ...scene, rows: [...scene.rows, row(event, 'request', 'info', 'Repeat recognised')] }
    case 'charge.recognised':
      return { ...scene, rows: [...scene.rows, row(event, 'provider', 'info', 'Already charged')] }
    case 'request.accepted':
      // A fast worker may start before this is reported.
      return scene.current === null
        ? { ...scene, current: event, token: { at: 'temporal', kind: 'go', from }, hasLostWorker: !scene.isWorkerOnline }
        : scene
    case 'workflow.started':
      return { ...scene, current: event, token: { at: 'temporal', kind: 'go', from } }
    case 'workflow.completed':
      return { ...scene, current: event, outcome: 'completed' }
    case 'workflow.failed':
      return { ...scene, current: event, outcome: 'cancelled' }
    default:
      return isStep(event.step) ? applyStep(scene, event, event.step) : scene
  }
}

function applyStep(scene: Scene, event: ProcessEvent, step: Step): Scene {
  const next = { ...scene, current: event }
  const direction = isUndo(step) ? 'undo' : 'go'
  const { from } = scene.token

  switch (event.type) {
    case 'step.started':
    case 'compensation.started':
      return {
        ...next,
        hasLostWorker: false,
        token: { at: step === 'charge' && scene.breaker === 'open' ? 'breaker' : step, kind: direction, from },
        steps: { ...scene.steps, [step]: 'running' },
        // An attempt without an end means that the worker died during it.
        rows: [
          ...scene.rows.map((r) => (r.step === step && r.note === 'Running' ? { ...r, kind: 'fail' as const, note: 'Interrupted' } : r)),
          row(event, step, direction, 'Running'),
        ],
      }
    case 'step.succeeded':
    case 'compensation.succeeded':
      return {
        ...next,
        token: { at: step, kind: direction, from },
        steps: { ...scene.steps, [step]: 'done' },
        rows: finish(scene.rows, event, step, direction, isUndo(step) ? 'Undone' : 'Done'),
      }
    case 'step.retrying':
      return {
        ...next,
        token: { at: step === 'charge' ? 'breaker' : step, kind: 'retry', from },
        steps: { ...scene.steps, [step]: 'waiting' },
        rows: finish(scene.rows, event, step, 'retry', reason(event.status)),
      }
    case 'step.failed':
      return {
        ...next,
        token: { at: step, kind: 'fail', from },
        steps: { ...scene.steps, [step]: 'failed' },
        rows: finish(scene.rows, event, step, 'fail', reason(event.status)),
      }
    default:
      return scene
  }
}

const isRunning = (scene: Scene): boolean => scene.current !== null && scene.outcome === null

const breakerNote = (status: string | null): string =>
  ({ open: 'Opened', half_open: 'Lets one test call through', closed: 'Closed again' })[status ?? ''] ?? ''

const row = (event: ProcessEvent, step: Row['step'], kind: Row['kind'], note: string): Row => ({
  key: event.id,
  step,
  kind,
  note,
  durationMs: event.durationMs,
  startedAt: Date.parse(event.occurredAt),
})

function finish(rows: Row[], event: ProcessEvent, step: Step, kind: Kind, note: string): Row[] {
  return rows.map((r) => (r.step === step && r.note === 'Running' ? { ...r, kind, note, durationMs: event.durationMs } : r))
}
