import type { Strategy } from './strategies.ts'
import type { Action } from './backend/backend.ts'

/** Line icons on a 24 x 24 grid, drawn like the ones of the stations. */
const GLYPHS: Record<Strategy | Action | 'code', string> = {
  success: 'M4 12.5 9.5 18 20 6.5',
  declined: 'M8 5 3 10l5 5M3 10h11a6 6 0 0 1 0 12h-3',
  error: 'M12 3v9M6.5 6.5a8 8 0 1 0 11 0',
  slow: 'M7 3h10M7 21h10M8 3c0 5 8 5 8 9s-8 4-8 9M16 3c0 5-8 5-8 9s8 4 8 9',
  chargedTimeout: 'M3 6h18v12H3ZM3 10h18M14 14.5h3',
  sendTwice: 'M4 4h11v11H4ZM9 19v1h11V9h-1',
  compete: 'M7 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM17 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM2 20c0-4 2-6 5-6s5 2 5 6M12 20c0-4 2-6 5-6s5 2 5 6',
  crash: 'M13 2 5 13h6l-1 9 8-12h-6Z',
  request: 'M4 4h11v11H4ZM9 19v1h11V9h-1',
  durable: 'M12 3 4 6v6c0 5 3.5 8 8 9 4.500-1 8-4 8-9V6ZM8.500 12l2.500 2.500 4.500-5',
  key: 'M6 11h12v9H6ZM8.500 11V8a3.500 3.500 0 0 1 7 0v3',
  payment: 'M3 6h18v12H3ZM3 10h18M6.500 14.500h3',
  retry: 'M20 5v5h-5M19.500 10a8 8 0 1 0 .5 4',
  breaker: 'M2 14h6l8-7M16 14h6M8 14v.01M16 14v.01',
  saga: 'M8 5 3 10l5 5M3 10h11a6 6 0 0 1 0 12h-3',
  outbox: 'M3 6h18v13H3ZM3.500 7 12 13.500 20.500 7',
  readModel: 'M12 8c4.500 0 8-1.300 8-2.800S16.500 2.500 12 2.500 4 3.700 4 5.200 7.500 8 12 8ZM4 5.200V18.500c0 1.600 3.500 3 8 3s8-1.400 8-3V5.200M4 12c0 1.600 3.500 3 8 3s8-1.400 8-3',
  code: 'M8 6 2 12l6 6M16 6l6 6-6 6',
}

export function Glyph({ name, className = '' }: { name: keyof typeof GLYPHS; className?: string }) {
  return (
    <svg viewBox="0 0 24 24" aria-hidden className={`size-5 shrink-0 ${className}`}>
      <path d={GLYPHS[name]} fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
    </svg>
  )
}
