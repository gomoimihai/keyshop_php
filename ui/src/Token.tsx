import { animate, AnimatePresence, motion, useAnimationFrame, useMotionValue, useReducedMotion, type MotionValue } from 'motion/react'
import { useEffect, useEffectEvent, useRef, useState } from 'react'
import { AROUND_ZERO, color } from './drawing.tsx'
import { angle, between, distance, pointAt, roundCorners, type Point } from './geometry.ts'
import type { Kind, Scene } from './scene.ts'
import { MOVE_SECONDS } from './usePlayback.ts'

export interface Travel {
  x: MotionValue<number>
  y: MotionValue<number>
  heading: MotionValue<number>
}

/**
 * Moves along the path each time it changes, always from where the token is now. The values
 * bypass React, so a moving token causes no rendering.
 */
export function useTravel(path: readonly Point[], start: Point, speed: number): Travel {
  const x = useMotionValue(start[0])
  const y = useMotionValue(start[1])
  const heading = useMotionValue(0)
  const isReduced = useReducedMotion()

  const travel = useEffectEvent(() => {
    const way = roundCorners([[x.get(), y.get()], ...path], 34)
    const moveTo = (part: number) => {
      const before: Point = [x.get(), y.get()]
      const next = pointAt(way, part)
      if (distance(before, next) > 0.1) {
        heading.set(angle(before, next))
      }
      x.set(next[0])
      y.set(next[1])
    }
    if (isReduced === true) {
      moveTo(0.99)
      moveTo(1)
      return undefined
    }

    // Leaves with force and arrives softly.
    return animate(0, 1, { duration: MOVE_SECONDS / speed, ease: [0.5, 0, 0.12, 1], onUpdate: moveTo })
  })

  const target = JSON.stringify(path)
  useEffect(() => {
    const controls = travel()

    return () => {
      controls?.stop()
    }
  }, [target])

  return { x, y, heading }
}

/** Each kind of token has its own shape, besides its colour. */
export function Token({ scene, travel }: { scene: Scene; travel: Travel }) {
  const { kind } = scene.token
  const isPaused = !scene.isWorkerOnline && scene.outcome === null
  const isReduced = useReducedMotion()

  return (
    <>
      {isReduced !== true && <Trail travel={travel} kind={kind} />}
      <motion.g data-testid="token" data-kind={kind} style={{ x: travel.x, y: travel.y }}>
        <motion.circle
          r="34"
          fill={`url(#glow-${kind})`}
          animate={isPaused ? { scale: 0.7, opacity: 0.4 } : { scale: [1, 1.25, 1], opacity: 1 }}
          transition={isPaused ? { duration: 0.4 } : { duration: kind === 'retry' ? 0.9 : 1.8, repeat: Infinity, ease: 'easeInOut' }}
          style={AROUND_ZERO}
        />
        <AnimatePresence initial={false}>
          <motion.g
            key={isPaused ? 'paused' : kind}
            initial={{ scale: 0.2, opacity: 0 }}
            animate={{ scale: 1, opacity: 1 }}
            exit={{ scale: 1.8, opacity: 0, transition: { duration: 0.2 } }}
            transition={{ type: 'spring', stiffness: 480, damping: 17 }}
            style={AROUND_ZERO}
          >
            {isPaused ? <path d="M-6 -10v20M6 -10v20" stroke="var(--color-ink)" strokeWidth="6" /> : <Shape kind={kind} heading={travel.heading} />}
          </motion.g>
        </AnimatePresence>
        {scene.current?.type === 'step.retrying' && !isPaused && (
          <RetryRing key={scene.current.id} until={scene.current.nextAttemptAt} />
        )}
      </motion.g>
    </>
  )
}

function Shape({ kind, heading }: { kind: Kind; heading: MotionValue<number> }) {
  switch (kind) {
    case 'go':
      return (
        <>
          <circle r="11" fill={color('go')} />
          <circle r="4.5" fill="var(--color-ink)" />
        </>
      )
    case 'retry':
      return <circle r="8" fill={color('retry')} />
    case 'fail':
      return <path d="M-9 -9 9 9M9 -9 -9 9" stroke={color('fail')} strokeWidth="6" strokeLinecap="round" />
    case 'undo':
      return <motion.path d="M14 0 -8 -12 -3 0 -8 12Z" fill={color('undo')} stroke={color('ground')} strokeWidth="2.5" style={{ ...AROUND_ZERO, rotate: heading }} />
  }
}

const TRAIL = Array.from({ length: 12 }, (_, i) => i)

/** Each dot follows the one before it. At rest, they all lie under the token. */
function Trail({ travel: { x, y }, kind }: { travel: Travel; kind: Kind }) {
  const dots = useRef<(SVGCircleElement | null)[]>([])
  const places = useRef<Point[]>([])

  useAnimationFrame((_, delta) => {
    let leader: Point = [x.get(), y.get()]
    const last = places.current.at(-1)
    if (last !== undefined && distance(last, leader) < 0.05) {
      return
    }
    // The same speed on a 60 Hz and a 120 Hz screen.
    const part = 1 - Math.exp(-delta / 16)
    places.current = TRAIL.map((i) => {
      leader = between(places.current[i] ?? leader, leader, part)
      dots.current[i]?.setAttribute('transform', `translate(${leader[0]} ${leader[1]})`)
      return leader
    })
  })

  return (
    <g aria-hidden>
      {TRAIL.map((i) => (
        <circle
          key={i}
          ref={(dot) => {
            dots.current[i] = dot
          }}
          r={9.5 - i * 0.65}
          fill={color(kind)}
          opacity={0.5 - i * 0.038}
          transform={`translate(${x.get()} ${y.get()})`}
        />
      ))}
    </g>
  )
}

/** Twelve ticks that go out one by one, and the last one exactly when the next attempt is due. */
function RetryRing({ until }: { until: string | null }) {
  const [seconds] = useState(() => (until === null ? 0 : Math.max(0, (Date.parse(until) - Date.now()) / 1000)))

  return TRAIL.map((i) => (
    <g key={i} transform={`rotate(${i * 30})`}>
      <motion.path
        d="M0 -23v7"
        stroke={color('retry')}
        strokeWidth="3.5"
        strokeLinecap="round"
        initial={{ opacity: 1 }}
        animate={{ opacity: 0.15 }}
        transition={{ duration: 0.12, delay: (seconds * (i + 1)) / 12 }}
      />
    </g>
  ))
}
