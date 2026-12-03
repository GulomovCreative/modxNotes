import { expect, test } from 'bun:test'
import { formatDate, locale, parseDate } from './date'

test('parseDate reads the MODX format and moves it by the skew', () => {
  expect(parseDate('2026-12-03 10:20:30')?.getTime()).toBe(new Date(2026, 11, 3, 10, 20, 30).getTime())
  expect(parseDate('2026-12-03 10:20:30', 60_000)?.getTime()).toBe(new Date(2026, 11, 3, 10, 21, 30).getTime())
  expect(parseDate('0000-00-00 00:00:00')).toBeNull()
  expect(parseDate(null)).toBeNull()
  expect(parseDate('')).toBeNull()
})

test('formatDate: relative within a day, absolute after it', () => {
  const now = new Date(2026, 11, 3, 12, 0, 0).getTime()
  const at = (minutes: number) => formatDate(new Date(now - minutes * 60_000), now, 'en').text
  expect(at(0)).toBe('now')
  expect(at(5)).toBe('5 minutes ago')
  expect(at(90)).toBe('1 hour ago')
  expect(at(23 * 60)).toBe('23 hours ago')
  expect(at(24 * 60)).toBe(new Intl.DateTimeFormat('en', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(2026, 11, 2, 12)))
  expect(formatDate(new Date(now), now, 'ru').title).toContain('2026')
  expect(formatDate(new Date(now - 5 * 60_000), now, 'ru').text).toBe('5 минут назад')
})

test('locale falls back to the browser one for an unknown language', () => {
  expect(locale('pt-br')).toBe('pt-BR')
  expect(locale('not a language')).toBeUndefined()
})
