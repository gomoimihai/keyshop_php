import { motion } from 'motion/react'
import { backend, type Action } from './backend/backend.ts'
import { STRATEGY_CODE } from './code.ts'
import { CodeButton } from './CodeButton.tsx'
import { ACTIONS } from './Controls.tsx'
import { Glyph } from './Glyph.tsx'
import type { Scene } from './scene.ts'
import { STRATEGIES, type Strategy } from './strategies.ts'
import type { Purchases } from './usePurchases.ts'

/** "problem" is what goes wrong without the strategy, "answer" is what it does about it. */
const TEXTS: Record<Strategy, { name: string; hint: string; problem: string; answer: string; tryIt: Action }> = {
  request: {
    name: 'Idempotent request',
    hint: 'Two clicks, one order',
    problem: 'A buyer clicks twice, or the browser repeats a request, and pays for two orders.',
    answer: 'Both requests carry the same Idempotency-Key. The database stores it once, so both get the same order.',
    tryIt: 'sendTwice',
  },
  durable: {
    name: 'Durable workflow',
    hint: 'A crash loses nothing',
    problem: 'The process crashes in the middle of a purchase, and nobody knows what was already done.',
    answer: 'Temporal saves the result of every step. When a worker returns, the purchase goes on from there.',
    tryIt: 'crash',
  },
  key: {
    name: 'One key, one buyer',
    hint: 'Never sold twice',
    problem: 'Two buyers read the same free key at the same moment, and both get it.',
    answer: 'Postgres locks the key for one order. All others skip it and take the next one, or learn that it is sold out.',
    tryIt: 'compete',
  },
  payment: {
    name: 'Idempotent payment',
    hint: 'Never charged twice',
    problem: 'The card is charged, but the answer gets lost. Trying again would charge it twice.',
    answer: 'The order ID goes along with each attempt. The provider recognises it and repeats its first answer.',
    tryIt: 'chargedTimeout',
  },
  retry: {
    name: 'Retry with backoff',
    hint: 'Short failures heal',
    problem: 'A short network problem makes a purchase fail that would work a second later.',
    answer: 'The step is tried up to 5 times, and each wait is longer than the last.',
    tryIt: 'error',
  },
  breaker: {
    name: 'Circuit breaker',
    hint: 'Leaves a dead service alone',
    problem: 'The provider is down, and every purchase keeps sending it requests that only make it worse.',
    answer: 'After 3 failures in a row, no calls are made for 10 seconds. Then one test call decides.',
    tryIt: 'error',
  },
  saga: {
    name: 'Saga',
    hint: 'Undo across systems',
    problem: 'The payment fails after a key was reserved. No single transaction can undo work in several systems.',
    answer: 'Every step has an opposite step. After a failure, they run in reverse order.',
    tryIt: 'declined',
  },
  outbox: {
    name: 'Transactional outbox',
    hint: 'Change and message, together',
    problem: 'The order is saved, but the process dies before it tells the others about it.',
    answer: 'The change and its message are saved in one transaction. So neither can exist without the other.',
    tryIt: 'success',
  },
  readModel: {
    name: 'Read model (CQRS)',
    hint: 'A fast copy for reading',
    problem: 'Listing orders and games gets slow, because it reads the same tables that purchases lock and change.',
    answer: 'Messages update a separate copy for reading. It is a moment late, so buying never trusts it.',
    tryIt: 'success',
  },
}

interface Props {
  scene: Scene
  open: Strategy | null
  onOpen: (strategy: Strategy | null) => void
  purchases: Purchases
}

export function StrategyPanel({ scene, open, onOpen, purchases }: Props) {
  const used = STRATEGIES.filter((strategy) => scene.strategies[strategy] !== undefined).length

  return (
    <section className="grid content-start gap-3" aria-label="Strategies">
      <div className="flex items-baseline justify-between gap-4">
        <h2 className="heading">What keeps it safe</h2>
        {scene.current !== null && <p className="text-dim tabular-nums">{used} of 9 used so far</p>}
      </div>
      <ul className="grid grid-cols-2 gap-2 sm:grid-cols-3">
        {STRATEGIES.map((strategy) => (
          <li key={strategy} className="grid">
            <Card
              strategy={strategy}
              times={scene.strategies[strategy] ?? 0}
              isOpen={strategy === open}
              onClick={() => {
                onOpen(strategy === open ? null : strategy)
              }}
            />
          </li>
        ))}
      </ul>
      {open !== null && <Details key={open} strategy={open} purchases={purchases} />}
    </section>
  )
}

function Card(props: { strategy: Strategy; times: number; isOpen: boolean; onClick: () => void }) {
  const { name, hint } = TEXTS[props.strategy]
  const isUsed = props.times > 0

  return (
    <button
      aria-expanded={props.isOpen}
      onClick={props.onClick}
      className={`relative grid min-h-22 content-between gap-2 overflow-hidden rounded-lg p-3 text-left transition-colors hover:bg-lift
        ${isUsed ? 'bg-lift' : 'bg-raise'} ${props.isOpen ? 'ring-2 ring-dim ring-inset' : ''}`}
    >
      {isUsed && (
        // A new key starts the flash again, each time that an event shows the strategy at work.
        <motion.span
          key={props.times}
          aria-hidden
          className="absolute inset-0 bg-go"
          initial={{ opacity: 0.45 }}
          animate={{ opacity: 0 }}
          transition={{ duration: 1.2 }}
        />
      )}
      <span className="relative flex items-center justify-between">
        <motion.span
          key={props.times}
          className={isUsed ? 'text-go' : 'text-dim'}
          initial={isUsed ? { scale: 1.5 } : false}
          animate={{ scale: 1 }}
          transition={{ type: 'spring', stiffness: 380, damping: 13 }}
        >
          <Glyph name={props.strategy} />
        </motion.span>
        {isUsed && (
          <span className="text-[13px] font-semibold text-go">✓ Used{props.times > 1 ? ` ${props.times}×` : ''}</span>
        )}
      </span>
      <span className="relative grid">
        <span className="leading-tight font-semibold">{name}</span>
        <span className="text-[13px] text-dim">{hint}</span>
      </span>
    </button>
  )
}

function Details({ strategy, purchases }: { strategy: Strategy; purchases: Purchases }) {
  const { problem, answer, tryIt } = TEXTS[strategy]

  return (
    <motion.div
      className="grid gap-4 rounded-lg bg-raise p-4"
      data-testid="strategy"
      initial={{ opacity: 0, y: -8 }}
      animate={{ opacity: 1, y: 0 }}
      transition={{ duration: 0.25 }}
    >
      <dl className="grid gap-x-6 gap-y-3 sm:grid-cols-2">
        <div>
          <dt className="font-semibold text-fail">Without it</dt>
          <dd>{problem}</dd>
        </div>
        <div>
          <dt className="font-semibold text-go">With it</dt>
          <dd>{answer}</dd>
        </div>
      </dl>
      <div className="flex flex-wrap items-center gap-2">
        {purchases.actions.includes(tryIt) && (
          <button
            className="button bg-go! text-ground"
            disabled={purchases.isBusy}
            onClick={() => {
              purchases.start(tryIt)
            }}
          >
            Try it: {ACTIONS[tryIt].name}
          </button>
        )}
        {tryIt === 'crash' && !backend.isRecorded && (
          <p className="text-dim">
            Run <code className="font-mono text-[13px] text-ink">docker compose stop worker</code>, start a purchase, then{' '}
            <code className="font-mono text-[13px] text-ink">docker compose start worker</code>
          </p>
        )}
        <CodeButton code={STRATEGY_CODE[strategy]} />
      </div>
    </motion.div>
  )
}
