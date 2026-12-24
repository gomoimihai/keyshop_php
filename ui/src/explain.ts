import { isStep, isUndo, type Step } from './events.ts'
import { reason, type Scene } from './scene.ts'

export const STEP_NAMES: Record<Step, string> = {
  createOrder: 'Create order',
  reserveKey: 'Reserve key',
  charge: 'Charge card',
  completeOrder: 'Deliver key',
  refund: 'Refund',
  releaseKey: 'Release key',
  cancelOrder: 'Cancel order',
}

const RUNNING: Record<Step, string> = {
  createOrder: 'The order is saved before anything else happens.',
  reserveKey: 'One key is set aside, so that nobody else can buy it.',
  charge: 'The payment provider is asked to charge the card.',
  completeOrder: 'The buyer has paid. From here there is no way back, so this step repeats until it works.',
  refund: 'First, the money goes back. This is safe even if the card was never charged.',
  releaseKey: 'Now the reserved key goes back on sale.',
  cancelOrder: 'Last, the order is marked as cancelled.',
}

/** One plain sentence about the current moment. */
export function explain(scene: Scene): string {
  const { current, outcome, isWorkerOnline } = scene

  if (!isWorkerOnline && outcome === null) {
    return current === null
      ? 'The worker is stopped. A new purchase is accepted, and waits until a worker starts.'
      : current.type === 'request.accepted'
        ? 'The worker is stopped, but Temporal has saved the purchase. It starts when a worker returns.'
        : 'The worker is stopped. Temporal remembers every finished step, so the purchase continues when a worker returns.'
  }
  if (outcome === 'completed') {
    return 'Done: the buyer has the key, and paid exactly once.'
  }
  if (outcome === 'cancelled') {
    return 'Everything is undone, in reverse order: no charge, the key is back in stock, and the order is cancelled.'
  }
  if (current === null) {
    return 'Start a purchase, and follow every step of it.'
  }
  if (!isStep(current.step)) {
    return 'Temporal has accepted the purchase and will see it through to the end.'
  }

  const step = current.step
  switch (current.type) {
    case 'step.failed':
      return `${reason(current.status)}. Trying again cannot help any more, so everything so far is undone in reverse order.`
    case 'step.retrying':
      if (isUndo(step)) {
        return 'The provider is down, so nobody knows if the refund arrived. It is repeated until it works, for as long as that takes.'
      }
      return current.status === 'circuit_open'
        ? 'The circuit breaker is open: too many calls failed. The purchase waits instead of calling a provider that is down.'
        : 'No usable answer, so nobody knows if this step happened. The same request is sent again, which is safe to repeat.'
    default:
      return RUNNING[step]
  }
}
