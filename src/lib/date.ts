const MINUTE = 60 * 1000
const HOUR = 60 * MINUTE
const DAY = 24 * HOUR

/**
 * MODX writes dates as the wall time of its time zone (server_offset_time).
 * skew is how far the clock of the browser is from that wall time: with it the date lands on the browser clock.
 */
export function parseDate(value: string | null | undefined, skew = 0): Date | null {
  const m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2}):(\d{2})/.exec(value ?? '')
  if (!m || m[1] === '0000') {
    return null
  }
  const date = new Date(+m[1], +m[2] - 1, +m[3], +m[4], +m[5], +m[6])

  return new Date(date.getTime() + skew)
}

/** The manager language as a locale for Intl, or the browser one if Intl does not know it */
export function locale(language: string): string | undefined {
  try {
    return Intl.getCanonicalLocales(language)[0]
  } catch {
    return undefined
  }
}

/** A date of the last day relative to now ("5 minutes ago"), an older one as date and time; title has the full date */
export function formatDate(date: Date, now: number, language?: string): { text: string, title: string } {
  const diff = date.getTime() - now
  const title = new Intl.DateTimeFormat(language, { dateStyle: 'full', timeStyle: 'short' }).format(date)
  if (Math.abs(diff) >= DAY) {
    return { text: new Intl.DateTimeFormat(language, { dateStyle: 'medium', timeStyle: 'short' }).format(date), title }
  }
  const relative = new Intl.RelativeTimeFormat(language, { numeric: 'auto' })
  const text = Math.abs(diff) < MINUTE
    ? relative.format(0, 'second')
    : Math.abs(diff) < HOUR
      ? relative.format(Math.trunc(diff / MINUTE), 'minute')
      : relative.format(Math.trunc(diff / HOUR), 'hour')

  return { text, title }
}
