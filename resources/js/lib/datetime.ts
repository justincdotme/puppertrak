import { APP_TIMEZONE, todayInAppTimezone } from '@/lib/format'

// Forms show and send wall-clock time in the app's timezone, the same one the
// lists display, so a browser in another timezone cannot shift an entry onto
// the wrong day. The API reads a value with no offset as app-local.
const appClock = new Intl.DateTimeFormat('en-GB', {
  timeZone: APP_TIMEZONE,
  hour: '2-digit',
  minute: '2-digit',
  hourCycle: 'h23',
})

export const todayAtLocal = (time: string): string => `${todayInAppTimezone()}T${time}`

export const nowLocal = (): string => todayAtLocal(appClock.format(new Date()))

export const isoToLocal = (iso: string): string => iso.slice(0, 16)

/** Starting value for an entry added to a day: now for today, noon for a past day. */
export const defaultTimeOn = (date: string): string =>
  date === todayInAppTimezone() ? nowLocal() : `${date}T12:00`
