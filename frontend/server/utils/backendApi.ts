import type { H3Event } from 'h3'
import { createError } from 'h3'
import { getAccessTokenFromCookie } from './authCookies'

export function getBackendBaseUrl(): string {
  const config = useRuntimeConfig()
  const base = String(config.backendInternalUrl || '').replace(/\/+$/, '')
  if (!base) {
    throw createError({
      statusCode: 500,
      statusMessage: 'AUTH_BACKEND_INTERNAL_URL is not configured'
    })
  }
  return base
}

export function getBackendBaseUrlFor(subPath: string): string {
  const config = useRuntimeConfig()
  const procurement = String(config.procurementBackendInternalUrl || '').replace(/\/+$/, '')
  const auth = getBackendBaseUrl()
  if (!procurement) return auth
  if (
    subPath === 'auth'
    || subPath.startsWith('auth/')
    || subPath.startsWith('supplier-users')
    || subPath.includes('/supplier-users')
    || subPath.startsWith('system/internal-users')
    || subPath.startsWith('system/other-users')
    || subPath.startsWith('system/image-position')
    || subPath === 'lookup/genders'
    || subPath === 'lookup/nationalities'
    || subPath === 'lookup/ethnicities'
    || subPath === 'lookup/marital-statuses'
    || subPath === 'lookup/educational-attainments'
    || subPath === 'lookup/internal-users'
    || subPath === 'lookup/supplier-users'
    || subPath === 'lookup/employees'
    || subPath === 'lookup/positions'
    || subPath === 'lookup/departments'
  ) {
    return auth
  }
  return procurement
}

export function getSsoClientId(): string {
  const config = useRuntimeConfig()
  return String(config.public.ssoProcurementClientId || 'procurement-web').trim()
}

/**
 * Server-to-Laravel fetch. Attaches Bearer from HttpOnly cookie when present
 * (or an explicit token). Never logs tokens.
 */
export async function backendFetch<T>(
  event: H3Event,
  path: string,
  init: {
    method?: string
    body?: Record<string, unknown> | undefined
    token?: string | null
    headers?: Record<string, string>
  } = {}
): Promise<T> {
  const base = getBackendBaseUrl()
  const url = `${base}/${path.replace(/^\/+/, '')}`
  const token = init.token ?? getAccessTokenFromCookie(event)

  const headers: Record<string, string> = {
    Accept: 'application/json',
    ...(init.body ? { 'Content-Type': 'application/json' } : {}),
    ...(init.headers ?? {})
  }

  if (token) {
    headers.Authorization = `Bearer ${token}`
  }

  return $fetch<T>(url, {
    method: (init.method || 'GET') as 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE',
    headers,
    body: init.body
  })
}
