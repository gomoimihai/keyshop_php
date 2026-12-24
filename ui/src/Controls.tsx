import { Glyph } from './Glyph.tsx'
import type { Action } from './backend/backend.ts'
import type { Purchases } from './usePurchases.ts'

/** "hint" says what to expect, and the colour of the icon which kind of story it is. */
export const ACTIONS: Record<Action, { name: string; hint: string; color: string }> = {
  success: { name: 'Success', hint: 'Paid and delivered', color: 'text-go' },
  declined: { name: 'Card declined', hint: 'Everything is undone', color: 'text-undo' },
  error: { name: 'Provider down', hint: 'Retries, then the breaker opens', color: 'text-fail' },
  slow: { name: 'Slow provider', hint: 'It waits, then completes', color: 'text-retry' },
  chargedTimeout: { name: 'Charged, but timed out', hint: 'Tried again, paid once', color: 'text-retry' },
  sendTwice: { name: 'Send same request twice', hint: 'Two requests, one order', color: 'text-go' },
  compete: { name: '10 buyers, 1 key', hint: 'Only one can win', color: 'text-go' },
  crash: { name: 'Worker crash', hint: 'It dies during the payment', color: 'text-fail' },
}

export function Controls({ purchases: { actions, isBusy, notice, active, start } }: { purchases: Purchases }) {
  return (
    <section className="page pt-1 pb-4" aria-label="Start a purchase">
      {actions.length > 0 ? (
        <ul className="grid grid-cols-2 gap-2 md:grid-cols-4 xl:auto-cols-fr xl:grid-flow-col xl:grid-cols-none">
          {actions.map((action) => {
            const { name, hint, color } = ACTIONS[action]
            return (
            <li key={action} className="grid">
              <button
                disabled={isBusy}
                onClick={() => {
                  start(action)
                }}
                className={`grid grid-cols-[auto_1fr] items-start gap-x-2.5 rounded-lg p-3 text-left transition-colors hover:bg-lift
                  ${action === active ? 'bg-lift ring-1 ring-dim ring-inset' : 'bg-raise'}`}
              >
                <Glyph name={action} className={color} />
                <span className="grid gap-0.5">
                  <span className="leading-tight font-semibold">{name}</span>
                  <span className="hidden text-[13px] leading-tight text-dim sm:block">{hint}</span>
                </span>
              </button>
            </li>
            )
          })}
        </ul>
      ) : (
        <button
          className="button"
          disabled={isBusy}
          onClick={() => {
            start()
          }}
        >
          Buy a key
        </button>
      )}
      <p role="status" className={notice === '' ? 'sr-only' : 'pt-3 text-dim'}>
        {notice}
      </p>
    </section>
  )
}
