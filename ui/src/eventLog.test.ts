import { describe, expect, it } from 'vitest'
import { addEvents, emptyLog, ordersWithGaps } from './eventLog.ts'
import { event } from './testEvents.ts'

const first = event(1, 'workflow.started')
const second = event(2, 'step.started', { step: 'createOrder' })
const third = event(3, 'step.succeeded', { step: 'createOrder' })

describe('event log', () => {
  it('drops an event that it has already', () => {
    const log = addEvents(emptyLog, [first, second, first, second])

    expect(log.ready).toEqual([first, second])
  })

  it('holds an early event back until the missing ones are there', () => {
    const early = addEvents(emptyLog, [first, third])
    expect(early.ready).toEqual([first])
    expect(ordersWithGaps(early)).toEqual(['order-1'])

    const complete = addEvents(early, [second])
    expect(complete.ready).toEqual([first, second, third])
    expect(ordersWithGaps(complete)).toEqual([])
  })

  it('gives the same result for every order of arrival', () => {
    const events = [first, second, third]
    const orders = [[0, 1, 2], [0, 2, 1], [1, 0, 2], [1, 2, 0], [2, 0, 1], [2, 1, 0]]

    for (const order of orders) {
      const arrived = order.map((i) => events[i]).filter((e) => e !== undefined)
      expect(addEvents(emptyLog, arrived).ready).toEqual(events)
    }
  })

  it('merges a history that overlaps with live events', () => {
    const live = addEvents(emptyLog, [third])

    expect(addEvents(live, [first, second, third]).ready).toEqual([first, second, third])
  })

  it('keeps orders apart', () => {
    const other = event(1, 'workflow.started', { orderId: 'order-2' })

    expect(addEvents(emptyLog, [second, other]).ready).toEqual([other])
  })

  it('accepts gaps for the breaker, but never goes back to an older state', () => {
    const open = event(8, 'breaker.changed', { orderId: null, status: 'open' })
    const older = event(7, 'breaker.changed', { orderId: null, status: 'closed' })

    expect(addEvents(emptyLog, [open, older]).ready).toEqual([open])
  })
})
