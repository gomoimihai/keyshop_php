import { motion, useMotionValue, useMotionValueEvent, useTransform } from 'motion/react'
import {
  around,
  AROUND_ZERO,
  Breaker,
  breakerLabel,
  color,
  Dimmed,
  Glows,
  Label,
  ReadModelLine,
  ReadModelStatus,
  RepeatedRequest,
  STATION_NAMES,
  STATION_OF,
  stationKind,
  StationShape,
  Success,
  Wire,
  type Station,
} from './drawing.tsx'
import { isUndo, UNDO, type Undo } from './events.ts'
import { STEP_NAMES } from './explain.ts'
import { between, line, type Point } from './geometry.ts'
import type { Stop } from './scene.ts'
import type { ViewProps } from './SceneView.tsx'
import { Token, useTravel } from './Token.tsx'
import { MOVE_SECONDS } from './usePlayback.ts'

const LINE: Station[] = ['buyer', 'api', 'temporal', 'orders', 'inventory', 'payment', 'delivery']

/** One track from the buyer to the delivery, and a second one that leads back. */
export function TrackView({ scene, isTall, speed }: ViewProps) {
  const place = (station: Station): Point => {
    if (station === 'read') {
      return isTall ? [325, 130] : [440, 55]
    }
    const i = LINE.indexOf(station)
    return isTall ? [150, 45 + i * 96] : [75 + i * 182, 170]
  }
  const undoPlace = (step: Undo): Point => {
    const [x, y] = place(STATION_OF[step])
    return isTall ? [262, y] : [x, 290]
  }
  const wire = (part: number) => between(place('inventory'), place('payment'), part)
  const [breakerFrom, breakerTo] = [wire(0.5), wire(0.68)]
  const stop = (at: Stop): Point => {
    if (at === 'breaker') {
      return wire(isTall ? 0.31 : 0.34)
    }
    if (at === 'buyer' || at === 'temporal') {
      return place(at)
    }
    if (isUndo(at)) {
      return undoPlace(at)
    }
    // Next to the station, so that the token does not cover its icon.
    const [x, y] = place(STATION_OF[at])
    return isTall ? [x, y - 42] : [x - 50, y]
  }
  const { at, from, kind } = scene.token
  const target = stop(at)
  const isBlocked = at === 'breaker' && scene.breaker === 'open' && (kind === 'go' || scene.current?.status === 'circuit_open')
  const path = isUndo(at) && !isUndo(from)
    ? // The first step back leaves the main track at the station that failed.
      [place(STATION_OF[at]), target]
    : isBlocked
      ? [breakerFrom, target]
      : [target]
  const travel = useTravel(path, target, speed)

  // The track fills exactly under the token, and stays filled when the token goes back.
  const axis = isTall ? 1 : 0
  const [start, end] = [place('buyer')[axis], place('delivery')[axis]]
  const reached = LINE.filter((station) => scene.current !== null && stationKind(scene, station) !== null)
  const front = useMotionValue(Math.max(start, ...reached.map((station) => place(station)[axis])))
  useMotionValueEvent(isTall ? travel.y : travel.x, 'change', (value) => {
    if (kind !== 'undo' && value > front.get()) {
      front.set(value)
    }
  })
  const filled = useTransform(front, [start, end], [0, 1])
  const duration = MOVE_SECONDS / speed

  return (
    <svg viewBox={isTall ? '0 0 390 700' : '0 0 1240 360'} role="img" aria-label="The way of a purchase from the buyer to the delivery">
      <Glows />
      <path d={line(place('buyer'), place('delivery'))} stroke={color('line')} strokeWidth="12" strokeLinecap="round" />
      <path d={line(place('buyer'), place('delivery'))} stroke={color('ground')} strokeWidth="8" />
      <g transform={`translate(${place('buyer').join(' ')}) rotate(${isTall ? 90 : 0})`}>
        <motion.rect y="-3" width={end - start} height="6" fill={color('go')} style={{ ...AROUND_ZERO, scaleX: filled }} />
      </g>
      <Dimmed scene={scene}>
        <path
          d={line(undoPlace('refund'), undoPlace('cancelOrder')) + UNDO.map((step) => line(place(STATION_OF[step]), undoPlace(step))).join('')}
          stroke={color('line')}
          strokeWidth="3"
        />
        {UNDO.map((step, i) => {
          const previous = UNDO[i - 1]
          const isFirst = previous === undefined || scene.steps[previous] === undefined
          return (
            // "Wire" fills towards "from" for an undo.
            <Wire
              key={step}
              from={undoPlace(step)}
              to={isFirst ? place(STATION_OF[step]) : undoPlace(previous)}
              kind={scene.steps[step] === undefined ? null : 'undo'}
              width={5}
              duration={duration}
            />
          )
        })}
      </Dimmed>
      <ReadModelLine scene={scene} orders={place('orders')} read={place('read')} api={place('api')} speed={speed} />
      <Breaker scene={scene} from={breakerFrom} to={breakerTo} angle={-45} />
      <text
        x={isTall ? 112 : (breakerFrom[0] + breakerTo[0]) / 2}
        y={isTall ? (breakerFrom[1] + breakerTo[1]) / 2 + 5 : 214}
        textAnchor={isTall ? 'end' : 'middle'}
        className="fill-dim! font-normal!"
      >
        {breakerLabel(scene)}
      </text>
      {UNDO.map((step) => {
        const [x, y] = undoPlace(step)
        const state = scene.steps[step]
        return (
          <g key={step}>
            <circle cx={x} cy={y} r="10" fill={color('raise')} stroke={color(state === undefined ? 'line' : 'undo')} strokeWidth="3" />
            <motion.g
              initial={false}
              animate={{ scale: state === 'done' ? 1 : 0 }}
              transition={{ type: 'spring', stiffness: 400, damping: 16 }}
              style={around([x, y])}
            >
              <circle cx={x} cy={y} r="10" fill={color('undo')} />
            </motion.g>
            <text
              x={isTall ? x + 20 : x}
              y={isTall ? y + 5 : y + 34}
              textAnchor={isTall ? 'start' : 'middle'}
              className={state === undefined ? 'fill-dim! font-normal!' : ''}
            >
              {STEP_NAMES[step]}
              {state === 'done' && ' ✓'}
            </text>
          </g>
        )
      })}
      <RepeatedRequest scene={scene} buyer={place('buyer')} api={place('api')} speed={speed} />
      {[...LINE, 'read' as const].map((station) => {
        const [x, y] = place(station)
        const isRead = station === 'read'
        const shape = <StationShape scene={scene} station={station} at={[x, y]} size={isTall ? 26 : 32} shape="square" speed={speed} />
        return (
          <g key={station}>
            {/* Hides the track behind a dimmed station. */}
            <rect x={x - 25} y={y - 25} width="50" height="50" fill={color('ground')} />
            {['orders', 'inventory', 'payment', 'delivery'].includes(station) ? <Dimmed scene={scene}>{shape}</Dimmed> : shape}
            <text
              x={isTall ? (isRead ? x : x - 44) : isRead ? x + 46 : x}
              y={isTall ? (isRead ? y - 36 : y + 5) : isRead ? y - 4 : y - 52}
              textAnchor={isTall ? (isRead ? 'middle' : 'end') : isRead ? 'start' : 'middle'}
            >
              {STATION_NAMES[station]}
            </text>
          </g>
        )
      })}
      <ReadModelStatus
        scene={scene}
        at={isTall ? [325, 176] : [486, 71]}
        anchor={isTall ? 'middle' : 'start'}
        speed={speed}
      />
      <Success scene={scene} at={place('delivery')} />
      {scene.current !== null && <Token scene={scene} travel={travel} />}
      <Label scene={scene} at={isTall ? [195, 680] : labelPlace(target)} />
    </svg>
  )
}

const labelPlace = ([x, y]: Point): Point => [Math.min(Math.max(x, 150), 1090), y > 200 ? y - 40 : 245]
