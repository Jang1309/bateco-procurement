import type { H3Event } from 'h3'
import { deleteCookie, getCookie, setCookie } from 'h3'

/** HttpOnly session cookies — never readable from browser JS. */
export const ACCESS_COOKIE = 'access_token'
export const REFRESH_COOKIE = 'refresh_token'
/** Laravel refresh cookie path. Must not be forwarded or it collides with Path=/. */
export const LEGACY_REFRESH_PATH = '/api'
export const GATEWAY_COOKIE = 'bateco_gateway'

export type AuthTokenPayload = {
  accessToken: string
  refreshToken?: string | null
  /** Seconds until access expiry */
  accessMaxAge?: number
  /** Seconds until refresh expiry */
  refreshMaxAge?: number
}

function baseCookieOptions(event: H3Event, maxAge?: number) {
  const config = useRuntimeConfig(event)

  return {
    httpOnly: true as const,
    secure: Boolean(config.authCookieSecure),
    sameSite: 'lax' as const,
    path: '/',
    ...(typeof maxAge === 'number' && maxAge > 0 ? { maxAge } : {})
  }
}

export function getAccessTokenFromCookie(event: H3Event): string | null {
  const value = getCookie(event, ACCESS_COOKIE)
  return value && value.trim() !== '' ? value : null
}

export function getRefreshTokenFromCookie(event: H3Event): string | null {
  const value = getCookie(event, REFRESH_COOKIE)
  return value && value.trim() !== '' ? value : null
}

export function setAuthCookies(event: H3Event, tokens: AuthTokenPayload): void {
  setCookie(event, ACCESS_COOKIE, tokens.accessToken, baseCookieOptions(event, tokens.accessMaxAge ?? 60 * 60))

  if (tokens.refreshToken) {
    setCookie(
      event,
      REFRESH_COOKIE,
      tokens.refreshToken,
      baseCookieOptions(event, tokens.refreshMaxAge ?? 60 * 60 * 24 * 30)
    )
    // Drop Laravel's Path=/api copy so /api requests send only the Path=/ cookie.
    clearLegacyRefreshCookie(event)
  }
}

export function clearAuthCookies(event: H3Event): void {
  const opts = baseCookieOptions(event)
  deleteCookie(event, ACCESS_COOKIE, { path: opts.path, secure: opts.secure, sameSite: opts.sameSite })
  deleteCookie(event, REFRESH_COOKIE, { path: opts.path, secure: opts.secure, sameSite: opts.sameSite })
  clearLegacyRefreshCookie(event)
}

export function clearLegacyRefreshCookie(event: H3Event): void {
  const opts = baseCookieOptions(event)
  deleteCookie(event, REFRESH_COOKIE, {
    path: LEGACY_REFRESH_PATH,
    secure: opts.secure,
    sameSite: opts.sameSite
  })
}

export function clearGatewayCookie(event: H3Event): void {
  const opts = baseCookieOptions(event)
  deleteCookie(event, GATEWAY_COOKIE, {
    path: '/',
    secure: opts.secure,
    sameSite: opts.sameSite
  })
}

/** First `name=value` pair. Empty or Max-Age<=0 means the cookie is being cleared. */
export function readSetCookieValue(setCookie: string, name: string): string | null {
  const parts = setCookie.split(';')
  const first = (parts[0] ?? '').trim()
  const eq = first.indexOf('=')
  if (eq < 0) return null
  if (first.slice(0, eq).trim() !== name) return null

  const maxAgePart = parts.find(part => part.trim().toLowerCase().startsWith('max-age='))
  if (maxAgePart) {
    const maxAge = Number(maxAgePart.split('=')[1])
    if (Number.isFinite(maxAge) && maxAge <= 0) return null
  }

  const value = first.slice(eq + 1).trim()
  if (!value) return null
  try {
    return decodeURIComponent(value)
  } catch {
    return value
  }
}

export function setCookieName(setCookie: string): string {
  const first = (setCookie.split(';')[0] ?? '').trim()
  const eq = first.indexOf('=')
  return (eq < 0 ? first : first.slice(0, eq)).trim()
}

/** Parse ISO expiry to maxAge seconds from now (floor at 60s). */
export function maxAgeFromExpiresAt(expiresAt: string | undefined | null): number | undefined {
  if (!expiresAt) return undefined
  const ms = Date.parse(expiresAt) - Date.now()
  if (!Number.isFinite(ms)) return undefined
  return Math.max(60, Math.floor(ms / 1000))
}
