import { getRequestURL, sendRedirect } from 'h3'

const AUTH_PATHS = ['/login', '/forgot-password', '/reset-password', '/account-settings']

export default defineEventHandler((event) => {
  const url = getRequestURL(event)
  const path = url.pathname
  if (!AUTH_PATHS.some(item => path === item || path.startsWith(`${item}/`))) {
    return
  }

  const login = String(useRuntimeConfig().public.loginUrl || '').replace(/\/+$/, '')
  if (!login) {
    return
  }

  return sendRedirect(event, `${login}${path}${url.search}`, 302)
})
