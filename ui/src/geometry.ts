export type Point = readonly [x: number, y: number]

export const line = (...points: Point[]) => `M${points.map(([x, y]) => `${x} ${y}`).join('L')}`

export const distance = (a: Point, b: Point) => Math.hypot(b[0] - a[0], b[1] - a[1])

/** The direction from one point to the other, in degrees. 0 points to the right. */
export const angle = (a: Point, b: Point) => (Math.atan2(b[1] - a[1], b[0] - a[0]) * 180) / Math.PI

/** A point on the way from one to the other: 0 is the start, 1 the end. */
export const between = (a: Point, b: Point, part: number): Point => [a[0] + (b[0] - a[0]) * part, a[1] + (b[1] - a[1]) * part]

/** Replaces each corner by a small curve, because nothing with weight turns on the spot. */
export function roundCorners(points: readonly Point[], radius: number): Point[] {
  return points.flatMap((corner, i) => {
    const [before, after] = [points[i - 1], points[i + 1]]
    if (before === undefined || after === undefined) {
      return [corner]
    }
    const start = between(corner, before, Math.min(0.5, radius / (distance(corner, before) || 1)))
    const end = between(corner, after, Math.min(0.5, radius / (distance(corner, after) || 1)))

    return Array.from({ length: 9 }, (_, step) => between(between(start, corner, step / 8), between(corner, end, step / 8), step / 8))
  })
}

/** Where something is after a part of the whole way, at a constant speed over all sections. */
export function pointAt(points: readonly Point[], part: number): Point {
  const sections = points.slice(1).map((point, i) => [points[i] ?? point, point] as const)
  let left = part * sections.reduce((sum, [a, b]) => sum + distance(a, b), 0)

  for (const [a, b] of sections) {
    const length = distance(a, b)
    if (length > 0 && left <= length) {
      return between(a, b, left / length)
    }
    left -= length
  }

  return points.at(-1) ?? [0, 0]
}
