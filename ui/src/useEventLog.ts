import { useCallback, useEffect, useReducer, useState } from 'react'
import { backend } from './backend/backend.ts'
import { addEvents, emptyLog, ordersWithGaps, type EventLog } from './eventLog.ts'
import type { ProcessEvent } from './events.ts'

const isFinished = (event: ProcessEvent) => event.type === 'workflow.completed' || event.type === 'workflow.failed'

/**
 * Listens first and loads the history second. The other way round, events that happen between
 * the two would be lost. The log sorts out what arrives twice.
 */
export function useEventLog(watchedOrders: readonly string[]): { log: EventLog; isLive: boolean } {
  const [log, add] = useReducer(addEvents, emptyLog)
  const [connections, setConnections] = useState(0)
  const [isLive, setIsLive] = useState(false)

  const load = useCallback((source: Promise<ProcessEvent[]>) => {
    // Without an answer, the page still shows live events, and the next attempt may work.
    source.then(add, () => undefined)
  }, [])

  useEffect(
    () =>
      backend.listen(
        (event) => {
          add([event])
        },
        () => {
          setIsLive(true)
          setConnections((n) => n + 1)
        },
        () => {
          setIsLive(false)
        },
      ),
    [],
  )

  // Events may have been missed while there was no connection.
  useEffect(() => {
    load(backend.loadSystemEvents())
  }, [connections, load])

  const finished = new Set(log.ready.filter(isFinished).map((event) => event.orderId))
  const unfinished = watchedOrders.filter((orderId) => !finished.has(orderId)).join()
  useEffect(() => {
    if (unfinished === '') {
      return
    }
    const loadAll = () => {
      unfinished.split(',').forEach((orderId) => {
        load(backend.loadOrderEvents(orderId))
      })
    }
    loadAll()
    // A safety net for purchases that went quiet: the last event may be the one that got lost.
    const timer = setInterval(loadAll, 5000)

    return () => {
      clearInterval(timer)
    }
  }, [unfinished, connections, load])

  // Most gaps close by themselves within milliseconds, so wait a moment before loading.
  const gaps = ordersWithGaps(log).join()
  useEffect(() => {
    if (gaps === '') {
      return
    }
    const timer = setTimeout(() => {
      gaps.split(',').forEach((orderId) => {
        load(backend.loadOrderEvents(orderId))
      })
    }, 300)

    return () => {
      clearTimeout(timer)
    }
  }, [gaps, load])

  return { log, isLive }
}
