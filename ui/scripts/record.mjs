/*
 * Buys on the running stack and writes what really happened to src/backend/recordings.json, for
 * the offline version. Run it again after a change to the events: npm run record
 *
 * Order IDs are replaced by numbers: whoever knows one can read its key.
 */
import { execFileSync } from 'node:child_process'
import { writeFileSync } from 'node:fs'

const UI = `http://localhost:${process.env.UI_PORT ?? '5173'}`
const listeners = new Set()
const compose = (...args) => execFileSync('docker', ['compose', ...args], { cwd: new URL('../..', import.meta.url), stdio: 'pipe' })
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms))
const scenario = (name) => call('PUT', `/dev/scenario/${name}`)

async function call(method, path, body, key) {
  const response = await fetch(`${UI}/api${path}`, {
    method,
    headers: body && { 'Content-Type': 'application/json', 'Idempotency-Key': key },
    body: body && JSON.stringify(body),
  })
  if (!response.ok) {
    throw new Error(`${method} ${path}: ${response.status}`)
  }
  return response.json()
}

async function listen() {
  const response = await fetch(`${UI}/.well-known/mercure?match=process-events`)
  let text = ''
  for await (const chunk of response.body.pipeThrough(new TextDecoderStream())) {
    text += chunk
    const messages = text.split('\n\n')
    text = messages.pop()
    for (const message of messages) {
      const data = message.split('\n').filter((line) => line.startsWith('data:')).map((line) => line.slice(5)).join('')
      if (data !== '') {
        listeners.forEach((listener) => listener(JSON.parse(data)))
      }
    }
  }
}

/** @param during reacts to events while the purchase runs, for example by stopping the worker */
async function record(name, { rates = name, orders = 1, requests = 1, gameFrom = '/dev/restock', during = () => undefined }) {
  await scenario(rates)
  const { gameId } = await call('POST', gameFrom)
  const events = []
  const collect = (event) => {
    events.push(event)
    during(event, events)
  }
  listeners.add(collect)

  const startedAt = Date.now()
  const ids = await Promise.all(
    Array.from({ length: orders * requests }, async (_, i) => {
      const key = `record-${startedAt}-${Math.floor(i / requests)}`
      return (await call('POST', '/orders', { gameId, buyerEmail: 'demo@example.com' }, key)).orderId
    }),
  )
  const orderIds = [...new Set(ids)]
  const isDone = (id) => events.some((event) => event.orderId === id && /workflow\.(completed|failed)/.test(event.type))
  for (let waited = 0; !orderIds.every(isDone); waited += 100) {
    if (waited > 90_000) {
      throw new Error(`${name} did not finish.`)
    }
    await sleep(100)
  }
  await sleep(1500) // The last change of the read model, and the breaker.
  listeners.delete(collect)

  const recorded = events
    .filter((event) => event.orderId === null || orderIds.includes(event.orderId))
    .map(({ id: _, orderId, occurredAt, nextAttemptAt, ...event }) => ({
      at: Date.parse(occurredAt) - startedAt,
      order: orderId === null ? null : orderIds.indexOf(orderId),
      ...event,
      nextAttemptIn: nextAttemptAt === null ? null : Date.parse(nextAttemptAt) - Date.parse(occurredAt),
    }))
  console.log(`${name}: ${recorded.length} events, ${((recorded.at(-1).at ?? 0) / 1000).toFixed(1)} s`)

  return { requests: ids.map((id) => orderIds.indexOf(id)), events: recorded }
}

const once = (condition, action) => {
  let isUsed = false
  return (event, events) => {
    if (!isUsed && condition(event, events)) {
      isUsed = true
      action()
    }
  }
}

listen().catch((error) => {
  console.error(error)
  process.exit(1)
})
await sleep(500)

const recordings = {
  success: await record('success', {}),
  declined: await record('declined', {}),
  slow: await record('slow', {}),
  chargedTimeout: await record('chargedTimeout', {}),
  sendTwice: await record('sendTwice', { rates: 'success', requests: 2 }),
  compete: await record('compete', { rates: 'success', orders: 10, gameFrom: '/dev/last-key' }),
  // A real crash in the middle of the charge, not a polite stop.
  crash: await record('crash', {
    rates: 'slow',
    during: once(
      (event) => event.type === 'step.started' && event.step === 'charge',
      () => {
        compose('kill', 'worker')
        setTimeout(() => compose('start', 'worker'), 4000)
      },
    ),
  }),
  // The refund repeats until the provider is back, which happens after its second failure.
  error: await record('error', {
    during: once(
      (event, events) => event.step === 'refund' && events.filter((e) => e.step === 'refund' && e.type === 'step.retrying').length === 2,
      () => void scenario('success'),
    ),
  }),
}
await scenario('success')

// One line per event, so that a new recording gives a readable diff.
const json = Object.entries(recordings).map(([name, { requests, events }]) =>
  `  ${JSON.stringify(name)}: {\n    "requests": ${JSON.stringify(requests)},\n    "events": [\n${events.map((e) => `      ${JSON.stringify(e)}`).join(',\n')}\n    ]\n  }`,
)
writeFileSync(new URL('../src/backend/recordings.json', import.meta.url), `{\n${json.join(',\n')}\n}\n`)
process.exit(0)
