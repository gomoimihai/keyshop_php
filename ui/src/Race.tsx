import { motion } from 'motion/react'
import { useMemo } from 'react'
import { FORWARD, isStep, isUndo, type ProcessEvent } from './events.ts'
import { STEP_NAMES } from './explain.ts'
import type { Scene } from './scene.ts'
import { usePlayback } from './usePlayback.ts'

interface Props {
  orderIds: readonly string[]
  events: readonly ProcessEvent[]
  selected: string | null
  speed: number
  onSelect: (orderId: string) => void
}

/** All buyers of the last key at once. Each lane plays the events of its own order. */
export function Race({ orderIds, events, selected, speed, onSelect }: Props) {
  return (
    <section className="page grid gap-2 pb-4" aria-label="The race for the last key. Choose a buyer to follow.">
      <ol className="grid grid-cols-2 gap-2 sm:grid-cols-5 xl:grid-cols-10" data-testid="race">
        {orderIds.map((orderId, i) => (
          <li key={orderId} className="grid">
            <Lane
              name={`Buyer ${i + 1}`}
              orderId={orderId}
              events={events}
              speed={speed}
              isSelected={orderId === selected}
              onSelect={onSelect}
            />
          </li>
        ))}
      </ol>
    </section>
  )
}

const DOTS = { running: 'bg-go/50', done: 'bg-go', waiting: 'bg-retry', failed: 'bg-fail' }

function Lane(props: {
  name: string
  orderId: string
  events: readonly ProcessEvent[]
  speed: number
  isSelected: boolean
  onSelect: (orderId: string) => void
}) {
  const { orderId, events } = props
  const own = useMemo(() => events.filter((event) => event.orderId === orderId), [events, orderId])
  const scene = usePlayback(own, props.speed, false)

  return (
    <button
      aria-pressed={props.isSelected}
      onClick={() => {
        props.onSelect(orderId)
      }}
      className={`relative grid gap-1.5 rounded-lg p-2.5 text-left text-[13px] transition-colors hover:bg-lift
        ${props.isSelected ? 'bg-lift ring-1 ring-dim ring-inset' : 'bg-raise'}`}
    >
      {scene.outcome === 'completed' && (
        <motion.span
          aria-hidden
          className="absolute inset-0 rounded-lg bg-go"
          initial={{ opacity: 0.7, scale: 1 }}
          animate={{ opacity: 0, scale: 1.12 }}
          transition={{ duration: 1 }}
        />
      )}
      <span className="font-semibold">{props.name}</span>
      <span className="flex gap-1" aria-hidden>
        {FORWARD.map((step) => {
          const state = scene.steps[step]
          return (
            <span key={step} className="h-1.5 flex-1 overflow-hidden rounded-full bg-line">
              <motion.span
                className={`block h-full origin-left rounded-full ${state === undefined ? '' : DOTS[state]}`}
                initial={false}
                animate={{ scaleX: state === undefined ? 0 : 1 }}
                transition={{ duration: 0.4, ease: 'easeOut' }}
              />
            </span>
          )
        })}
      </span>
      <span className={scene.outcome === 'completed' ? 'font-semibold text-go' : scene.outcome === 'cancelled' ? 'text-undo' : 'text-dim'}>
        {resultOf(scene)}
      </span>
    </button>
  )
}

function resultOf({ outcome, steps, current }: Scene): string {
  if (outcome === 'completed') {
    return '✓ Got the key'
  }
  if (outcome === 'cancelled') {
    return steps.reserveKey === 'failed' ? '↩ Sold out' : '↩ Cancelled'
  }

  const step = current?.step ?? null
  if (!isStep(step)) {
    return 'Waiting'
  }

  return isUndo(step) ? `Undo: ${STEP_NAMES[step].toLowerCase()}` : STEP_NAMES[step]
}
