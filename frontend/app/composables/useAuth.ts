import { getApiPayload } from '~/utils/response'

export interface SessionOrganization {
  department?: { id: number, name: string } | null
  job_position?: { id: number | string, name: string } | null
}

export interface SessionAccess {
  modules: string[]
  functions: Record<string, string[]>
}

export interface SessionSupplier {
  customer_id: number
}

type SsoAppCode = 'boffice' | 'portal' | 'admin' | 'hris'

export type LoginSystemCode = 'procurement' | SsoAppCode

export interface LoginSystemAccess {
  procurement: boolean
  boffice: boolean
  portal: boolean
  admin: boolean
  hris: boolean
}

function emptyAccess(): SessionAccess {
  return { modules: [], functions: {} }
}

function normalizeAccessCode(code: string): string {
  return String(code ?? '').trim().toUpperCase()
}

function normalizeAccess(access: Partial<SessionAccess> | null | undefined): SessionAccess {
  const functions: Record<string, string[]> = {}
  for (const [moduleCode, fns] of Object.entries(access?.functions ?? {})) {
    const key = normalizeAccessCode(moduleCode)
    functions[key] = (Array.isArray(fns) ? fns : []).map(fn => normalizeAccessCode(String(fn)))
  }

  return {
    modules: (access?.modules ?? []).map(code => normalizeAccessCode(String(code))),
    functions
  }
}

function normalizeSystemAccess(access: Partial<LoginSystemAccess> | null | undefined): LoginSystemAccess {
  return {
    procurement: Boolean(access?.procurement),
    boffice: Boolean(access?.boffice),
    portal: Boolean(access?.portal),
    admin: Boolean(access?.admin),
    hris: Boolean(access?.hris)
  }
}

export interface SessionUser {
  id: number
  username: string
  email: string | null
  type: string
  status: string
  language: string
  mode_switch?: boolean
  can_online_punch?: boolean
  must_change_password: boolean
  is_two_factor_enabled: boolean
  last_login_at?: string | null
  name?: string | null
  name2?: string | null
  dept_name?: string | null
  dept_id?: number | null
  job_position_name?: string | null
  tel?: string | null
  address?: string | null
  domicile?: string | null
  birthday?: string | null
  first_working_date?: string | null
  official_date?: string | null
  resigned_date?: string | null
  row_id_nationality?: string | null
  nationality_name?: string | null
  ethnicity_row_id?: string | null
  ethnicity_name?: string | null
  religion?: string | null
  marriage_status?: string | null
  marriage_status_name?: string | null
  row_id_cultural_level?: string | null
  cultural_level_name?: string | null
  id_card_no?: string | null
  id_card_date?: string | null
  id_card_issue_place?: string | null
  employee_hc?: string | null
  date_hc?: string | null
  address_hc?: string | null
  ex_date_hc?: string | null
  personal_tax_code?: string | null
  employee_bhxh?: string | null
  date_bhxh?: string | null
  employee_bhyt?: string | null
  bank_account?: string | null
  bank_name?: string | null
  major?: string | null
  school?: string | null
  gender?: string | null
  image?: string | null
  image_url?: string | null
  code_erp?: string | null
  business_unit_id?: string | null
  customer_id?: number | null
  is_approver?: boolean
  is_buyer?: boolean
  employee_id?: number | null
  employee_id_qltt?: number | null
  employee_id_qlgt?: number | null
  employee_id_qltt_name?: string | null
  employee_id_qlgt_name?: string | null
  cert_activated?: boolean | null
  signature_image?: string | null
  approval_signature_image?: string | null
  digital_signature_provider?: string | null
  digital_signature_username?: string | null
  digital_signature_password?: string | null
  misa_signature_images?: string | null
  organization?: SessionOrganization | null
  access?: SessionAccess
  system_access?: LoginSystemAccess | null
  supplier?: SessionSupplier | null
  profile?: {
    customer_id?: number | null
    image?: string | null
    image_url?: string | null
  } | null
}

export interface AuthSession {
  id: number
  device_label?: string | null
  ip_address?: string | null
  last_used_at?: string | null
  is_current: boolean
}

interface LoginPayload {
  username: string
  password: string
  remember_me?: boolean
  device_label?: string
  totp_code?: string
  language?: 'vi' | 'en'
  mode_switch?: boolean
}

interface SsoExchangeResponse extends TokenResponse {
  success: boolean
  app_code: string
  user: SessionUser
}

export interface DiscoverLoginSystemsResponse {
  message: string
  user_type: string
  auto_app: LoginSystemCode | null
  system_access: LoginSystemAccess
  display_name: string
  username: string
  gateway_authenticated?: boolean
}

export interface GatewaySessionResponse {
  authenticated: boolean
  username?: string
  display_name?: string
  user_type?: string
  system_access?: LoginSystemAccess
  last_app?: LoginSystemCode | null
  expires_at?: string
  absolute_expires_at?: string
  auto_redirect_last_app?: boolean
  message?: string
  code?: string
}

interface SsoLoginResponse {
  mode: 'redirect'
  app_code: string
  redirect_url: string
}

interface TokenResponse {
  access_token: string
  refresh_token?: string
  expires_at: string
  refresh_expires_at: string
  token_type: 'Bearer'
}

interface LoginResponse extends TokenResponse {
  message: string
  remember_me: boolean
  user: SessionUser
}

interface MeUser {
  id: number
  username: string
  email: string | null
  type: string
  status: string
  language: string
  mode_switch?: boolean
  can_online_punch?: boolean
  must_change_password: boolean
  is_two_factor_enabled: boolean
  last_login_at?: string | null
  name?: string | null
  name2?: string | null
  dept_name?: string | null
  dept_id?: number | null
  job_position_name?: string | null
  employee_id?: number | null
  cert_activated?: boolean | null
  signature_image?: string | null
  approval_signature_image?: string | null
  digital_signature_provider?: string | null
  digital_signature_username?: string | null
  digital_signature_password?: string | null
  misa_signature_images?: string | null
  organization?: SessionOrganization | null
  access?: Partial<SessionAccess> | null
  system_access?: LoginSystemAccess | null
  supplier?: SessionSupplier | null
  profile?: {
    email?: string | null
    code_erp?: string | null
    customer_id?: number | null
    name?: string | null
    name2?: string | null
    dept_name?: string | null
    dept_id?: number | null
    job_position_name?: string | null
    tel?: string | null
    address?: string | null
    domicile?: string | null
    birthday?: string | null
    first_working_date?: string | null
    official_date?: string | null
    resigned_date?: string | null
    row_id_nationality?: string | null
    nationality_name?: string | null
    ethnicity_row_id?: string | null
    ethnicity_name?: string | null
    religion?: string | null
    marriage_status?: string | null
    marriage_status_name?: string | null
    row_id_cultural_level?: string | null
    cultural_level_name?: string | null
    id_card_no?: string | null
    id_card_date?: string | null
    id_card_issue_place?: string | null
    employee_hc?: string | null
    date_hc?: string | null
    address_hc?: string | null
    ex_date_hc?: string | null
    personal_tax_code?: string | null
    employee_bhxh?: string | null
    date_bhxh?: string | null
    employee_bhyt?: string | null
    bank_account?: string | null
    bank_name?: string | null
    major?: string | null
    school?: string | null
    gender?: string | null
    business_unit_id?: string | null
    is_approver?: boolean
    is_buyer?: boolean
    employee_id?: number | null
    employee_id_qltt?: number | null
    employee_id_qlgt?: number | null
    employee_id_qltt_name?: string | null
    employee_id_qlgt_name?: string | null
    image?: string | null
    image_url?: string | null
  } | null
}

function safeOrigin(url: string): string | null {
  if (!url) return null
  try {
    return new URL(url).origin
  } catch {
    return null
  }
}

function isDomainSplitEnabled(): boolean {
  const config = useRuntimeConfig()
  const loginOrigin = safeOrigin(config.public.loginUrl)
  const procurementOrigin = safeOrigin(config.public.procurementUrl)
  return !!loginOrigin && !!procurementOrigin && loginOrigin !== procurementOrigin
}

export function isLoginOriginInstance(): boolean {
  if (!isDomainSplitEnabled()) return false
  const config = useRuntimeConfig()

  return useRequestURL().origin === safeOrigin(config.public.loginUrl)
}

export function isProcurementOriginInstance(): boolean {
  if (!isDomainSplitEnabled()) return false
  const config = useRuntimeConfig()

  return useRequestURL().origin === safeOrigin(config.public.procurementUrl)
}

/** Which SSO app this frontend deployment represents. */
export function resolveCurrentAppCode(): LoginSystemCode {
  const config = useRuntimeConfig()
  const configured = String((config.public as { appCode?: string }).appCode ?? '').trim().toLowerCase()
  if (configured === 'boffice' || configured === 'portal' || configured === 'procurement') {
    return configured
  }

  if (isProcurementOriginInstance()) return 'procurement'

  return 'procurement'
}

export function resolveLoginRedirectUrl(path: string): string | null {
  if (!isDomainSplitEnabled() || isLoginOriginInstance()) return null
  const config = useRuntimeConfig()

  return new URL(path, config.public.loginUrl).toString()
}

export function resolveProcurementRedirectUrl(path: string): string | null {
  if (!isDomainSplitEnabled() || isProcurementOriginInstance()) return null
  const config = useRuntimeConfig()

  return new URL(path, config.public.procurementUrl).toString()
}

export const useAuth = () => {
  const config = useRuntimeConfig()
  const requestFetch = useRequestFetch()

  /**
   * HttpOnly mode: BFF owns cookies named access_token / refresh_token.
   * Never bind useCookie to those names — client writes would clobber / race SSR.
   * JS-visible copies use __bateco_*_js; live bearer (rare) lives in useState.
   */
  const httpOnlyMode = Boolean(config.public.authRefreshHttpOnly)

  const accessTokenCookie = useCookie<string | null>(httpOnlyMode ? '__bateco_at_js' : 'access_token', {
    default: () => null,
    sameSite: 'lax'
  })

  const refreshTokenCookie = useCookie<string | null>(httpOnlyMode ? '__bateco_rt_js' : 'refresh_token', {
    default: () => null,
    sameSite: 'lax'
  })

  const accessTokenMem = useState<string | null>('auth.access_token_mem', () => null)
  const refreshTokenMem = useState<string | null>('auth.refresh_token_mem', () => null)
  /** Set after /me or refresh succeeds — lets $api retry 401 without assuming cookies exist. */
  const httpOnlySessionHint = useState<boolean>('auth.http_only_session_hint', () => false)

  const accessToken = httpOnlyMode ? accessTokenMem : accessTokenCookie
  const refreshToken = httpOnlyMode ? refreshTokenMem : refreshTokenCookie

  const user = useState<SessionUser | null>('auth.user', () => null)

  const refreshHttpOnly = computed(() => httpOnlyMode)

  /** True only with evidence of a refreshable session — never `|| refreshHttpOnly`. */
  const hasRefreshSession = computed(() => {
    if (httpOnlyMode) {
      return httpOnlySessionHint.value || !!refreshTokenMem.value
    }
    return !!refreshTokenCookie.value
  })

  /** $api may attempt cookie refresh on 401 even before hint (cold tab). */
  const canAttemptRefresh = computed(() => httpOnlyMode || hasRefreshSession.value)

  const isLoggedIn = computed(() => !!accessToken.value || !!user.value)

  const requiresPasswordChange = computed(() => {
    const session = user.value
    if (!isLoggedIn.value || !session) return false
    if (session.type !== 'supplier' && session.type !== 'internal' && session.type !== 'other') return false
    return Boolean(session.must_change_password)
  })

  const access = computed(() => user.value?.access ?? emptyAccess())

  const hasModule = (code: string) => {
    const normalized = normalizeAccessCode(code)
    return access.value.modules.includes(normalized)
  }

  const hasFunction = (module: string, fn: string) => {
    const moduleCode = normalizeAccessCode(module)
    const fnCode = normalizeAccessCode(fn)
    return (access.value.functions[moduleCode] ?? []).includes(fnCode)
  }

  const isInternalUser = computed(() =>
    user.value?.type === 'internal' || user.value?.type === 'other'
  )

  const canManageSupplierUsers = computed(() =>
    isInternalUser.value && (
      hasFunction('SUPPLIER', 'USER_VIEW')
      || hasFunction('SUPPLIER', 'USER_CREATE')
      || hasFunction('SUPPLIER', 'USER_UPDATE')
    )
  )

  const clearAuth = () => {
    accessToken.value = null
    refreshToken.value = null
    if (httpOnlyMode) {
      accessTokenCookie.value = null
      refreshTokenCookie.value = null
      httpOnlySessionHint.value = false
    }
    user.value = null
  }

  function markHttpOnlySession() {
    if (httpOnlyMode) {
      httpOnlySessionHint.value = true
    }
  }

  function applySession(res: TokenResponse & { user: MeUser }) {
    if (typeof res.access_token === 'string' && res.access_token.length > 0) {
      accessToken.value = res.access_token
    } else if (httpOnlyMode) {
      // BFF đã chuyển token sang HttpOnly — không giữ Bearer hết hạn trên client.
      accessToken.value = null
    }
    if (!httpOnlyMode && typeof res.refresh_token === 'string' && res.refresh_token.length > 0) {
      refreshToken.value = res.refresh_token
    }
    user.value = flattenMeUser(res.user)
    markHttpOnlySession()
  }

  function authHeaders(): Record<string, string> {
    return accessToken.value
      ? { Accept: 'application/json', Authorization: `Bearer ${accessToken.value}` }
      : { Accept: 'application/json' }
  }

  function fetchCredentials(): RequestCredentials {
    return refreshHttpOnly.value ? 'include' : 'same-origin'
  }

  function flattenMeUser(me: MeUser): SessionUser {
    const organization = me.organization ?? null
    const supplier = me.supplier ?? null

    return {
      id: me.id,
      username: me.username,
      email: me.profile?.email ?? me.email,
      type: me.type,
      status: me.status,
      language: me.language,
      mode_switch: me.mode_switch ?? true,
      can_online_punch: Boolean(me.can_online_punch),
      must_change_password: Boolean(me.must_change_password),
      is_two_factor_enabled: me.is_two_factor_enabled,
      last_login_at: me.last_login_at,
      name: me.profile?.name ?? me.name,
      name2: me.profile?.name2 ?? me.name2 ?? null,
      dept_name: organization?.department?.name ?? me.dept_name ?? me.profile?.dept_name ?? null,
      dept_id: organization?.department?.id ?? me.dept_id ?? me.profile?.dept_id ?? null,
      job_position_name: organization?.job_position?.name ?? me.job_position_name ?? me.profile?.job_position_name ?? null,
      tel: me.profile?.tel,
      address: me.profile?.address ?? null,
      domicile: me.profile?.domicile ?? null,
      birthday: me.profile?.birthday ?? null,
      first_working_date: me.profile?.first_working_date ?? null,
      official_date: me.profile?.official_date ?? null,
      resigned_date: me.profile?.resigned_date ?? null,
      row_id_nationality: me.profile?.row_id_nationality ?? null,
      nationality_name: me.profile?.nationality_name ?? null,
      ethnicity_row_id: me.profile?.ethnicity_row_id ?? null,
      ethnicity_name: me.profile?.ethnicity_name ?? null,
      religion: me.profile?.religion ?? null,
      marriage_status: me.profile?.marriage_status ?? null,
      marriage_status_name: me.profile?.marriage_status_name ?? null,
      row_id_cultural_level: me.profile?.row_id_cultural_level ?? null,
      cultural_level_name: me.profile?.cultural_level_name ?? null,
      id_card_no: me.profile?.id_card_no ?? null,
      id_card_date: me.profile?.id_card_date ?? null,
      id_card_issue_place: me.profile?.id_card_issue_place ?? null,
      employee_hc: me.profile?.employee_hc ?? null,
      date_hc: me.profile?.date_hc ?? null,
      address_hc: me.profile?.address_hc ?? null,
      ex_date_hc: me.profile?.ex_date_hc ?? null,
      personal_tax_code: me.profile?.personal_tax_code ?? null,
      employee_bhxh: me.profile?.employee_bhxh ?? null,
      date_bhxh: me.profile?.date_bhxh ?? null,
      employee_bhyt: me.profile?.employee_bhyt ?? null,
      bank_account: me.profile?.bank_account ?? null,
      bank_name: me.profile?.bank_name ?? null,
      major: me.profile?.major ?? null,
      school: me.profile?.school ?? null,
      gender: me.profile?.gender ?? null,
      code_erp: me.profile?.code_erp,
      customer_id: supplier?.customer_id ?? me.profile?.customer_id,
      business_unit_id: me.profile?.business_unit_id,
      is_approver: me.profile?.is_approver,
      is_buyer: me.profile?.is_buyer,
      employee_id: me.employee_id ?? me.profile?.employee_id ?? null,
      employee_id_qltt: me.profile?.employee_id_qltt ?? null,
      employee_id_qlgt: me.profile?.employee_id_qlgt ?? null,
      employee_id_qltt_name: me.profile?.employee_id_qltt_name ?? null,
      employee_id_qlgt_name: me.profile?.employee_id_qlgt_name ?? null,
      cert_activated: me.cert_activated ?? null,
      signature_image: me.signature_image ?? null,
      approval_signature_image: me.approval_signature_image ?? null,
      digital_signature_provider: me.digital_signature_provider ?? null,
      digital_signature_username: me.digital_signature_username ?? null,
      digital_signature_password: me.digital_signature_password ?? null,
      misa_signature_images: me.misa_signature_images ?? null,
      organization,
      // Auth does not know Procurement permissions: keep the ones fetchMe loaded for this user.
      access: user.value?.id === me.id ? (user.value.access ?? emptyAccess()) : normalizeAccess(me.access),
      system_access: normalizeSystemAccess(me.system_access),
      supplier,
      profile: me.profile
        ? {
            customer_id: me.profile.customer_id ?? null,
            image: me.profile.image ?? null,
            image_url: me.profile.image_url ?? null
          }
        : null
    }
  }

  const discoverLoginSystems = async (payload: LoginPayload) => {
    return requestFetch<DiscoverLoginSystemsResponse>('/auth/login-systems', {
      baseURL: config.public.apiBase,
      method: 'POST',
      credentials: 'include',
      headers: { Accept: 'application/json' },
      body: {
        username: payload.username,
        password: payload.password,
        remember_me: Boolean(payload.remember_me),
        device_label: payload.device_label || 'Người dùng',
        language: payload.language,
        ...(payload.totp_code ? { totp_code: payload.totp_code } : {})
      }
    })
  }

  const resumeGatewaySession = async () => {
    return requestFetch<GatewaySessionResponse>('/auth/gateway/session', {
      baseURL: config.public.apiBase,
      method: 'GET',
      credentials: 'include',
      headers: { Accept: 'application/json' }
    })
  }

  const gatewaySsoLogin = async (payload: { app_code: LoginSystemCode, redirect_path?: string }) => {
    return requestFetch<SsoLoginResponse>('/auth/gateway/sso-login', {
      baseURL: config.public.apiBase,
      method: 'POST',
      credentials: 'include',
      headers: { Accept: 'application/json' },
      body: {
        app_code: payload.app_code,
        ...(payload.redirect_path ? { redirect_path: payload.redirect_path } : {})
      }
    })
  }

  const gatewayLogout = async () => {
    return requestFetch<{ message: string }>('/auth/gateway/logout', {
      baseURL: config.public.apiBase,
      method: 'POST',
      credentials: 'include',
      headers: { Accept: 'application/json' }
    })
  }

  /** Cookie gateway — xoá last_app khi vào /login?select=1 */
  const gatewayClearLastApp = async () => {
    return requestFetch<{ message: string, cleared?: number }>('/auth/gateway/clear-last-app', {
      baseURL: config.public.apiBase,
      method: 'POST',
      credentials: 'include',
      headers: { Accept: 'application/json' }
    })
  }

  /** Sanctum — xoá last_app trước khi rời app về màn chọn hệ thống */
  const resetGatewayAppSelection = async () => {
    const { $api } = useNuxtApp()
    return $api<{ message: string, cleared?: number }>('/auth/gateway/reset-app-selection', {
      method: 'POST'
    })
  }

  const login = async (payload: LoginPayload) => {
    const res = await requestFetch<LoginResponse>('/auth/login', {
      baseURL: config.public.apiBase,
      method: 'POST',
      credentials: fetchCredentials(),
      headers: { Accept: 'application/json' },
      body: {
        username: payload.username,
        password: payload.password,
        remember_me: Boolean(payload.remember_me),
        device_label: payload.device_label || 'Người dùng',
        language: payload.language,
        ...(payload.totp_code ? { totp_code: payload.totp_code } : {})
      }
    })

    applySession({ ...res, user: res.user as unknown as MeUser })

    return res
  }

  const ssoLogin = async (payload: LoginPayload & { app_code: LoginSystemCode, redirect_path?: string }) => {
    return requestFetch<SsoLoginResponse>('/auth/sso-login', {
      baseURL: config.public.apiBase,
      method: 'POST',
      headers: { Accept: 'application/json' },
      body: {
        username: payload.username,
        password: payload.password,
        app_code: payload.app_code,
        remember_me: Boolean(payload.remember_me),
        device_label: payload.device_label || 'Người dùng',
        language: payload.language,
        ...(payload.totp_code ? { totp_code: payload.totp_code } : {}),
        ...(payload.redirect_path ? { redirect_path: payload.redirect_path } : {})
      }
    })
  }

  const ssoSwitch = async (payload: { app_code: LoginSystemCode, redirect_path?: string }) => {
    return requestFetch<SsoLoginResponse>('/auth/sso-switch', {
      baseURL: config.public.apiBase,
      method: 'POST',
      headers: authHeaders(),
      body: {
        app_code: payload.app_code,
        ...(payload.redirect_path ? { redirect_path: payload.redirect_path } : {})
      }
    })
  }

  const exchangeSsoCode = async (code: string) => {
    const clientId = String(
      (config.public as { ssoProcurementClientId?: string }).ssoProcurementClientId || 'procurement-web'
    ).trim()

    // Via Nuxt `/api` proxy so refresh Set-Cookie lands on the frontend origin.
    // client_secret stays on Laravel (resolved from ENV when omitted).
    const res = await requestFetch<SsoExchangeResponse>('/auth/sso/verify-code', {
      baseURL: config.public.apiBase,
      method: 'POST',
      credentials: 'include',
      headers: { Accept: 'application/json' },
      body: {
        code,
        client_id: clientId
      }
    })

    applySession({ ...res, user: res.user as unknown as MeUser })

    return res
  }

  const refresh = async () => {
    // HttpOnly: cookie may exist even when JS has no token / hint yet (cold tab).
    if (!httpOnlyMode && !refreshToken.value) {
      throw createError({ statusCode: 401, message: 'No refresh token' })
    }

    const res = await requestFetch<TokenResponse>('/auth/refresh', {
      baseURL: config.public.apiBase,
      method: 'POST',
      credentials: fetchCredentials(),
      headers: { Accept: 'application/json' },
      body: httpOnlyMode
        ? {}
        : { refresh_token: refreshToken.value }
    })

    if (typeof res.access_token === 'string' && res.access_token.length > 0) {
      accessToken.value = res.access_token
    } else if (httpOnlyMode) {
      accessToken.value = null
    }
    if (!httpOnlyMode && typeof res.refresh_token === 'string' && res.refresh_token.length > 0) {
      refreshToken.value = res.refresh_token
    }
    markHttpOnlySession()

    return res
  }

  const fetchMe = async () => {
    // Direct fetch (not $api) so middleware owns refresh — avoids nested 401→refresh races.
    const res = await requestFetch<{ user: MeUser }>('/auth/me', {
      baseURL: config.public.apiBase,
      credentials: fetchCredentials(),
      headers: authHeaders()
    })

    const flat = flattenMeUser(res.user)

    // RBAC lives on Procurement — Auth /me no longer returns access.modules/functions.
    try {
      const accessRes = await requestFetch<{ data?: Partial<SessionAccess> } | Partial<SessionAccess>>(
        '/session/access',
        {
          baseURL: config.public.apiBase,
          credentials: fetchCredentials(),
          headers: authHeaders()
        }
      )
      const payload = (accessRes && typeof accessRes === 'object' && 'data' in accessRes)
        ? (accessRes.data ?? null)
        : accessRes
      flat.access = normalizeAccess(payload as Partial<SessionAccess> | null | undefined)
    } catch {
      flat.access = emptyAccess()
    }

    user.value = flat
    markHttpOnlySession()
    return flat
  }

  /** Rời app về màn chọn hệ thống: huỷ token app, giữ gateway, xoá last_app. */
  const leaveAppForSystemSwitch = async () => {
    const { $api } = useNuxtApp()
    try {
      await $api<{ message: string }>('/auth/leave-app', { method: 'POST' })
    } catch {
      // Vẫn clear local / về gateway
    }

    clearAuth()

    try {
      await requestFetch('/auth/session', {
        method: 'DELETE',
        credentials: 'include'
      })
    } catch {
      // best effort
    }
  }

  const logout = async () => {
    const token = accessToken.value
    // HttpOnly: token có thể null trên client — vẫn gọi API để BFF gắn Bearer từ cookie.
    const hadClientToken = Boolean(token)
    clearAuth()

    try {
      return await requestFetch<{ message: string }>('/auth/logout', {
        baseURL: config.public.apiBase,
        method: 'POST',
        credentials: 'include',
        headers: hadClientToken
          ? { Accept: 'application/json', Authorization: `Bearer ${token}` }
          : { Accept: 'application/json' }
      })
    } catch {
      return null
    }
  }

  /** App logout then land on Login Gateway with gateway cookie cleared (cross-origin safe). */
  const logoutToLogin = async () => {
    const res = await logout()
    try {
      await requestFetch('/auth/session', {
        method: 'DELETE',
        credentials: 'include'
      })
    } catch {
      // best effort
    }
    try {
      // Best-effort when API shares the login origin cookie jar.
      await gatewayLogout()
    } catch {
      // ignore — login page ?logout=1 will clear gateway on the login host
    }

    const loginUrl = resolveLoginRedirectUrl('/login?logout=1')
    if (import.meta.client) {
      window.location.href = loginUrl || '/login?logout=1'
      return res
    }
    if (loginUrl) {
      await navigateTo(loginUrl, { external: true })
      return res
    }
    await navigateTo('/login?logout=1')
    return res
  }

  const logoutAll = async () => {
    const token = accessToken.value
    // HttpOnly: token null trên client — vẫn gọi API để BFF gắn Bearer từ cookie (giống logout).
    const hadClientToken = Boolean(token)
    clearAuth()

    try {
      return await requestFetch<{ message: string }>('/auth/logout-all', {
        baseURL: config.public.apiBase,
        method: 'POST',
        credentials: 'include',
        headers: hadClientToken
          ? { Accept: 'application/json', Authorization: `Bearer ${token}` }
          : { Accept: 'application/json' }
      })
    } catch {
      return null
    }
  }

  const changePassword = async (payload: {
    current_password: string
    new_password: string
    new_password_confirmation: string
  }) => {
    const { $api } = useNuxtApp()
    const res = await $api<{ message: string, user?: MeUser }>('/auth/change-password', {
      method: 'POST',
      body: payload
    })

    if (res.user) {
      user.value = flattenMeUser(res.user)
    }

    return res
  }

  const updateProfile = async (payload: {
    name: string
    name2?: string | null
    tel?: string | null
    address?: string | null
    domicile?: string | null
    birthday?: string | null
    first_working_date?: string | null
    official_date?: string | null
    resigned_date?: string | null
    row_id_nationality?: string | null
    gender?: string | null
    image?: string | null
    ethnicity_row_id?: string | null
    religion?: string | null
    marriage_status?: string | null
    row_id_cultural_level?: string | null
    id_card_no?: string | null
    id_card_date?: string | null
    id_card_issue_place?: string | null
    employee_hc?: string | null
    date_hc?: string | null
    address_hc?: string | null
    ex_date_hc?: string | null
    personal_tax_code?: string | null
    employee_bhxh?: string | null
    date_bhxh?: string | null
    employee_bhyt?: string | null
    bank_account?: string | null
    bank_name?: string | null
    major?: string | null
    school?: string | null
  }) => {
    const res = await requestFetch<{ message: string, user: MeUser }>('/auth/profile', {
      baseURL: config.public.apiBase,
      method: 'PATCH',
      headers: authHeaders(),
      body: payload
    })

    user.value = flattenMeUser(res.user)
    return res
  }

  const updateLanguage = async (language: 'vi' | 'en') => {
    const res = await requestFetch<{ message: string, user: MeUser }>('/auth/language', {
      baseURL: config.public.apiBase,
      method: 'PATCH',
      headers: authHeaders(),
      body: { language }
    })

    user.value = flattenMeUser(res.user)
    return res
  }

  const updateModeSwitch = async (modeSwitch: boolean) => {
    const res = await requestFetch<{ message: string, user: MeUser }>('/auth/mode-switch', {
      baseURL: config.public.apiBase,
      method: 'PATCH',
      headers: authHeaders(),
      body: { mode_switch: modeSwitch }
    })

    user.value = flattenMeUser(res.user)
    return res
  }

  const fetchSessions = async () => {
    const { $api } = useNuxtApp()
    const res = await $api<{ sessions: AuthSession[] }>('/auth/sessions')
    return res.sessions
  }

  const destroySession = async (id: number) => {
    const { $api } = useNuxtApp()
    return $api<{ message: string }>(`/auth/sessions/${id}`, {
      method: 'DELETE'
    })
  }

  /** POST /auth/2fa/setup — tạo secret mới; 2FA chỉ bật sau khi confirm. */
  const setupTwoFactor = async () => {
    const { $api } = useNuxtApp()
    const res = await $api<unknown>('/auth/2fa/setup', { method: 'POST', body: {} })
    const data = (getApiPayload(res) ?? {}) as { secret?: unknown, otpauth_url?: unknown }
    return {
      secret: String(data.secret ?? ''),
      otpauthUrl: String(data.otpauth_url ?? '')
    }
  }

  const setTwoFactorEnabled = (enabled: boolean) => {
    if (user.value) user.value = { ...user.value, is_two_factor_enabled: enabled }
  }

  /** POST /auth/2fa/confirm — body: { code } */
  const confirmTwoFactor = async (code: string) => {
    const { $api } = useNuxtApp()
    const res = await $api<{ message?: string }>('/auth/2fa/confirm', { method: 'POST', body: { code } })
    setTwoFactorEnabled(true)
    return res
  }

  /** POST /auth/2fa/disable — body: { password, totp_code } */
  const disableTwoFactor = async (password: string, totpCode: string) => {
    const { $api } = useNuxtApp()
    const res = await $api<{ message?: string }>('/auth/2fa/disable', {
      method: 'POST',
      body: { password, totp_code: totpCode }
    })
    setTwoFactorEnabled(false)
    return res
  }

  return {
    user,
    accessToken,
    refreshToken,
    hasRefreshSession,
    canAttemptRefresh,
    refreshHttpOnly,
    isLoggedIn,
    requiresPasswordChange,
    access,
    hasModule,
    hasFunction,
    isInternalUser,
    canManageSupplierUsers,
    login,
    discoverLoginSystems,
    resumeGatewaySession,
    gatewaySsoLogin,
    gatewayLogout,
    gatewayClearLastApp,
    resetGatewayAppSelection,
    leaveAppForSystemSwitch,
    ssoLogin,
    ssoSwitch,
    exchangeSsoCode,
    applySession,
    logout,
    logoutToLogin,
    logoutAll,
    refresh,
    fetchMe,
    updateProfile,
    updateLanguage,
    updateModeSwitch,
    changePassword,
    fetchSessions,
    destroySession,
    setupTwoFactor,
    confirmTwoFactor,
    disableTwoFactor,
    clearAuth
  }
}
