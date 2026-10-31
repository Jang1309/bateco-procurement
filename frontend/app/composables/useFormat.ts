import { computed } from 'vue'
import { useTranslation } from 'i18next-vue'
import { i18nFormatDateTime, i18nFormatNumber, resolveIntlLocale } from '~/utils/i18n'

type NumberInput = number | string | null | undefined

function isDigitSegments(segments: string[]): boolean {
  return segments.every(s => /^\d+$/.test(s))
}

function isViStyleDotGrouping(raw: string): boolean {
  const parts = raw.split('.')
  if (!isDigitSegments(parts) || parts.length < 2) return false

  if (parts.length === 2) {
    const first = parts[0]
    const last = parts[1]
    if (first === undefined || last === undefined) return false
    return last.length === 3 && first.length <= 3
  }

  const head = parts[0]
  if (head === undefined || head.length > 3) return false
  return parts.slice(1).every(p => p.length === 3)
}

function isEnStyleCommaGrouping(raw: string): boolean {
  const parts = raw.split(',')
  if (!isDigitSegments(parts) || parts.length < 2) return false
  const head = parts[0]
  if (head === undefined || head.length > 3) return false
  return parts.slice(1).every(p => p.length === 3)
}

export function parseLocaleNumber(value: NumberInput, locale?: string): number | null {
  if (value === null || value === undefined || value === '') return null
  if (typeof value === 'number') return Number.isFinite(value) ? value : null

  const raw = String(value).trim().replace(/\s/g, '')
  if (!raw) return null

  if (/^-?\d+$/.test(raw)) {
    const plain = Number(raw)
    return Number.isFinite(plain) ? plain : null
  }

  const lng = resolveIntlLocale(locale)
  const formatParts = new Intl.NumberFormat(lng).formatToParts(1234567.89)
  const groupSep = formatParts.find(p => p.type === 'group')?.value
  const decimalSep = formatParts.find(p => p.type === 'decimal')?.value ?? '.'

  const hasDot = raw.includes('.')
  const hasComma = raw.includes(',')

  if (groupSep === '.' && decimalSep === ',') {
    if (hasComma) {
      const normalized = raw.replace(/\./g, '').replace(',', '.')
      const n = Number(normalized)
      return Number.isFinite(n) ? n : null
    }
    if (hasDot) {
      if (isViStyleDotGrouping(raw)) {
        const n = Number(raw.replace(/\./g, ''))
        return Number.isFinite(n) ? n : null
      }
      const n = Number(raw)
      return Number.isFinite(n) ? n : null
    }
  }

  if (groupSep === ',' && decimalSep === '.') {
    if (hasComma && !hasDot && isEnStyleCommaGrouping(raw)) {
      const n = Number(raw.replace(/,/g, ''))
      return Number.isFinite(n) ? n : null
    }
    if (hasDot) {
      const n = Number(raw)
      return Number.isFinite(n) ? n : null
    }
  }

  let normalized = raw
  if (groupSep) {
    normalized = normalized.split(groupSep).join('')
  }
  if (decimalSep && decimalSep !== '.') {
    const lastDecimal = normalized.lastIndexOf(decimalSep)
    if (lastDecimal >= 0) {
      normalized = `${normalized.slice(0, lastDecimal).replace(decimalSep, '')}.${normalized.slice(lastDecimal + decimalSep.length)}`
    }
  }

  const num = Number(normalized)
  return Number.isFinite(num) ? num : null
}

function parseNumericInput(value: NumberInput): number | null {
  return parseLocaleNumber(value)
}

function parseDateInput(value: unknown): Date | null {
  if (value == null || value === '') return null

  const input = String(value).trim()
  const dateOnly = input.match(/^(\d{4})-(\d{2})-(\d{2})$/)
  if (dateOnly) {
    const [, year, month, day] = dateOnly
    return new Date(Number(year), Number(month) - 1, Number(day))
  }

  const parsed = new Date(input)
  return Number.isNaN(parsed.getTime()) ? null : parsed
}

export function formatNumber(value: NumberInput, emptyValue = ''): string {
  const num = parseNumericInput(value)
  if (num == null) return emptyValue
  return i18nFormatNumber(num)
}

const DATETIME_WITH_SECONDS: Intl.DateTimeFormatOptions = {
  year: 'numeric',
  month: '2-digit',
  day: '2-digit',
  hour: '2-digit',
  minute: '2-digit',
  second: '2-digit'
}

export function formatDate(value: unknown, emptyValue = ''): string {
  if (value == null || value === '') return emptyValue

  const parsed = parseDateInput(value)
  if (!parsed) return String(value).trim() || emptyValue

  return i18nFormatDateTime(parsed)
}

export function formatDateTime(value: unknown, emptyValue = ''): string {
  if (value == null || value === '') return emptyValue

  const parsed = parseDateInput(value)
  if (!parsed) return String(value).trim() || emptyValue

  return new Intl.DateTimeFormat(resolveIntlLocale(), DATETIME_WITH_SECONDS).format(parsed)
}

export function useFormat() {
  const { i18next } = useTranslation()

  const intlLocale = computed(() => {
    void i18next.language
    return resolveIntlLocale()
  })

  return {
    intlLocale,
    formatNumber: (value: NumberInput, emptyValue = '') => {
      void intlLocale.value
      const num = parseNumericInput(value)
      if (num == null) return emptyValue
      return i18nFormatNumber(num, intlLocale.value)
    },
    formatDate: (value: unknown, emptyValue = '') => {
      void intlLocale.value
      if (value == null || value === '') return emptyValue
      const parsed = parseDateInput(value)
      if (!parsed) return String(value).trim() || emptyValue
      return i18nFormatDateTime(parsed, intlLocale.value)
    },
    formatDateTime: (value: unknown, emptyValue = '') => {
      void intlLocale.value
      if (value == null || value === '') return emptyValue
      const parsed = parseDateInput(value)
      if (!parsed) return String(value).trim() || emptyValue
      return new Intl.DateTimeFormat(intlLocale.value, DATETIME_WITH_SECONDS).format(parsed)
    }
  }
}
