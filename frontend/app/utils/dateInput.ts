import { CalendarDate, type AnyCalendarDate } from '@internationalized/date'

export function parseDateToCalendar(value: unknown): AnyCalendarDate | null {
  if (value == null || value === '') return null

  const input = String(value).trim()
  const dateOnly = input.match(/^(\d{4})-(\d{2})-(\d{2})$/)
  if (dateOnly) {
    const [, year, month, day] = dateOnly
    return new CalendarDate(Number(year), Number(month), Number(day))
  }

  const date = new Date(input)
  if (Number.isNaN(date.getTime())) return null

  return new CalendarDate(date.getFullYear(), date.getMonth() + 1, date.getDate())
}

export function calendarDateToIso(value: AnyCalendarDate | null | undefined): string {
  if (value == null) return ''
  const y = String(value.year)
  const m = String(value.month).padStart(2, '0')
  const d = String(value.day).padStart(2, '0')
  return `${y}-${m}-${d}`
}
