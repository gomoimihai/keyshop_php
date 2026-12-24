import { AnimatePresence, motion } from 'motion/react'
import { useEffect, useMemo, useRef } from 'react'
import { backend } from './backend/backend.ts'
import { CodeButton } from './CodeButton.tsx'
import { codeFor } from './code.ts'
import type { ProcessEvent } from './events.ts'
import { explain } from './explain.ts'
import type { Scene } from './scene.ts'
import { SceneView, type View } from './SceneView.tsx'
import type { Strategy } from './strategies.ts'
import { StrategyPanel } from './StrategyPanel.tsx'
import { Timeline } from './Timeline.tsx'
import { usePlayback } from './usePlayback.ts'
import type { Purchases } from './usePurchases.ts'

interface Props {
  events: readonly ProcessEvent[]
  orderId: string | null
  startAtEnd: boolean
  view: View
  speed: number
  openStrategy: Strategy | null
  onOpenStrategy: (strategy: Strategy | null) => void
  purchases: Purchases
}

export function Purchase({ events, orderId, startAtEnd, view, speed, openStrategy, onOpenStrategy, purchases }: Props) {
  const own = useMemo(() => events.filter((event) => event.orderId === null || event.orderId === orderId), [events, orderId])
  const scene = usePlayback(own, speed, startAtEnd)

  // A purchase can be started from further down the page, and on a phone the stage is below.
  const stage = useRef<HTMLElement>(null)
  useEffect(() => {
    if (orderId !== null) {
      stage.current?.scrollIntoView({ block: 'nearest' })
    }
  }, [orderId])

  return (
    <>
      <section ref={stage} className="stage relative isolate overflow-hidden" aria-label="Purchase" data-testid="scene" data-outcome={scene.outcome}>
        <Mood scene={scene} />
        <div className="page grid gap-x-10 gap-y-3 pt-5 lg:grid-cols-[1fr_auto]">
          <p
            className="max-w-[46ch] text-xl leading-snug font-semibold text-balance sm:text-2xl lg:min-h-[2.75em]"
            aria-live="polite"
            data-testid="now"
          >
            {explain(scene)}
          </p>
          <div className="grid content-start gap-2 lg:justify-items-end">
            <CodeButton code={codeFor(scene)} />
            <WorkerStatus isOnline={scene.isWorkerOnline} />
          </div>
        </div>
        <div className="page pb-3">
          <SceneView view={view} scene={scene} speed={speed} />
        </div>
      </section>
      <div className="page grid gap-x-12 gap-y-10 py-8 lg:grid-cols-2">
        <StrategyPanel scene={scene} open={openStrategy} onOpen={onOpenStrategy} purchases={purchases} />
        <Timeline rows={scene.rows} />
      </div>
    </>
  )
}

/** The light on the stage follows the token: calm, waiting, failed or going back. */
function Mood({ scene }: { scene: Scene }) {
  const kind = scene.current === null ? null : scene.token.kind

  return (
    <AnimatePresence initial={false}>
      {kind !== null && (
        <motion.div
          key={kind}
          aria-hidden
          className="absolute inset-0 -z-10"
          style={{ background: `radial-gradient(60% 75% at 50% 100%, var(--color-${kind}), transparent)` }}
          initial={{ opacity: 0 }}
          animate={{ opacity: scene.isWorkerOnline ? 0.13 : 0.03 }}
          exit={{ opacity: 0 }}
          transition={{ duration: 0.7 }}
        />
      )}
    </AnimatePresence>
  )
}

function WorkerStatus({ isOnline }: { isOnline: boolean }) {
  return (
    <p className="text-[13px] text-dim">
      <span className={`font-semibold ${isOnline ? 'text-go' : 'text-retry'}`}>{isOnline ? '● Worker running' : '○ Worker stopped'}</span>
      {!backend.isRecorded && (
        <>
          <span className="mx-2">{isOnline ? 'Crash it:' : 'Bring it back:'}</span>
          <code className="font-mono text-ink">docker compose {isOnline ? 'stop' : 'start'} worker</code>
        </>
      )}
    </p>
  )
}
