import { addDays, todayInAppTimezone } from '@/lib/format'

export interface DateRange {
  from: string
  to: string
}

const DATE_PATTERN = /^\d{4}-\d{2}-\d{2}$/
const MAX_DAYS = 366

export function defaultRange(): DateRange {
  const today = todayInAppTimezone()
  return { from: addDays(today, -6), to: today }
}

/** Date inputs emit half-typed values, so the range is checked before it is requested. */
export function isValidRange({ from, to }: DateRange): boolean {
  if (!DATE_PATTERN.test(from) || !DATE_PATTERN.test(to)) return false

  // The API stops a later end date at today, so the limits apply to what is left.
  const today = todayInAppTimezone()
  const lastDay = to > today ? today : to
  const days = (Date.parse(lastDay) - Date.parse(from)) / 86_400_000 + 1
  return days >= 1 && days <= MAX_DAYS
}
