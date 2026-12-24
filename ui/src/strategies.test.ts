import { describe, expect, it } from 'vitest'
import type { ProcessEvent } from './events.ts'
import { applyEvent, emptyScene } from './scene.ts'
import { event } from './testEvents.ts'

const used = (events: ProcessEvent[]) => Object.keys(events.reduce(applyEvent, emptyScene).strategies).sort()
const charge = { step: 'charge', attempt: 1, maxAttempts: 5 }
const system = (type: ProcessEvent['type'], status: string) => event(1, type, { orderId: null, status })

describe('strategies', () => {
  it.each([
    ['request', event(1, 'request.repeated')],
    ['key', event(1, 'key.locked')],
    ['key', event(1, 'step.failed', { step: 'reserveKey', status: 'out_of_stock' })],
    ['payment', event(1, 'charge.recognised')],
    ['retry', event(1, 'step.retrying', { ...charge, status: 'provider_unavailable' })],
    ['saga', event(1, 'compensation.started', { step: 'refund' })],
    ['outbox', event(1, 'outbox.delivered')],
    ['readModel', event(1, 'read_model.updated', { status: 'pending' })],
  ])('shows "%s" on its own event only', (strategy, proof) => {
    expect(used([proof])).toEqual([strategy])
  })

  it('shows none for steps that simply work', () => {
    expect(used([event(1, 'request.accepted'), event(2, 'step.started', charge), event(3, 'step.succeeded', charge)])).toEqual([])
  })

  it('counts the breaker only while the purchase runs', () => {
    expect(used([system('breaker.changed', 'open'), event(1, 'request.accepted')])).toEqual([])
    expect(used([event(1, 'request.accepted'), system('breaker.changed', 'open')])).toEqual(['breaker'])
    expect(used([event(1, 'request.accepted'), event(2, 'workflow.completed'), system('breaker.changed', 'closed')])).toEqual([])
  })

  it('shows a durable workflow once the purchase goes on after the worker was gone', () => {
    const lost = [event(1, 'step.started', charge), system('worker.changed', 'offline'), system('worker.changed', 'online')]
    expect(used(lost)).toEqual([])
    expect(used([...lost, event(2, 'step.started', { ...charge, attempt: 2 })])).toEqual(['durable'])
  })

  it('shows a durable workflow for a purchase that was accepted without any worker', () => {
    const events = [system('worker.changed', 'offline'), event(1, 'request.accepted'), system('worker.changed', 'online')]
    expect(used([...events, event(2, 'step.started', { step: 'createOrder' })])).toEqual(['durable'])
  })

  it('ignores a worker that was gone before the purchase', () => {
    const events = [system('worker.changed', 'offline'), system('worker.changed', 'online'), event(1, 'request.accepted')]
    expect(used([...events, event(2, 'step.started', { step: 'createOrder' })])).toEqual([])
  })
})
