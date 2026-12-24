import { describe, expect, it } from 'vitest'
import { angle, distance, pointAt, roundCorners, type Point } from './geometry.ts'

const corner: Point[] = [
  [0, 0],
  [100, 0],
  [100, 300],
]

describe('geometry', () => {
  it('moves at a constant speed over sections of different lengths', () => {
    expect(pointAt(corner, 0)).toEqual([0, 0])
    expect(pointAt(corner, 0.25)).toEqual([100, 0])
    expect(pointAt(corner, 0.5)).toEqual([100, 100])
    expect(pointAt(corner, 1)).toEqual([100, 300])
  })

  it('stays where it is when there is no way to go', () => {
    expect(pointAt([[5, 5], [5, 5]], 0.5)).toEqual([5, 5])
  })

  it('rounds a corner without moving the ends or making a jump', () => {
    const round = roundCorners(corner, 20)

    expect(round[0]).toEqual([0, 0])
    expect(round.at(-1)).toEqual([100, 300])
    expect(round).not.toContainEqual([100, 0])
    expect(round.slice(2, -1).every((point, i) => distance(round[i + 1] ?? point, point) < 8)).toBe(true)
  })

  it('knows directions', () => {
    expect(angle([0, 0], [0, 10])).toBe(90)
    expect(angle([10, 0], [0, 0])).toBe(180)
  })
})
