import { createError, readBody } from 'h3'
import {
  clearAuthCookies,
  maxAgeFromExpiresAt,
  setAuthCookies
} from '../../utils/authCookies'

type SessionBody = {
  access_token?: string
  refresh_token?: string | null
  expires_at?: string
  refresh_expires_at?: string
}

/**
 * POST  /auth/session — store tokens in HttpOnly cookies (password login, etc.)
 * DELETE /auth/session — clear HttpOnly auth cookies
 */
export default defineEventHandler(async (event) => {
  if (event.method === 'DELETE') {
    clearAuthCookies(event)
    return { ok: true }
  }

  if (event.method !== 'POST') {
    throw createError({ statusCode: 405, statusMessage: 'Method Not Allowed' })
  }

  const body = await readBody<SessionBody>(event)
  const access = typeof body?.access_token === 'string' ? body.access_token.trim() : ''
  if (!access) {
    throw createError({ statusCode: 400, statusMessage: 'Missing access_token' })
  }

  setAuthCookies(event, {
    accessToken: access,
    refreshToken: typeof body.refresh_token === 'string' ? body.refresh_token : null,
    accessMaxAge: maxAgeFromExpiresAt(body.expires_at),
    refreshMaxAge: maxAgeFromExpiresAt(body.refresh_expires_at)
  })

  return { ok: true }
})
