import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { isValidRange } from './history-range'

describe('isValidRange', () => {
  beforeEach(() => {
    // Late evening in the app timezone, when the UTC date is already a day ahead.
    vi.useFakeTimers({ now: new Date('2026-09-07T22:00:00-07:00') })
  })

  afterEach(() => {
    vi.useRealTimers()
  })

  it.each([
    { name: 'a single day', from: '2026-09-07', to: '2026-09-07', expected: true },
    { name: 'exactly 366 days', from: '2025-09-07', to: '2026-09-07', expected: true },
    { name: '367 days', from: '2025-09-06', to: '2026-09-07', expected: false },
    { name: 'end before start', from: '2026-09-06', to: '2026-09-05', expected: false },
    { name: 'a future end', from: '2026-09-01', to: '2026-09-30', expected: true },
    { name: '366 days up to today', from: '2025-09-07', to: '2027-09-07', expected: true },
    { name: '367 days up to today', from: '2025-09-06', to: '2027-09-07', expected: false },
    { name: 'a start after today', from: '2026-09-08', to: '2026-09-09', expected: false },
    { name: 'a cleared field', from: '', to: '2026-09-07', expected: false },
    { name: 'a year still being typed', from: '0002-09-07', to: '2026-09-07', expected: false },
  ])('$name is $expected', ({ from, to, expected }) => {
    expect(isValidRange({ from, to })).toBe(expected)
  })
})
