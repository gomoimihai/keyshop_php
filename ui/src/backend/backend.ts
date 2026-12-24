import type { ProcessEvent } from '../events.ts'
import { liveBackend } from './live.ts'
import { recordedBackend } from './recorded.ts'

export type Scenario = 'success' | 'declined' | 'error' | 'slow' | 'chargedTimeout'
export type Action = Scenario | 'sendTwice' | 'compete' | 'crash'

/** Everything that the page needs from the outside. */
export interface Backend {
  isRecorded: boolean
  /** Calls "onOpen" after each new connection, and returns a function that ends it. */
  listen: (onEvent: (event: ProcessEvent) => void, onOpen: () => void, onError: () => void) => () => void
  loadOrderEvents: (orderId: string) => Promise<ProcessEvent[]>
  loadSystemEvents: () => Promise<ProcessEvent[]>
  /** What can be tried. Empty when the backend has its demo controls switched off. */
  loadActions: () => Promise<Action[]>
  /** Buys, and returns the order ID that each request got. No action means a plain purchase. */
  start: (action?: Action) => Promise<string[]>
}

// Decided during the build, so each version contains only its own backend.
export const backend: Backend = import.meta.env.MODE === 'offline' ? recordedBackend : liveBackend
