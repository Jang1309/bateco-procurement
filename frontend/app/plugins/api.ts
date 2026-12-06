import { resolveLoginRedirectUrl } from '~/composables/useAuth'
import { getApiStatus } from '~/utils/response'

export default defineNuxtPlugin(() => {
  const config = useRuntimeConfig()
  const auth = useAuth()
  const route = useRoute()
  let refreshing: Promise<void> | null = null
  const requestFetch = useRequestFetch()

  function apiFetch<T>(url: string, options?: Record<string, unknown>): Promise<T> {
    const headers = new Headers(options?.headers as HeadersInit | undefined)
    if (!headers.has('Accept')) {
      headers.set('Accept', 'application/json')
    }
    if (auth.accessToken.value) {
      headers.set('Authorization', `Bearer ${auth.accessToken.value}`)
    }
    const { language } = useAppLanguage()
    headers.set('Accept-Language', language.value === 'en' ? 'en' : 'vi')

    return requestFetch(url, {
      ...options,
      baseURL: config.public.apiBase,
      credentials: config.public.authRefreshHttpOnly ? 'include' : 'same-origin',
      headers
    }) as Promise<T>
  }

  function isLoginRoute() {
    const path = route.path
    return path === '/login' || path.startsWith('/login/')
  }

  async function api<T = unknown>(
    url: string,
    options?: Record<string, unknown>
  ): Promise<T> {
    try {
      return await apiFetch<T>(url, options)
    } catch (err: unknown) {
      if (getApiStatus(err) !== 401 || !auth.canAttemptRefresh.value) {
        throw err
      }
      refreshing ??= auth
        .refresh()
        .then(() => undefined)
        .catch(async () => {
          auth.clearAuth()
          // Do not remount /login — closes bounce loops with gateway auto-SSO.
          if (!isLoginRoute()) {
            // ?redirect= blocks Auth FE auto-SSO last_app (avoids login ↔ procurement spin).
            const bounce = `/login?redirect=${encodeURIComponent(route.fullPath || '/')}`
            const loginUrl = resolveLoginRedirectUrl(bounce)
            if (loginUrl) {
              await navigateTo(loginUrl, { external: true, replace: true })
            } else {
              await navigateTo(bounce, { replace: true })
            }
          }
          throw err
        })
        .finally(() => {
          refreshing = null
        })
      await refreshing
      return apiFetch<T>(url, options)
    }
  }

  return {
    provide: { api }
  }
})
