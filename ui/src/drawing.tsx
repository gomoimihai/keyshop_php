import { AnimatePresence, motion } from 'motion/react'
import { useEffect, useState, type ReactNode } from 'react'
import { isStep, isUndo, type ProcessEvent, type Step } from './events.ts'
import { STEP_NAMES } from './explain.ts'
import { angle, distance, line, type Point } from './geometry.ts'
import type { Kind, Scene } from './scene.ts'
import { MOVE_SECONDS } from './usePlayback.ts'

export type Station = 'buyer' | 'api' | 'temporal' | 'orders' | 'inventory' | 'payment' | 'delivery' | 'read'

export const STATION_NAMES: Record<Station, string> = {
  buyer: 'Buyer',
  api: 'API',
  temporal: 'Temporal',
  orders: 'Orders',
  inventory: 'Inventory',
  payment: 'Payment',
  delivery: 'Delivery',
  read: 'Order list',
}

export const STATION_OF: Record<Step, Station> = {
  createOrder: 'orders',
  cancelOrder: 'orders',
  reserveKey: 'inventory',
  releaseKey: 'inventory',
  charge: 'payment',
  refund: 'payment',
  completeOrder: 'delivery',
}

const ICONS: Record<Station, string> = {
  buyer: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM4 21c0-5 3-7 8-7s8 2 8 7',
  api: 'M8 6 2 12l6 6M16 6l6 6-6 6',
  temporal: 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18ZM12 7v5l4 2',
  orders: 'M6 3h12v18l-3-2-3 2-3-2-3 2ZM9 8h6M9 12h6',
  inventory: 'M8 15a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM12 11h9v4M17 11v3',
  payment: 'M3 6h18v12H3ZM3 10h18M6 15h4',
  delivery: 'M4 12v8h16v-8M12 3v12M8 11l4 4 4-4',
  read: 'M4 5h16M4 10h16M4 15h16M4 20h10',
}

export const color = (kind: Kind | 'line' | 'dim' | 'ground' | 'raise') => `var(--color-${kind})`

/**
 * Scales and turns around this point, and not around the shape's own centre. Motion ignores
 * "transformOrigin" in SVG and builds its own from originX and originY.
 */
export const around = ([x, y]: Point) => ({ transformBox: 'view-box', originX: `${x}px`, originY: `${y}px` }) as const
export const AROUND_ZERO = around([0, 0])

/** What the outline of a station says about its step, or null if nothing happened there yet. */
export function stationKind(scene: Scene, station: Station): Kind | null {
  const forward = (['createOrder', 'reserveKey', 'charge', 'completeOrder'] as const).find((step) => STATION_OF[step] === station)
  if (forward === undefined) {
    return scene.current === null ? null : 'go'
  }
  const undo = (['cancelOrder', 'releaseKey', 'refund'] as const).find((step) => STATION_OF[step] === station)
  if (scene.steps[forward] === 'failed') {
    return 'fail'
  }
  if (undo !== undefined && scene.steps[undo] !== undefined) {
    return 'undo'
  }

  const state = scene.steps[forward]

  return state === undefined ? null : state === 'waiting' ? 'retry' : 'go'
}

/** The colour is never the only sign, so a finished or failed station also gets a mark. */
export function stationMark(scene: Scene, station: Station): Mark | '' {
  const steps = Object.entries(scene.steps).filter(([step]) => STATION_OF[step as Step] === station)
  if (steps.some(([, state]) => state === 'failed')) {
    return '✕'
  }
  if (steps.some(([step, state]) => isUndo(step) && state === 'done')) {
    return '↩'
  }

  return steps.some(([, state]) => state === 'done') ? '✓' : ''
}

type Mark = '✓' | '✕' | '↩'

const MARKS: Record<Mark, string> = {
  '✓': 'M-4.5 0.5 -1.5 3.5 4.5 -3',
  '✕': 'M-3.5 -3.5 3.5 3.5M3.5 -3.5 -3.5 3.5',
  '↩': 'M-1.5 -5 -4.5 -2 -1.5 1M-4.5 -2H1.5a3 3 0 0 1 0 6H-1',
}
const MARK_KINDS: Record<Mark, Kind> = { '✓': 'go', '✕': 'fail', '↩': 'undo' }

/** How the station itself reacts to its mark: a pop, a shake, or a step back. */
const REACTIONS = {
  '✓': { scale: [1, 1.16, 1], x: 0 },
  '✕': { scale: 1, x: [0, -8, 8, -6, 6, -3, 0] },
  '↩': { scale: [1, 0.86, 1], x: 0 },
  '': { scale: 1, x: 0 },
}

interface StationProps {
  scene: Scene
  station: Station
  at: Point
  /** Half of the width. */
  size: number
  shape: 'square' | 'circle'
  speed: number
}

export function StationShape({ scene, station, at: [x, y], size, shape, speed }: StationProps) {
  const kind = station === 'read' ? null : stationKind(scene, station)
  const mark = stationMark(scene, station)
  const isOff = station === 'temporal' && !scene.isWorkerOnline
  const step = scene.current?.step ?? null
  const isBusy = isStep(step) && STATION_OF[step] === station && scene.steps[step] === 'running' && scene.isWorkerOnline
  // The station reacts when the token arrives, not when it leaves.
  const arrival = isBusy ? (MOVE_SECONDS * 0.6) / speed : 0
  const outline = (props: object) =>
    shape === 'circle' ? <circle r={size} {...props} /> : <rect x={-size} y={-size} width={size * 2} height={size * 2} rx="5" {...props} />

  return (
    <g transform={`translate(${x} ${y})`} data-testid={`station-${station}`}>
      <AnimatePresence initial={false}>
        {isBusy && <Orbit key={scene.current?.id} radius={size + (shape === 'circle' ? 8 : 11)} kind={isUndo(step) ? 'undo' : 'go'} delay={arrival} />}
        {mark !== '' && <Ripple key={mark} radius={size} kind={MARK_KINDS[mark]} />}
        {mark === '✕' && <Burst key="burst" kind="fail" from={size} to={size + 34} count={10} />}
        {/* Temporal directs every step, so it pulses with each event of the purchase. */}
        {station === 'temporal' && scene.current !== null && <Ripple key={scene.current.id} radius={size} kind={scene.token.kind} isSoft />}
      </AnimatePresence>
      <motion.g
        initial={false}
        animate={REACTIONS[mark]}
        transition={{ duration: 0.45, ease: 'easeOut' }}
        style={AROUND_ZERO}
      >
        {outline({ fill: color('ground'), stroke: color(isOff ? 'dim' : 'line'), strokeWidth: 3, strokeDasharray: isOff ? '6 5' : undefined })}
        <AnimatePresence initial={false}>
          {kind !== null && !isOff && (
            <motion.g
              key={kind}
              initial={{ opacity: 0 }}
              animate={{ opacity: 1 }}
              exit={{ opacity: 0 }}
              transition={{ duration: 0.25, delay: arrival }}
            >
              {outline({ fill: color(kind), fillOpacity: 0.1, stroke: color(kind), strokeWidth: 3 })}
            </motion.g>
          )}
        </AnimatePresence>
        <path
          d={ICONS[station]}
          transform={`scale(${size / 27}) translate(-12 -12)`}
          fill="none"
          stroke="var(--color-ink)"
          strokeWidth={(1.7 * 27) / size}
          strokeLinecap="round"
          strokeLinejoin="round"
        />
      </motion.g>
      <g transform={`translate(${size * (shape === 'circle' ? 0.76 : 1)} ${-size * (shape === 'circle' ? 0.76 : 1)})`}>
        <AnimatePresence initial={false}>
          {mark !== '' && (
            <motion.g
              key={mark}
              initial={{ scale: 0, rotate: mark === '↩' ? 180 : -60 }}
              animate={{ scale: 1, rotate: 0 }}
              exit={{ opacity: 0 }}
              transition={{ type: 'spring', stiffness: 420, damping: 15 }}
              style={AROUND_ZERO}
            >
              <circle r="10.5" fill={color(MARK_KINDS[mark])} stroke={color('raise')} strokeWidth="3" />
              <path d={MARKS[mark]} fill="none" stroke={color('ground')} strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" />
            </motion.g>
          )}
        </AnimatePresence>
      </g>
      {station === 'inventory' && (
        <g transform={`translate(${size * (shape === 'circle' ? 0.76 : 1)} ${size * (shape === 'circle' ? 0.76 : 1)})`}>
          <Lock isClosed={scene.steps.reserveKey === 'done' && scene.steps.releaseKey !== 'done'} />
        </g>
      )}
    </g>
  )
}

/** The key is set aside for this order: the lock snaps shut. When the key is released, it opens. */
function Lock({ isClosed }: { isClosed: boolean }) {
  return (
    <AnimatePresence initial={false}>
      {isClosed && (
        <motion.g
          initial={{ scale: 0 }}
          animate={{ scale: 1 }}
          exit={{ opacity: 0, y: 10, transition: { duration: 0.35, delay: 0.25 } }}
          transition={{ type: 'spring', stiffness: 420, damping: 18 }}
          style={AROUND_ZERO}
        >
          <circle r="12" fill={color('raise')} />
          <motion.path
            d="M-4 0V-4a4 4 0 0 1 8 0V0"
            fill="none"
            stroke="var(--color-ink)"
            strokeWidth="2.2"
            initial={{ y: -5 }}
            animate={{ y: 0 }}
            exit={{ y: -5, transition: { duration: 0.2 } }}
            transition={{ type: 'spring', stiffness: 700, damping: 14, delay: 0.18 }}
          />
          <rect x="-6" y="-1.5" width="12" height="9" rx="1.5" fill="var(--color-ink)" />
        </motion.g>
      )}
    </AnimatePresence>
  )
}

/** Turns for as long as the call is really running, and backwards for an undo. */
function Orbit({ radius, kind, delay }: { radius: number; kind: Kind; delay: number }) {
  const arc = `M${radius} 0A${radius} ${radius} 0 0 1 0 ${radius}`

  return (
    <motion.g initial={{ opacity: 0 }} animate={{ opacity: 1 }} exit={{ opacity: 0 }} transition={{ duration: 0.2, delay }}>
      <motion.g
        animate={{ rotate: kind === 'undo' ? -360 : 360 }}
        transition={{ duration: 1.1, repeat: Infinity, ease: 'linear' }}
        style={AROUND_ZERO}
      >
        {[0, 180].map((turn) => (
          <path
            key={turn}
            d={arc}
            transform={`rotate(${turn})`}
            fill="none"
            stroke={color(kind)}
            strokeWidth="3.5"
            strokeLinecap="round"
          />
        ))}
      </motion.g>
    </motion.g>
  )
}

function Ripple({ radius, kind, isSoft = false }: { radius: number; kind: Kind; isSoft?: boolean }) {
  return (
    <motion.circle
      r={radius}
      fill="none"
      stroke={color(kind)}
      strokeWidth="3"
      initial={{ scale: 1, opacity: isSoft ? 0.45 : 0.9 }}
      animate={{ scale: isSoft ? 1.7 : 2.1, opacity: 0 }}
      transition={{ duration: 0.8, ease: 'easeOut' }}
      style={AROUND_ZERO}
    />
  )
}

/** Sparks that fly outwards once. */
export function Burst({ kind, from, to, count }: { kind: Kind; from: number; to: number; count: number }) {
  return Array.from({ length: count }, (_, i) => (
    <g key={i} transform={`rotate(${(i * 360) / count})`}>
      <motion.path
        d={`M${from} 0h${i % 2 === 0 ? 11 : 5}`}
        stroke={color(kind)}
        strokeWidth="3"
        strokeLinecap="round"
        initial={{ x: 0, opacity: 1 }}
        animate={{ x: (to - from) * (i % 2 === 0 ? 1 : 0.6), opacity: 0 }}
        transition={{ duration: 0.7, ease: [0.1, 0.8, 0.3, 1] }}
      />
    </g>
  ))
}

interface WireProps {
  from: Point
  to: Point
  kind: Kind | null
  width?: number
  delay?: number
  duration: number
}

/** A line that fills in the direction of travel. A new colour grows over the old one. */
export function Wire({ from, to, kind, width = 4, delay = 0, duration }: WireProps) {
  const isBack = kind === 'undo' || kind === 'fail' || kind === 'retry'
  const [start, end] = isBack ? [to, from] : [from, to]

  return (
    <>
      <path d={line(from, to)} stroke={color('line')} strokeWidth={Math.min(width, 3)} />
      <AnimatePresence initial={false}>
        {kind !== null && (
          <motion.g key={kind} exit={{ opacity: 0, transition: { delay: delay + duration, duration: 0.1 } }}>
            <g transform={`translate(${start.join(' ')}) rotate(${angle(start, end)})`}>
              <motion.rect
                y={-width / 2}
                width={distance(start, end)}
                height={width}
                fill={color(kind)}
                initial={{ scaleX: 0 }}
                animate={{ scaleX: 1 }}
                transition={{ duration, delay, ease: 'easeOut' }}
                style={AROUND_ZERO}
              />
            </g>
          </motion.g>
        )}
      </AnimatePresence>
    </>
  )
}

export function Glows() {
  return (
    <defs>
      {(['go', 'retry', 'fail', 'undo'] as const).map((kind) => (
        <radialGradient key={kind} id={`glow-${kind}`}>
          <stop offset="0" stopColor={color(kind)} stopOpacity=".55" />
          <stop offset="1" stopColor={color(kind)} stopOpacity="0" />
        </radialGradient>
      ))}
    </defs>
  )
}

/** A real switch in the line: raised when open, half raised while it lets one test call through. */
export function Breaker({ scene, from, to, angle }: { scene: Scene; from: Point; to: Point; angle: number }) {
  const kind = scene.breaker === 'open' ? 'fail' : scene.breaker === 'half_open' ? 'retry' : 'dim'
  const rotate = scene.breaker === 'open' ? angle : scene.breaker === 'half_open' ? angle / 2 : 0

  return (
    <g data-testid="breaker" data-state={scene.breaker}>
      <path d={line(from, to)} stroke={color('raise')} strokeWidth="11" />
      <motion.g
        initial={false}
        animate={{ rotate }}
        transition={{ type: 'spring', stiffness: 520, damping: 11 }}
        style={around(from)}
      >
        <path d={line(from, to)} stroke={color(kind)} strokeWidth="6" strokeLinecap="round" />
      </motion.g>
      <circle cx={from[0]} cy={from[1]} r="6" fill={color(kind)} />
      <circle cx={to[0]} cy={to[1]} r="6" fill={color(kind)} />
      <g transform={`translate(${to.join(' ')})`}>
        <AnimatePresence initial={false}>
          {scene.breaker === 'open' && <Burst key="sparks" kind="fail" from={8} to={38} count={9} />}
        </AnimatePresence>
      </g>
    </g>
  )
}

export const breakerLabel = (scene: Scene) => `Breaker ${scene.breaker.replace('_', ' ')}`

/** A message flies from the orders to the order list each time the read model catches up. */
export function ReadModelLine({ scene, orders, read, api, speed }: { scene: Scene; orders: Point; read: Point; api: Point; speed: number }) {
  const d = line(orders, read, api)

  return (
    <>
      <path d={d} fill="none" stroke={color('line')} strokeWidth="3" strokeDasharray="4 8" />
      <AnimatePresence initial={false}>
        {scene.readModel !== null && (
          <motion.g key={scene.readModel}>
            <motion.path
              d={d}
              fill="none"
              stroke={color('go')}
              strokeWidth="3"
              strokeDasharray="4 8"
              initial={{ opacity: 1 }}
              animate={{ opacity: 0 }}
              transition={{ duration: 1.6 / speed }}
            />
            <motion.g
              initial={{ x: orders[0], y: orders[1], opacity: 1 }}
              animate={{ x: read[0], y: read[1], opacity: [1, 1, 0] }}
              transition={{ duration: 0.7 / speed, ease: 'easeInOut', opacity: { times: [0, 0.85, 1], duration: 0.7 / speed } }}
            >
              <rect x="-11" y="-8" width="22" height="16" rx="2" fill={color('ground')} stroke={color('go')} strokeWidth="2.5" />
              <path d="M-10 -6 0 2 10 -6" fill="none" stroke={color('go')} strokeWidth="2.5" />
            </motion.g>
          </motion.g>
        )}
      </AnimatePresence>
    </>
  )
}

/** What the order list shows. It changes when the message lands. */
export function ReadModelStatus({ scene, at: [x, y], anchor, speed }: { scene: Scene; at: Point; anchor: 'start' | 'middle'; speed: number }) {
  return (
    scene.readModel !== null && (
      <motion.text
        key={scene.readModel}
        x={x}
        y={y}
        textAnchor={anchor}
        className="fill-dim! font-normal!"
        initial={{ opacity: 0 }}
        animate={{ opacity: 1 }}
        transition={{ duration: 0.2, delay: 0.55 / speed }}
      >
        {scene.readModel}
      </motion.text>
    )
  )
}

/** The second of two equal requests: it leaves the buyer, and the API recognises it. */
export function RepeatedRequest({ scene, buyer, api, speed }: { scene: Scene; buyer: Point; api: Point; speed: number }) {
  return (
    <AnimatePresence initial={false}>
      {scene.strategies.request !== undefined && (
        <motion.circle
          key="repeat"
          r="11"
          fill={color('ground')}
          stroke={color('go')}
          strokeWidth="3"
          strokeDasharray="4 3"
          initial={{ x: buyer[0], y: buyer[1], opacity: 1 }}
          animate={{ x: api[0], y: api[1], opacity: [1, 1, 0] }}
          transition={{ duration: 1.1 / speed, delay: 0.25 / speed, ease: 'easeInOut' }}
        />
      )}
    </AnimatePresence>
  )
}

/** Sparks and rings once the key is delivered. */
export function Success({ scene, at }: { scene: Scene; at: Point }) {
  return (
    <g transform={`translate(${at.join(' ')})`}>
      <AnimatePresence initial={false}>
        {scene.outcome === 'completed' && (
          <motion.g key="success">
            <Burst kind="go" from={34} to={105} count={20} />
            {[0, 0.18, 0.36].map((delay) => (
              <motion.circle
                key={delay}
                r="32"
                fill="none"
                stroke={color('go')}
                strokeWidth="3"
                initial={{ scale: 1, opacity: 0.9 }}
                animate={{ scale: 2.8, opacity: 0 }}
                transition={{ duration: 1.1, delay, ease: 'easeOut' }}
                style={AROUND_ZERO}
              />
            ))}
          </motion.g>
        )}
      </AnimatePresence>
    </g>
  )
}

/** Everything behind Temporal goes dark while no worker runs. */
export function Dimmed({ scene, children }: { scene: Scene; children: ReactNode }) {
  return (
    <motion.g initial={false} animate={{ opacity: scene.isWorkerOnline ? 1 : 0.35 }} transition={{ duration: 0.6 }}>
      {children}
    </motion.g>
  )
}

export function Label({ scene, at: [x, y] }: { scene: Scene; at: Point }) {
  const text = useLabel(scene)
  const isPaused = !scene.isWorkerOnline && scene.outcome === null
  const width = text.length * 7.6 + 28

  return text === '' ? null : (
    <motion.g
      initial={false}
      animate={{ x, y }}
      transition={{ type: 'spring', stiffness: 170, damping: 22 }}
      data-testid="label"
    >
      <motion.g key={scene.current?.id} initial={{ opacity: 0, y: 7 }} animate={{ opacity: 1, y: 0 }} transition={{ duration: 0.22 }}>
      <rect
        x={-width / 2}
        y="-16"
        width={width}
        height="32"
        rx="4"
        fill={color('ground')}
        stroke={isPaused ? color('dim') : color(scene.token.kind)}
      />
      <text y="5" textAnchor="middle" style={{ stroke: 'none' }}>
        {text}
      </text>
      </motion.g>
    </motion.g>
  )
}

function useLabel({ current, outcome, isWorkerOnline }: Scene): string {
  const wait = useSecondsUntil(current?.type === 'step.retrying' ? current.nextAttemptAt : null)

  if (outcome !== null) {
    return outcome === 'completed' ? 'Key delivered' : 'Everything undone'
  }
  if (!isWorkerOnline) {
    return current === null ? 'Waiting for a worker' : 'Progress saved, waiting for a worker'
  }
  if (current === null || !isStep(current.step)) {
    return current === null ? '' : 'Purchase accepted'
  }

  const name = isUndo(current.step) ? `Undo: ${STEP_NAMES[current.step].toLowerCase()}` : STEP_NAMES[current.step]
  if (current.type === 'step.retrying') {
    return `${attempt(current, 1)} ${wait > 0 ? `in ${wait.toFixed(1)} s` : 'is next'}`
  }

  return (current.attempt ?? 1) > 1 ? `${name}, ${attempt(current).toLowerCase()}` : name
}

const attempt = (event: ProcessEvent, plus = 0) =>
  `Attempt ${(event.attempt ?? 1) + plus}${event.maxAttempts === null ? '' : ` of ${event.maxAttempts}`}`

function useSecondsUntil(time: string | null): number {
  const [now, setNow] = useState(() => Date.now())

  useEffect(() => {
    if (time === null) {
      return
    }
    const timer = setInterval(() => {
      setNow(Date.now())
    }, 100)

    return () => {
      clearInterval(timer)
    }
  }, [time])

  return time === null ? 0 : Math.max(0, (Date.parse(time) - now) / 1000)
}
