import { motion, MotionConfig } from 'motion/react'
import { useMemo, useState } from 'react'
import { backend } from './backend/backend.ts'
import { Controls } from './Controls.tsx'
import type { ProcessEvent } from './events.ts'
import { Purchase } from './Purchase.tsx'
import { Race } from './Race.tsx'
import type { View } from './SceneView.tsx'
import type { Strategy } from './strategies.ts'
import { useEventLog } from './useEventLog.ts'
import { usePurchases } from './usePurchases.ts'

const VIEWS: Record<View, string> = { track: 'Track', map: 'Map' }
const SPEEDS = [1, 0.5, 0.25]

export function App() {
  const [selected, setSelected] = useState<{ orderId: string; startAtEnd: boolean } | null>(null)
  const [view, setView] = useState<View>('track')
  const [speed, setSpeed] = useState(1)
  const [group, setGroup] = useState<string[]>([])
  const [openStrategy, setOpenStrategy] = useState<Strategy | null>(null)
  const watched = selected === null ? group : [selected.orderId, ...group.filter((orderId) => orderId !== selected.orderId)]
  const { log, isLive } = useEventLog(watched)
  const purchases = usePurchases((orderIds) => {
    const [first] = orderIds
    if (first !== undefined) {
      setSelected({ orderId: first, startAtEnd: false })
      setGroup(orderIds.length > 1 ? orderIds : [])
    }
  })
  const latest = useMemo(() => latestPurchases(log.ready), [log.ready])

  return (
    <MotionConfig reducedMotion="user">
      <header className="page flex flex-wrap items-center justify-between gap-x-8 gap-y-3 pt-4 pb-3">
        <h1 className="flex items-baseline gap-3 text-2xl font-extrabold tracking-tight">
          keyshop
          <Connection isLive={isLive} />
        </h1>
        <div className="flex flex-wrap gap-x-6 gap-y-3">
          <Choice label="View" options={Object.entries(VIEWS) as [View, string][]} value={view} onChange={setView} />
          <Choice label="Playback" options={SPEEDS.map((value) => [value, `${value}x`])} value={speed} onChange={setSpeed} />
        </div>
      </header>
      {backend.isRecorded && <RecordedNote />}
      <main>
        <Controls purchases={purchases} />
        {selected !== null && group.includes(selected.orderId) && (
          <Race
            key={`race ${group[0]}`}
            orderIds={group}
            events={log.ready}
            selected={selected.orderId}
            speed={speed}
            onSelect={(orderId) => {
              setSelected({ orderId, startAtEnd: false })
            }}
          />
        )}
        <Purchase
          key={`purchase ${selected?.orderId}`}
          events={log.ready}
          orderId={selected?.orderId ?? null}
          startAtEnd={selected?.startAtEnd ?? false}
          view={view}
          speed={speed}
          openStrategy={openStrategy}
          onOpenStrategy={setOpenStrategy}
          purchases={purchases}
        />
        {latest.length > 0 && (
          <section className="page grid gap-3 pb-10">
            <h2 className="heading">Purchases since you opened this page</h2>
            <div className="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap" data-testid="purchases">
              {latest.map(({ orderId, state }) => (
                <button
                  key={orderId}
                  className={`button ${orderId === selected?.orderId ? 'ring-1 ring-dim ring-inset' : 'bg-raise!'}`}
                  aria-pressed={orderId === selected?.orderId}
                  onClick={() => {
                    setSelected({ orderId, startAtEnd: state !== 'running' })
                  }}
                >
                  <span className="font-mono text-[13px] font-medium">{orderId.slice(0, 8)}</span>
                  <span className={state === 'running' ? 'text-dim' : state === '✓ completed' ? 'text-go' : 'text-undo'}>{state}</span>
                </button>
              ))}
            </div>
          </section>
        )}
      </main>
    </MotionConfig>
  )
}

function Connection({ isLive }: { isLive: boolean }) {
  const [text, color] = backend.isRecorded ? ['● Recording', 'text-undo'] : isLive ? ['● Connected', 'text-go'] : ['○ Connecting', 'text-retry']

  return <span className={`text-[13px] font-semibold tracking-normal ${color}`}>{text}</span>
}

/** The offline version must not pass for the live one. */
function RecordedNote() {
  const repository = import.meta.env.VITE_REPOSITORY_URL as string | undefined

  return (
    <p className="page pb-4 text-dim">
      These are recordings of real purchases, replayed in your browser. No server runs behind this page.
      {repository !== undefined && (
        <>
          {' '}
          <a href={repository} className="text-go underline underline-offset-4">
            Get the code to run it live
          </a>
          .
        </>
      )}
    </p>
  )
}

function Choice<T extends string | number>(props: { label: string; options: [T, string][]; value: T; onChange: (value: T) => void }) {
  return (
    <div role="group" aria-label={props.label} className="flex items-center gap-2.5">
      <span className="text-[13px] text-dim">{props.label}</span>
      <div className="flex rounded-lg bg-raise p-1">
        {props.options.map(([value, name]) => (
          <button
            key={value}
            className="relative min-h-9 rounded-md px-3.5 text-sm font-semibold text-dim transition-colors hover:text-ink aria-pressed:text-ground"
            aria-pressed={value === props.value}
            onClick={() => {
              props.onChange(value)
            }}
          >
            {value === props.value && (
              <motion.span
                layoutId={props.label}
                className="absolute inset-0 rounded-md bg-go"
                transition={{ type: 'spring', stiffness: 420, damping: 32 }}
              />
            )}
            <span className="relative">{name}</span>
          </button>
        ))}
      </div>
    </div>
  )
}

function latestPurchases(events: readonly ProcessEvent[]) {
  const states = new Map<string, 'running' | '✓ completed' | '↩ cancelled'>()
  for (const { orderId, type } of events) {
    // Some events still arrive after the end, such as the last change of the order list.
    if (orderId !== null && (states.get(orderId) ?? 'running') === 'running') {
      states.set(orderId, type === 'workflow.completed' ? '✓ completed' : type === 'workflow.failed' ? '↩ cancelled' : 'running')
    }
  }

  return [...states].map(([orderId, state]) => ({ orderId, state })).slice(-12)
}
