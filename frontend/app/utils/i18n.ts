import i18next from 'i18next'
import en from '~/locales/en.json'
import vi from '~/locales/vi.json'

export type AppLocale = 'vi' | 'en'

const LOCALE_BUNDLES: Record<AppLocale, typeof vi> = { vi, en }

/** Synchronous copy for first-paint UI before i18next-vue is ready. */
export function pickLocaleString(lng: AppLocale, key: string): string {
  const parts = key.split('.')
  let cursor: unknown = LOCALE_BUNDLES[lng]

  for (const part of parts) {
    if (cursor == null || typeof cursor !== 'object') {
      return key
    }
    cursor = (cursor as Record<string, unknown>)[part]
  }

  return typeof cursor === 'string' ? cursor : key
}

const DEFAULT_INTL_LOCALE: Record<AppLocale, string> = {
  vi: 'vi-VN',
  en: 'en-US'
}

type I18nFormatter = {
  format: (value: unknown, format: string, lng: string, options?: Record<string, unknown>) => string
}

function getI18nFormatter(): I18nFormatter | null {
  if (!i18next.isInitialized) return null
  return i18next.services.formatter as I18nFormatter | undefined ?? null
}

export function resolveAppLocale(): AppLocale {
  if (i18next.isInitialized) {
    return i18next.language === 'en' ? 'en' : 'vi'
  }
  return 'vi'
}

export function resolveIntlLocale(explicit?: string): string {
  if (explicit) return explicit
  if (i18next.isInitialized && i18next.exists('format.intlLocale')) {
    return String(i18next.t('format.intlLocale'))
  }
  return DEFAULT_INTL_LOCALE[resolveAppLocale()]
}

export function i18nFormatNumber(value: number, locale?: string): string {
  const lng = resolveIntlLocale(locale)
  const formatter = getI18nFormatter()
  if (!formatter) {
    return new Intl.NumberFormat(lng).format(value)
  }
  return formatter.format(value, 'number', lng, {})
}

export function i18nFormatDateTime(value: Date, locale?: string): string {
  const lng = resolveIntlLocale(locale)
  const formatter = getI18nFormatter()
  if (!formatter) {
    return new Intl.DateTimeFormat(lng).format(value)
  }
  return formatter.format(value, 'datetime', lng, {})
}

export async function setupI18next(initialLng: AppLocale) {
  if (i18next.isInitialized) {
    await i18next.changeLanguage(initialLng)
    return i18next
  }

  await i18next.init({
    lng: initialLng,
    fallbackLng: 'vi',
    interpolation: { escapeValue: false },
    resources: {
      vi: { translation: vi },
      en: { translation: en }
    }
  })

  return i18next
}

export { i18next }
