import { afterEach, describe, expect, it, vi } from 'vitest'
import { defaultTimeOn, isoToLocal, nowLocal } from './datetime'

afterEach(() => {
  vi.useRealTimers()
})

describe('nowLocal', () => {
  it.each([
    { name: 'summer time', now: '2026-07-02T21:37:00Z', expected: '2026-07-02T14:37' },
    { name: 'winter time', now: '2026-01-05T17:03:00Z', expected: '2026-01-05T09:03' },
    { name: 'a UTC date a day ahead', now: '2026-09-07T07:05:00Z', expected: '2026-09-07T00:05' },
  ])('returns the app timezone minute in $name', ({ now, expected }) => {
    vi.useFakeTimers({ now: new Date(now) })
    expect(nowLocal()).toBe(expected)
  })
})

describe('isoToLocal', () => {
  it('keeps the time the list shows, whatever timezone the browser is in', () => {
    expect(isoToLocal('2026-09-05T12:30:00-07:00')).toBe('2026-09-05T12:30')
  })
})

describe('defaultTimeOn', () => {
  it.each([
    { name: 'now for today', date: '2026-09-07', expected: '2026-09-07T08:15' },
    { name: 'noon for a past day', date: '2026-09-05', expected: '2026-09-05T12:00' },
  ])('is $name', ({ date, expected }) => {
    vi.useFakeTimers({ now: new Date('2026-09-07T15:15:00Z') })
    expect(defaultTimeOn(date)).toBe(expected)
  })
})
