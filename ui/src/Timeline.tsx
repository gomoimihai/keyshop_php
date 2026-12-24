import { AnimatePresence, motion } from 'motion/react'
import { STEP_NAMES } from './explain.ts'
import type { Row } from './scene.ts'

const MARKS = { go: '✓', retry: '↻', fail: '✕', undo: '↩', info: '•' }
const TEXT = { go: 'text-go', retry: 'text-retry', fail: 'text-fail', undo: 'text-undo', info: 'text-dim' }
const BAR = { go: 'bg-go', retry: 'bg-retry', fail: 'bg-fail', undo: 'bg-undo', info: 'bg-dim' }
const NAMES = { ...STEP_NAMES, breaker: 'Circuit breaker', readModel: 'Order list', request: 'Same request', provider: 'Provider' }

const format = (ms: number) => (ms < 1000 ? `${Math.round(ms)} ms` : `${(ms / 1000).toFixed(1)} s`)
const slide = { type: 'spring', stiffness: 150, damping: 24 } as const

/** Each row starts where it really started, so waiting times show up as gaps. */
export function Timeline({ rows }: { rows: Row[] }) {
  const start = rows[0]?.startedAt ?? 0
  const total = Math.max(1, ...rows.map((row) => row.startedAt - start + (row.durationMs ?? 0)))

  return (
    <section className="grid content-start gap-3">
      <div className="flex items-baseline justify-between gap-4">
        <h2 className="heading">What really happened</h2>
        {rows.length > 0 && <p className="text-dim tabular-nums">{format(total)} in real time</p>}
      </div>
      {rows.length === 0 && <p className="text-dim">Every step appears here, with the time it really took.</p>}
      <ol data-testid="timeline">
        <AnimatePresence initial={false}>
          {rows.map((row) => {
            const isInfo = row.kind === 'info'
            return (
              <motion.li
                key={row.key}
                className={`grid grid-cols-[1fr_auto] items-center gap-x-4 py-[5px] sm:grid-cols-[116px_1fr_176px] ${isInfo ? 'text-[13px]' : ''}`}
                initial={{ opacity: 0, x: -14 }}
                animate={{ opacity: 1, x: 0 }}
                transition={{ duration: 0.3, ease: 'easeOut' }}
              >
                <span className={isInfo ? 'text-dim' : 'font-semibold'}>{NAMES[row.step]}</span>
                <span className="relative order-last col-span-2 mt-1 h-2 overflow-hidden rounded-xs bg-raise sm:order-none sm:col-span-1 sm:mt-0 sm:h-3.5">
                  <motion.span
                    className="absolute inset-0"
                    initial={false}
                    animate={{ x: `${Math.min(99.2, ((row.startedAt - start) / total) * 100)}%` }}
                    transition={slide}
                  >
                    <motion.span
                      className={`absolute inset-0 origin-left ${BAR[row.kind]} ${isInfo ? 'opacity-60' : ''}`}
                      initial={{ scaleX: 0 }}
                      animate={{ scaleX: Math.max(0.008, (row.durationMs ?? 0) / total) }}
                      transition={slide}
                    />
                  </motion.span>
                </span>
                <span className={`flex justify-between gap-3 ${TEXT[row.kind]} ${isInfo ? '' : 'font-semibold'}`}>
                  <span>
                    {row.note === 'Running' ? '…' : MARKS[row.kind]} {row.note}
                  </span>
                  {row.durationMs !== null && <span className="font-normal text-dim tabular-nums">{row.durationMs} ms</span>}
                </span>
              </motion.li>
            )
          })}
        </AnimatePresence>
      </ol>
    </section>
  )
}
