import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { addEvents, emptyLog, ordersWithGaps } from '../eventLog.ts'
import type { ProcessEvent } from '../events.ts'
import { applyEvent, emptyScene } from '../scene.ts'
import type { Action } from './backend.ts'
import { recordedBackend, recordings, replay } from './recorded.ts'

/** Shows a recording the way the page does, for one of its buyers. */
function show(action: Action, buyer = 0) {
  const { orderIds, events } = replay(recordings[action], 0)
  const log = addEvents(emptyLog, events)
  const own = log.ready.filter((event) => event.orderId === null || event.orderId === orderIds[buyer])

  return { scene: own.reduce(applyEvent, emptyScene), hasGaps: ordersWithGaps(log).length > 0 }
}

describe('recordings', () => {
  it.each([
    ['success', 'completed', ['key', 'outbox', 'readModel']],
    ['declined', 'cancelled', ['saga']],
    ['error', 'cancelled', ['retry', 'breaker', 'saga']],
    ['slow', 'completed', ['key']],
    ['chargedTimeout', 'completed', ['retry', 'payment']],
    ['sendTwice', 'completed', ['request']],
    ['crash', 'completed', ['durable', 'payment']],
  ] as const)('"%s" ends as %s and shows its strategies', (action, outcome, strategies) => {
    const { scene, hasGaps } = show(action)

    expect(hasGaps).toBe(false)
    expect(scene).toMatchObject({ outcome, breaker: 'closed', isWorkerOnline: true })
    expect(Object.keys(scene.strategies)).toEqual(expect.arrayContaining([...strategies]))
  })

  it('has one winner among ten buyers', () => {
    const outcomes = recordings.compete.requests.map((_, buyer) => show('compete', buyer).scene.outcome)

    expect(outcomes.filter((outcome) => outcome === 'completed')).toHaveLength(1)
    expect(outcomes.filter((outcome) => outcome === 'cancelled')).toHaveLength(9)
  })

  it('contains no real order ID', () => {
    expect(JSON.stringify(recordings)).not.toMatch(/[0-9a-f]{8}-[0-9a-f]{4}/)
  })
})

describe('recorded backend', () => {
  beforeEach(() => {
    vi.useFakeTimers()
  })
  afterEach(() => {
    vi.useRealTimers()
  })

  it('sends each event when it is due, and ends a purchase when the next one starts', async () => {
    const events: ProcessEvent[] = []
    recordedBackend.listen(
      (event) => events.push(event),
      () => undefined,
      () => undefined,
    )

    const [crashed] = await recordedBackend.start('crash')
    vi.advanceTimersByTime(1000)
    expect(events.at(-1)).toMatchObject({ type: 'worker.changed', status: 'offline' })

    await recordedBackend.start('declined')
    const last = events.filter((event) => event.orderId === crashed || event.orderId === null)
    expect(last.map((event) => event.type)).toContain('workflow.completed')

    vi.advanceTimersByTime(5000)
    expect(events.map((event) => event.type)).toContain('workflow.failed')
    expect(ordersWithGaps(addEvents(emptyLog, events))).toEqual([])
  })
})
