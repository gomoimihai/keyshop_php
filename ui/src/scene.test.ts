import { describe, expect, it } from 'vitest'
import type { ProcessEvent } from './events.ts'
import { explain } from './explain.ts'
import { applyEvent, emptyScene } from './scene.ts'
import { event } from './testEvents.ts'

const play = (events: ProcessEvent[]) => events.reduce(applyEvent, emptyScene)
const charge = { step: 'charge', attempt: 1, maxAttempts: 5 }

describe('scene', () => {
  it('shows a success', () => {
    const scene = play([
      event(1, 'workflow.started'),
      event(2, 'step.started', { step: 'completeOrder' }),
      event(3, 'step.succeeded', { step: 'completeOrder', durationMs: 38 }),
      event(4, 'workflow.completed'),
    ])

    expect(scene.outcome).toBe('completed')
    expect(scene.steps.completeOrder).toBe('done')
    expect(scene.rows).toMatchObject([{ note: 'Done', durationMs: 38 }])
  })

  it('moves the token to the undo track when a step fails for good', () => {
    const failed = play([
      event(1, 'step.started', charge),
      event(2, 'step.failed', { ...charge, status: 'card_declined' }),
    ])
    expect(failed.token).toMatchObject({ at: 'charge', kind: 'fail' })
    expect(explain(failed)).toContain('Card declined')

    const undoing = applyEvent(failed, event(3, 'compensation.started', { step: 'refund' }))
    expect(undoing.token).toMatchObject({ at: 'refund', kind: 'undo' })
    expect(undoing.steps.charge).toBe('failed')
  })

  it('sends the token back in front of the breaker while a payment waits for its next attempt', () => {
    const scene = play([
      event(1, 'step.started', charge),
      event(2, 'step.retrying', { ...charge, status: 'provider_unavailable' }),
    ])

    expect(scene.token).toMatchObject({ at: 'breaker', kind: 'retry' })
  })

  it('shows a test call through the breaker as a retry, not as a failure', () => {
    const changes = ['open', 'half_open', 'closed'].map((status, i) => event(i + 1, 'breaker.changed', { orderId: null, status }))
    const scene = play([event(1, 'step.started', charge), ...changes])

    expect(scene.rows.slice(1).map((row) => row.kind)).toEqual(['fail', 'retry', 'go'])
  })

  it('stops the token at an open breaker', () => {
    const scene = play([
      event(1, 'workflow.started'),
      event(5, 'breaker.changed', { orderId: null, status: 'open' }),
      event(2, 'step.started', charge),
    ])

    expect(scene.token.at).toBe('breaker')
  })

  it('shows an attempt without an end as interrupted once the next one starts', () => {
    const scene = play([
      event(1, 'step.started', charge),
      event(2, 'step.started', { ...charge, attempt: 2 }),
    ])

    expect(scene.rows.map((row) => row.note)).toEqual(['Interrupted', 'Running'])
  })

  it('says that nothing is lost while the worker is offline', () => {
    const scene = play([event(1, 'workflow.started'), event(1, 'worker.changed', { orderId: null, status: 'offline' })])

    expect(explain(scene)).toContain('Temporal remembers')
  })
})
