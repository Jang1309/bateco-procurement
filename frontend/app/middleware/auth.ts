import { getRequestHeader, setCookie } from 'h3'
import { getApiStatus } from '~/utils/response'
import { isLoginOriginInstance, resolveLoginRedirectUrl } from '~/composables/useAuth'
import { requiredModuleForPath } from '~/utils/routeAccess'

export default defineNuxtRouteMiddleware(async (to) => {
  const auth = useAuth()
  const ssoCode = typeof to.query.code === 'string' ? to.query.code.trim() : ''

  // Legacy `/?code=` → Nitro `/sso/callback` (exchange + HTML overlay + SSR handoff).
  if (to.path === '/' && ssoCode) {
    return navigateTo(
      { path: '/sso/callback', query: to.query },
      { replace: true, external: true }
    )
  }

  /**
   * Login Gateway: không chạy shell app ở đây.
   * `/` và mọi route protected → `/login` (không ?select=1) để resume last_app / auto-SSO.
   * ?select=1 chỉ dùng khi chủ động đổi hệ thống (sidebar) — sẽ xoá last_app.
   */
  if (isLoginOriginInstance()) {
    if (to.path === '/login' || to.path.startsWith('/login/')) {
      return
    }
    return navigateTo({ path: '/login' }, { replace: true })
  }

  /**
   * Không có session app → về gateway /login kèm ?redirect=.
   * Query redirect chặn auto-SSO last_app (tránh vòng login ↔ procurement khi /me hoặc SSO callback fail).
   */
  function goToLoginGateway() {
    const path = to.fullPath || '/'
    if (import.meta.server && path.startsWith('/') && !path.startsWith('//') && !path.includes('://')) {
      const event = useRequestEvent()
      if (event) {
        setCookie(event, 'procurement_return', path, {
          httpOnly: true,
          secure: Boolean(useRuntimeConfig().authCookieSecure),
          sameSite: 'lax',
          path: '/',
          maxAge: 600
        })
      }
    }
    const bounce = `/login?redirect=${encodeURIComponent(path)}`
    const external = resolveLoginRedirectUrl(bounce)
    if (external) {
      return navigateTo(external, { external: true, replace: true })
    }
    return navigateTo(bounce, { replace: true })
  }

  function requestHasAppAuthCookie(): boolean {
    if (import.meta.client) {
      // HttpOnly cookies are invisible to document.cookie — assume possible session
      // only when we already have a JS hint / user from a prior attempt on this tab.
      return Boolean(auth.user.value || auth.hasRefreshSession.value)
    }
    const event = useRequestEvent()
    if (!event) return false
    const cookie = getRequestHeader(event, 'cookie') || ''
    return /(?:^|;\s*)(access_token|refresh_token)=/.test(cookie)
  }

  /**
   * /me first. Refresh only on client after 401 — never rotate tokens on SSR
   * (Set-Cookie often not applied to browser → client refresh fails → false picker bounce).
   */
  async function ensureAuthenticated(): Promise<boolean> {
    if (auth.user.value) {
      return true
    }

    try {
      await auth.fetchMe()
      return true
    } catch (err: unknown) {
      const status = getApiStatus(err)
      // Non-auth errors (5xx, network): on SSR defer if cookies exist; on client still try refresh.
      if (status !== undefined && status !== 401) {
        if (import.meta.server) {
          return false
        }
        // Client: still attempt refresh for ambiguous gateway/proxy errors.
      }
    }

    if (import.meta.server) {
      return false
    }

    if (!auth.canAttemptRefresh.value) {
      return false
    }

    try {
      await auth.refresh()
      await auth.fetchMe()
      return true
    } catch {
      auth.clearAuth()
      return false
    }
  }

  if (!(await ensureAuthenticated())) {
    // Có cookie app trên SSR nhưng /me chưa OK → để client refresh (không chặn vào hệ thống).
    if (import.meta.server && requestHasAppAuthCookie()) {
      return
    }
    // Không có session app → /login (giữ last_app), không ?select=1.
    return goToLoginGateway()
  }

  const supplierAllowedPaths = ['/supplier', '/account-settings']
  const isSupplierAllowed = supplierAllowedPaths.some(p => to.path === p || to.path.startsWith(`${p}/`))

  if (auth.user.value?.type === 'supplier' && !isSupplierAllowed) {
    return navigateTo('/supplier')
  }

  const isInternalLike
    = auth.user.value?.type === 'internal' || auth.user.value?.type === 'other'

  if (isInternalLike && to.path.startsWith('/supplier')) {
    return navigateTo('/')
  }

  if (isInternalLike) {
    const requiredModule = requiredModuleForPath(to.path)
    if (requiredModule && !auth.hasModule(requiredModule)) {
      return navigateTo('/', { replace: true })
    }
  }
})
