import { resolveLoginRedirectUrl } from '~/composables/useAuth'

const AUTH_PATHS = ['/login', '/forgot-password', '/reset-password', '/account-settings']

export default defineNuxtRouteMiddleware((to) => {
  if (!AUTH_PATHS.some(path => to.path === path || to.path.startsWith(`${path}/`))) {
    return
  }

  const loginUrl = resolveLoginRedirectUrl(to.fullPath)
  if (loginUrl) {
    return navigateTo(loginUrl, { external: true, replace: true })
  }
})
