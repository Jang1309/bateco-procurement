/**
 * GET /sso/callback?code=… — Nitro-only (no Vue page).
 * Same lifecycle as B-Office/Portal: Gateway hard-navs here → verify →
 * Html overlay → location.replace → SSR destination (/ or /supplier).
 *
 * Safety: if this route is hit on the Login Gateway host, 302 to Procurement origin
 * (mis-seeded callback_url). Normal path uses PROCUREMENT_URL/sso/callback directly.
 */
import {
  appendResponseHeader,
  deleteCookie,
  getCookie,
  getQuery,
  getRequestURL,
  sendRedirect,
  setHeader
} from 'h3'
import {
  GATEWAY_COOKIE,
  REFRESH_COOKIE,
  clearAuthCookies,
  maxAgeFromExpiresAt,
  readSetCookieValue,
  setAuthCookies,
  setCookieName
} from '../../utils/authCookies'
import { getBackendBaseUrl, getSsoClientId } from '../../utils/backendApi'

type VerifySuccess = {
  access_token?: string
  refresh_token?: string
  expires_at?: string
  refresh_expires_at?: string
  user?: { type?: string }
}

type AppTheme = {
  code: 'procurement' | 'boffice' | 'portal' | 'admin'
  /** Spinner / accent (matches system picker cards) */
  accent: string
  accentSoft: string
  title: string
}

/** Same accents as `.auth-system-card--*` / portal cards. */
const APP_THEMES: Record<string, AppTheme> = {
  procurement: {
    code: 'procurement',
    accent: '#10b981',
    accentSoft: '#34d399',
    title: '#14532d'
  },
  boffice: {
    code: 'boffice',
    accent: '#fb923c',
    accentSoft: '#c2410c',
    title: '#9a3412'
  },
  admin: {
    code: 'admin',
    accent: '#a855f7',
    accentSoft: '#7e22ce',
    title: '#6b21a8'
  },
  portal: {
    code: 'portal',
    accent: '#3b82f6',
    accentSoft: '#005bba',
    title: '#005bba'
  }
}

function safeOrigin(url: string): string | null {
  if (!url) return null
  try {
    return new URL(url).origin
  } catch {
    return null
  }
}

function loginFailedUrl(): string {
  const config = useRuntimeConfig()
  const loginBase = String(config.public.loginUrl || '').replace(/\/+$/, '')
  // ?redirect= blocks Auth FE auto-SSO last_app (avoids login ↔ procurement spin).
  const path = '/login?error=sso_failed&redirect=%2F'
  return loginBase ? `${loginBase}${path}` : path
}

function resolveAppTheme(): AppTheme {
  const config = useRuntimeConfig()
  const code = String(config.public.appCode || 'procurement').trim().toLowerCase()
  return APP_THEMES[code] ?? APP_THEMES.procurement!
}

function resolvePostLoginPath(userType: string | undefined): string {
  if (userType === 'supplier') return '/supplier'
  if (userType === 'internal' || userType === 'other') return '/'
  return '/login?error=sso_failed'
}

function safeReturnPath(value: string | undefined): string | null {
  if (!value || value.length > 512) return null
  let decoded: string
  try {
    decoded = decodeURIComponent(value)
    if (decodeURIComponent(decoded) !== decoded) return null
  } catch {
    return null
  }
  if (!decoded.startsWith('/') || decoded.startsWith('//') || decoded.includes('\\') || decoded.includes('://') || decoded.includes('..')) return null
  if (decoded.includes('%') || /\s/.test(decoded)) return null
  for (let index = 0; index < decoded.length; index += 1) {
    if (decoded.charCodeAt(index) < 32) return null
  }
  return decoded
}

function escapeHtml(value: string): string {
  return value
    .replace(/&/g, '&amp;')
    .replace(/"/g, '&quot;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
}

/**
 * Matches `.auth-portal__page-bg` + gateway loading panel.
 * Background image served by GET /sso/portal-bg (same asset as system picker).
 */
function renderOverlayHtml(destination: string, theme: AppTheme, lang: 'vi' | 'en'): string {
  const title = lang === 'en' ? 'Signing in' : 'Đang đăng nhập'
  const message = lang === 'en' ? 'Verifying, please wait a moment...' : 'Đang xác thực, vui lòng đợi trong giây lát...'
  const destJs = JSON.stringify(destination)
  const destAttr = escapeHtml(destination)

  return `<!DOCTYPE html>
<html lang="${lang}">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>${title}</title>
  <noscript><meta http-equiv="refresh" content="0;url=${destAttr}" /></noscript>
  <style>
    :root {
      --sso-accent: ${theme.accent};
      --sso-accent-soft: ${theme.accentSoft};
      --sso-title: ${theme.title};
    }
    html, body { height: 100%; margin: 0; }
    body {
      position: relative;
      display: flex;
      align-items: center;
      justify-content: center;
      font-family: system-ui, -apple-system, "Segoe UI", sans-serif;
      color: #0f172a;
      overflow: hidden;
      background: #f8fafc;
    }
    /* Same composition as .auth-portal__page-bg (system picker) */
    .page-bg {
      pointer-events: none;
      position: absolute;
      inset: 0;
      z-index: 0;
      background:
        linear-gradient(
          180deg,
          rgb(255 255 255 / 92%) 0%,
          rgb(248 250 252 / 78%) 42%,
          rgb(241 245 249 / 62%) 100%
        ),
        url("/sso/portal-bg") center / cover no-repeat;
    }
    .panel {
      position: relative;
      z-index: 1;
      width: min(100% - 2rem, 26rem);
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 0.75rem;
      text-align: center;
      padding: 1.75rem 2rem;
      border-radius: 1rem;
      border: 1px solid rgb(15 23 42 / 8%);
      background: rgb(255 255 255 / 78%);
      box-shadow: 0 12px 40px rgb(15 23 42 / 10%);
      backdrop-filter: blur(10px);
    }
    .spinner {
      width: 3.25rem;
      height: 3.25rem;
      border-radius: 50%;
      border: 3px solid color-mix(in srgb, var(--sso-accent) 22%, #e2e8f0);
      border-top-color: var(--sso-accent);
      animation: spin 0.7s linear infinite;
    }
    @keyframes spin { to { transform: rotate(360deg); } }
    h1 {
      margin: 0;
      font-size: 1.125rem;
      font-weight: 600;
      letter-spacing: -0.01em;
      color: var(--sso-title);
    }
    p {
      margin: 0;
      font-size: 0.875rem;
      line-height: 1.5;
      color: #64748b;
    }
  </style>
</head>
<body data-app="${theme.code}">
  <div class="page-bg" aria-hidden="true"></div>
  <div class="panel" aria-busy="true" aria-live="polite">
    <div class="spinner" aria-hidden="true"></div>
    <h1>${title}</h1>
    <p>${message}</p>
  </div>
  <script>
    window.location.replace(${destJs});
  </script>
</body>
</html>`
}

export default defineEventHandler(async (event) => {
  const config = useRuntimeConfig()
  const requestUrl = getRequestURL(event)
  const loginOrigin = safeOrigin(String(config.public.loginUrl || ''))
  const procurementBase = String(config.public.procurementUrl || '').replace(/\/+$/, '')
  const theme = resolveAppTheme()

  if (loginOrigin && requestUrl.origin === loginOrigin && procurementBase) {
    return sendRedirect(
      event,
      `${procurementBase}${requestUrl.pathname}${requestUrl.search}`,
      302
    )
  }

  const query = getQuery(event)
  const code = typeof query.code === 'string' ? query.code.trim() : ''
  if (!code) {
    clearAuthCookies(event)
    return sendRedirect(event, loginFailedUrl(), 302)
  }

  let backendBase: string
  try {
    backendBase = getBackendBaseUrl()
  } catch {
    clearAuthCookies(event)
    return sendRedirect(event, loginFailedUrl(), 302)
  }

  const clientId = getSsoClientId()

  try {
    const upstream = await $fetch.raw(`${backendBase}/auth/sso/verify-code`, {
      method: 'POST',
      headers: {
        'Accept': 'application/json',
        'Content-Type': 'application/json'
      },
      body: {
        code,
        client_id: clientId
      }
    })

    const setCookies
      = typeof upstream.headers.getSetCookie === 'function'
        ? upstream.headers.getSetCookie()
        : []
    let refreshFromCookie: string | null = null
    for (const cookie of setCookies) {
      const name = setCookieName(cookie)
      if (name === REFRESH_COOKIE) {
        refreshFromCookie = readSetCookieValue(cookie, REFRESH_COOKIE) ?? refreshFromCookie
        continue
      }
      if (name === GATEWAY_COOKIE) continue
      appendResponseHeader(event, 'set-cookie', cookie)
    }

    const data = (upstream._data ?? {}) as VerifySuccess
    const accessToken = data.access_token
    const userType = data.user?.type

    if (!accessToken || typeof accessToken !== 'string') {
      clearAuthCookies(event)
      return sendRedirect(event, loginFailedUrl(), 302)
    }

    if (userType !== 'internal' && userType !== 'other' && userType !== 'supplier') {
      clearAuthCookies(event)
      return sendRedirect(event, loginFailedUrl(), 302)
    }

    setAuthCookies(event, {
      accessToken,
      refreshToken: data.refresh_token ?? refreshFromCookie,
      accessMaxAge: maxAgeFromExpiresAt(data.expires_at),
      refreshMaxAge: maxAgeFromExpiresAt(data.refresh_expires_at)
    })

    const remembered = userType === 'supplier' ? null : safeReturnPath(getCookie(event, 'procurement_return'))
    deleteCookie(event, 'procurement_return', { path: '/' })
    const destination = remembered ?? resolvePostLoginPath(userType)
    setHeader(event, 'content-type', 'text/html; charset=utf-8')
    setHeader(event, 'cache-control', 'no-store')
    return renderOverlayHtml(destination, theme, getCookie(event, 'app-language') === 'en' ? 'en' : 'vi')
  } catch {
    clearAuthCookies(event)
    return sendRedirect(event, loginFailedUrl(), 302)
  }
})
