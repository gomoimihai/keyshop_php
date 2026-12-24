import { motion } from 'motion/react'
import { useSyncExternalStore } from 'react'
import { MapView } from './MapView.tsx'
import type { Scene } from './scene.ts'
import { TrackView } from './TrackView.tsx'

export type View = 'track' | 'map'

export interface ViewProps {
  scene: Scene
  isTall: boolean
  speed: number
}

const narrow = window.matchMedia('(max-width: 759px)')
const onResize = (listener: () => void) => {
  narrow.addEventListener('change', listener)
  return () => {
    narrow.removeEventListener('change', listener)
  }
}

export function SceneView({ view, scene, speed }: { view: View; scene: Scene; speed: number }) {
  const isTall = useSyncExternalStore(onResize, () => narrow.matches)
  const Drawing = view === 'track' ? TrackView : MapView

  return (
    <motion.div key={`${view} ${isTall}`} initial={{ opacity: 0 }} animate={{ opacity: 1 }} transition={{ duration: 0.35 }}>
      <Drawing scene={scene} isTall={isTall} speed={speed} />
    </motion.div>
  )
}
