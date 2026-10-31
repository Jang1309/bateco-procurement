import type { AppLocale } from '~/utils/i18n'

export function useAppLanguage() {
  const languageCookie = useCookie<AppLocale>('app-language', { default: () => 'vi' })
  const language = useState<AppLocale>('app-language', () =>
    languageCookie.value === 'en' ? 'en' : 'vi'
  )

  return { language, languageCookie }
}
