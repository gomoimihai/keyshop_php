import type { ProcessEvent } from '../events.ts'
import type { Action, Backend } from './backend.ts'

const ACTIONS: Action[] = ['success', 'declined', 'error', 'slow', 'chargedTimeout', 'sendTwice', 'compete']

/** Talks to the PHP API, and gets live events from Mercure. */
export const liveBackend: Backend = {
  isRecorded: false,

  listen(onEvent, onOpen, onError) {
    // The browser reconnects by itself, and calls "onopen" each time.
    const source = new EventSource('/.well-known/mercure?match=process-events')
    source.onopen = onOpen
    source.onerror = onError
    source.onmessage = (message: MessageEvent<string>) => {
      onEvent(JSON.parse(message.data) as ProcessEvent)
    }

    return () => {
      source.close()
    }
  },

  loadOrderEvents: (orderId) => request('GET', `/orders/${orderId}/events`),
  loadSystemEvents: () => request('GET', '/system/events'),

  // The backend only has this route with DEMO_CONTROLS_ENABLED=1.
  loadActions: async () => ((await fetch('/api/dev/scenario')).ok ? ACTIONS : []),

  async start(action) {
    if (action !== undefined) {
      await request('PUT', `/dev/scenario/${action === 'sendTwice' || action === 'compete' ? 'success' : action}`)
    }
    if (action === 'compete') {
      const { gameId } = await request<{ gameId: string }>('POST', '/dev/last-key')
      return Promise.all(Array.from({ length: 10 }, () => placeOrder(gameId, newKey())))
    }

    const [gameId, key] = [await findGame(action !== undefined), newKey()]

    return Promise.all(Array.from({ length: action === 'sendTwice' ? 2 : 1 }, () => placeOrder(gameId, key)))
  },
}

async function findGame(canRestock: boolean): Promise<string> {
  const { games } = await request<{ games: { id: string; availableStock: number }[] }>('GET', '/games')
  const game = games.toSorted((a, b) => b.availableStock - a.availableStock)[0]

  if (game !== undefined && game.availableStock > 0) {
    return game.id
  }
  if (!canRestock) {
    throw new Error('All games are sold out.')
  }

  return (await request<{ gameId: string }>('POST', '/dev/restock')).gameId
}

async function placeOrder(gameId: string, idempotencyKey: string): Promise<string> {
  const order = await request<{ orderId: string }>('POST', '/orders', {
    headers: { 'Content-Type': 'application/json', 'Idempotency-Key': idempotencyKey },
    body: JSON.stringify({ gameId, buyerEmail: 'demo@example.com' }),
  })

  return order.orderId
}

// Not randomUUID(): browsers only offer it on HTTPS and localhost.
const newKey = () => Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) => byte.toString(16).padStart(2, '0')).join('')

async function request<T>(method: string, path: string, init: RequestInit = {}): Promise<T> {
  const response = await fetch(`/api${path}`, { ...init, method })
  if (!response.ok) {
    throw new Error(response.status === 503 ? 'Temporal cannot be reached, so nothing was bought. Try again.' : `The API answered with ${response.status}.`)
  }

  return (await response.json()) as T
}
