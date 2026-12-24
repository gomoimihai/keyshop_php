import {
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
import { isUndo } from './events.ts'
import { between, distance, type Point } from './geometry.ts'
import type { Stop } from './scene.ts'
import type { ViewProps } from './SceneView.tsx'
import { Token, useTravel } from './Token.tsx'
import { MOVE_SECONDS } from './usePlayback.ts'

const WIDE: Record<Station, Point> = {
  buyer: [175, 250],
  api: [355, 250],
  temporal: [600, 250],
  orders: [850, 75],
  inventory: [1030, 185],
  payment: [1010, 365],
  delivery: [700, 430],
  read: [440, 75],
}
const TALL: Record<Station, Point> = {
  buyer: [52, 400],
  api: [52, 255],
  temporal: [180, 300],
  orders: [320, 80],
  inventory: [338, 215],
  payment: [325, 400],
  delivery: [180, 510],
  read: [90, 80],
}
const SERVICES = ['orders', 'inventory', 'payment', 'delivery'] as const

/** Temporal in the centre, because it directs every step. The services do not know each other. */
export function MapView({ scene, isTall, speed }: ViewProps) {
  const places = isTall ? TALL : WIDE
  const [radius, hub] = isTall ? [27, 40] : [32, 54]
  const wire = (station: Station, part: number) => between(places.temporal, places[station], part)
  const length = (station: Station) => distance(places.temporal, places[station])

  const [breakerFrom, breakerTo] = isTall ? [wire('payment', 0.54), wire('payment', 0.68)] : [wire('payment', 0.52), wire('payment', 0.66)]

  const stationOf = (at: Stop): Station => (at === 'buyer' || at === 'temporal' ? at : at === 'breaker' ? 'payment' : STATION_OF[at])
  const stop = (at: Stop): Point => {
    if (at === 'buyer') {
      return places.buyer
    }
    if (at === 'temporal') {
      return between(places.temporal, places.api, (hub + 14) / length('api'))
    }
    if (at === 'breaker') {
      return wire('payment', isTall ? 0.42 : 0.36)
    }
    // An undo ends on the way back to Temporal, a step right at its station.
    return isUndo(at) ? wire(STATION_OF[at], 0.5) : wire(STATION_OF[at], 1 - (radius + 14) / length(STATION_OF[at]))
  }
  const { at, from, kind } = scene.token
  const isBlocked = at === 'breaker' && scene.breaker === 'open' && (kind === 'go' || scene.current?.status === 'circuit_open')
  const path = (): Point[] => {
    const station = stationOf(at)
    const viaHub = stationOf(from) === station || at === 'temporal' ? [] : [places.temporal]
    const viaStation = isUndo(at) ? [wire(station, 1 - radius / length(station))] : []

    return at === 'temporal' ? [places.api, stop(at)] : [...viaHub, ...viaStation, ...(isBlocked ? [breakerFrom] : []), stop(at)]
  }
  const travel = useTravel(path(), stop(at), speed)
  const half = MOVE_SECONDS / speed / 2

  return (
    <svg viewBox={isTall ? '0 0 390 610' : '0 0 1240 490'} role="img" aria-label="Temporal and the services it calls for a purchase">
      <Glows />
      {[1, 2, 3].map((ring) => (
        <circle
          key={ring}
          cx={places.temporal[0]}
          cy={places.temporal[1]}
          r={ring * (isTall ? 85 : 120)}
          fill="none"
          stroke={color('line')}
          opacity={0.7 - ring * 0.17}
        />
      ))}
      <Wire from={places.buyer} to={places.api} kind={scene.current === null ? null : 'go'} duration={half} />
      <Wire from={places.api} to={places.temporal} kind={scene.current === null ? null : 'go'} delay={half} duration={half} />
      <Dimmed scene={scene}>
        {SERVICES.map((station) => {
          const state = stationKind(scene, station)
          // To a new station, the token first has to come back to Temporal.
          return (
            <Wire
              key={station}
              from={places.temporal}
              to={places[station]}
              kind={state}
              delay={state === 'go' || state === 'undo' ? half : 0}
              duration={half}
            />
          )
        })}
      </Dimmed>
      <ReadModelLine scene={scene} orders={places.orders} read={places.read} api={places.api} speed={speed} />
      <Breaker scene={scene} from={breakerFrom} to={breakerTo} angle={-45} />
      <text x={breakerFrom[0] - 6} y={breakerFrom[1] + (isTall ? 38 : 42)} textAnchor="middle" className="fill-dim! font-normal!">
        {breakerLabel(scene)}
      </text>
      <RepeatedRequest scene={scene} buyer={places.buyer} api={places.api} speed={speed} />
      {(Object.keys(places) as Station[]).map((station) => {
        const [x, y] = places[station]
        const size = station === 'temporal' ? hub : radius
        const shape = <StationShape scene={scene} station={station} at={[x, y]} size={size} shape="circle" speed={speed} />
        return (
          <g key={station}>
            {/* Hides the lines behind a dimmed station. */}
            <circle cx={x} cy={y} r={size - 1} fill={color('ground')} />
            {SERVICES.some((service) => service === station) ? <Dimmed scene={scene}>{shape}</Dimmed> : shape}
            <text x={x} y={y + size + 21} textAnchor="middle">
              {STATION_NAMES[station]}
            </text>
          </g>
        )
      })}
      <ReadModelStatus scene={scene} at={[places.read[0], places.read[1] + radius + 41]} anchor="middle" speed={speed} />
      <Success scene={scene} at={places.delivery} />
      {scene.current !== null && <Token scene={scene} travel={travel} />}
      <Label scene={scene} at={isTall ? [195, 590] : [632, 168]} />
    </svg>
  )
}
