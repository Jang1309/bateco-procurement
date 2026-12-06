/**
 * Same-origin `/api/**` BFF proxy.
 * - Reads HttpOnly access_token cookie → Authorization: Bearer
 * - Forwards refresh cookie / body to Laravel
 * - On auth responses, stores access_token in HttpOnly cookie and strips secrets from JSON
 */
import {
  appendResponseHeader,
  getCookie,
  getQuery,
  getRequestHeader,
  getRequestURL,
  readRawBody,
  sendStream,
  setResponseHeader,
  setResponseStatus,
  type H3Event
} from 'h3'
import {
  ACCESS_COOKIE,
  GATEWAY_COOKIE,
  REFRESH_COOKIE,
  clearAuthCookies,
  clearGatewayCookie,
  getAccessTokenFromCookie,
  maxAgeFromExpiresAt,
  readSetCookieValue,
  setAuthCookies,
  setCookieName
} from '../../utils/authCookies'
import { getBackendBaseUrlFor } from '../../utils/backendApi'

type JsonRecord = Record<string, unknown>

function isRecord(value: unknown): value is JsonRecord {
  return typeof value === 'object' && value !== null && !Array.isArray(value)
}

function shouldCaptureTokens(path: string): boolean {
  return (
    path === 'auth/login'
    || path === 'auth/refresh'
    || path === 'auth/sso/verify-code'
    || path.endsWith('/auth/login')
    || path.endsWith('/auth/refresh')
  )
}

function shouldClearOnLogout(path: string): boolean {
  return (
    path === 'auth/logout'
    || path === 'auth/logout-all'
    || path === 'auth/leave-app'
    || path.endsWith('/auth/logout')
    || path.endsWith('/auth/logout-all')
    || path.endsWith('/auth/leave-app')
  )
}

function toFetchBody(value: Buffer | string | undefined): BodyInit | undefined {
  if (typeof value === 'string' || value === undefined) return value
  const copy = new ArrayBuffer(value.byteLength)
  new Uint8Array(copy).set(value)
  return new Uint8Array(copy)
}

/** Full logout ends the shared gateway cookie. leave-app must keep it. */
function shouldClearGateway(path: string): boolean {
  return (
    path === 'auth/logout'
    || path === 'auth/logout-all'
    || path === 'auth/gateway/logout'
    || path.endsWith('/auth/logout')
    || path.endsWith('/auth/logout-all')
    || path.endsWith('/auth/gateway/logout')
  )
}

export default defineEventHandler(async (event) => {
  const param = event.context.params?.path
  const subPath = Array.isArray(param) ? param.join('/') : String(param || '')
  if (!subPath) {
    setResponseStatus(event, 404)
    return { message: 'Not found' }
  }

  const backendBase = getBackendBaseUrlFor(subPath)
  const target = new URL(`${backendBase}/${subPath}`)

  // Preserve query string
  const query = getQuery(event)
  for (const [key, value] of Object.entries(query)) {
    if (value === undefined || value === null) continue
    if (Array.isArray(value)) {
      for (const item of value) target.searchParams.append(key, String(item))
    } else {
      target.searchParams.set(key, String(value))
    }
  }

  const method = event.method || 'GET'
  const accessToken = getAccessTokenFromCookie(event)
  const refreshToken = getCookie(event, REFRESH_COOKIE)
  const gatewayToken = getCookie(event, GATEWAY_COOKIE)
  const loginOrigin = isLoginOrigin(event)

  const headers: Record<string, string> = {
    Accept: getRequestHeader(event, 'accept') || 'application/json'
  }

  const contentType = getRequestHeader(event, 'content-type')
  if (contentType) headers['Content-Type'] = contentType

  const acceptLanguage = getRequestHeader(event, 'accept-language')
  if (acceptLanguage) headers['Accept-Language'] = acceptLanguage

  if (accessToken) {
    headers.Authorization = `Bearer ${accessToken}`
  }

  // Prefer FE HttpOnly refresh cookie when Laravel body omits it.
  let body: Buffer | string | undefined
  if (method !== 'GET' && method !== 'HEAD') {
    // false = Buffer; default 'utf8' corrupts binary multipart uploads (xls/xlsx/images)
    const raw = await readRawBody(event, false)
    if (raw) {
      if (
        (subPath === 'auth/refresh' || subPath.endsWith('/auth/refresh'))
        && refreshToken
        && contentType?.includes('application/json')
      ) {
        try {
          const parsed = JSON.parse(raw.toString('utf8')) as JsonRecord
          if (!parsed.refresh_token) {
            parsed.refresh_token = refreshToken
          }
          body = JSON.stringify(parsed)
          headers['Content-Type'] = 'application/json'
        } catch {
          body = raw
        }
      } else {
        body = raw
      }
    } else if (
      (subPath === 'auth/refresh' || subPath.endsWith('/auth/refresh'))
      && refreshToken
    ) {
      body = JSON.stringify({ refresh_token: refreshToken })
      headers['Content-Type'] = 'application/json'
    }
  }

  // Always forward gateway + app cookies. Replacing Cookie with only access/refresh
  // dropped bateco_gateway on same-host multi-port deploys (login:8386 / app:8387).
  const cookieHeader = [
    gatewayToken ? `${GATEWAY_COOKIE}=${gatewayToken}` : null,
    accessToken ? `${ACCESS_COOKIE}=${accessToken}` : null,
    refreshToken ? `${REFRESH_COOKIE}=${refreshToken}` : null
  ].filter(Boolean).join('; ')
  if (cookieHeader) {
    headers.Cookie = cookieHeader
  }

  const upstream = await fetch(target.toString(), {
    method,
    headers,
    body: toFetchBody(body),
    redirect: 'manual'
  })

  // Keep gateway Set-Cookie only on the login origin (Max-Age 3/30 days).
  // Supplier shares that host cookie and must not rewrite it. Refresh is re-set at Path=/.
  const getSetCookie = upstream.headers.getSetCookie?.bind(upstream.headers)
  const setCookies = typeof getSetCookie === 'function' ? getSetCookie() : []
  let refreshFromCookie: string | null = null
  for (const cookie of setCookies) {
    const name = setCookieName(cookie)
    if (name === REFRESH_COOKIE) {
      refreshFromCookie = readSetCookieValue(cookie, REFRESH_COOKIE) ?? refreshFromCookie
      continue
    }
    if (name === GATEWAY_COOKIE) {
      if (loginOrigin) appendResponseHeader(event, 'set-cookie', cookie)
      continue
    }
    appendResponseHeader(event, 'set-cookie', cookie)
  }

  setResponseStatus(event, upstream.status)

  const responseType = upstream.headers.get('content-type') || ''
  if (responseType) {
    setResponseHeader(event, 'content-type', responseType)
  }
  const disposition = upstream.headers.get('content-disposition')
  if (disposition) {
    setResponseHeader(event, 'content-disposition', disposition)
  }
  // Only for streamed (non-JSON) bodies passed through unchanged. JSON is re-serialized
  // below, fetch() decodes gzip, and a missing header must not become `content-length: 0`.
  const rawLength = upstream.headers.get('content-length')
  if (
    rawLength !== null
    && /^\d+$/.test(rawLength.trim())
    && !responseType.includes('application/json')
    && !upstream.headers.get('content-encoding')
  ) {
    setResponseHeader(event, 'content-length', Number(rawLength))
  }
  const cacheControl = upstream.headers.get('cache-control')
  if (cacheControl) {
    setResponseHeader(event, 'cache-control', cacheControl)
  }

  if (shouldClearOnLogout(subPath) && upstream.ok) {
    clearAuthCookies(event)
  }

  if (!loginOrigin && shouldClearGateway(subPath) && upstream.ok) {
    clearGatewayCookie(event)
  }

  if (responseType.includes('application/json')) {
    const json = await upstream.json().catch(() => null)

    if (upstream.ok && shouldCaptureTokens(subPath) && isRecord(json)) {
      const access = json.access_token
      if (typeof access === 'string' && access.length > 0) {
        setAuthCookies(event, {
          accessToken: access,
          refreshToken: typeof json.refresh_token === 'string' && json.refresh_token.length > 0
            ? json.refresh_token
            : refreshFromCookie,
          accessMaxAge: maxAgeFromExpiresAt(
            typeof json.expires_at === 'string' ? json.expires_at : null
          ),
          refreshMaxAge: maxAgeFromExpiresAt(
            typeof json.refresh_expires_at === 'string' ? json.refresh_expires_at : null
          )
        })
        delete json.access_token
        delete json.refresh_token
      }
    }

    return json
  }

  if (!upstream.body) {
    return null
  }

  return sendStream(event, upstream.body)
})

function isLoginOrigin(event: H3Event): boolean {
  const loginUrl = String(useRuntimeConfig(event).public.loginUrl || '').replace(/\/+$/, '')
  if (!loginUrl) return true
  try {
    return getRequestURL(event).origin === new URL(loginUrl).origin
  } catch {
    return true
  }
}
