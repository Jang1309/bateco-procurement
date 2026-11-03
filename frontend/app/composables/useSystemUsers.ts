import type { GridListResponse } from '~/composables/useAgGrid'

export interface UserProfile {
  email?: string | null
  tel?: string | null
  name?: string | null
  name2?: string | null
  row_id_job_position?: string | null
  job_position_name?: string | null
  dept_id?: number | null
  dept_name?: string | null
  domicile?: string | null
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
  birthday?: string | null
  customer_id?: number | null
  address?: string | null
  birth_date?: string | null
  gender?: string | number | null
  image?: string | null
  image_url?: string | null
  employee_id_qltt?: number | null
  employee_id_qlgt?: number | null
}

export interface SystemUser {
  id: number
  username: string
  type?: string
  status: string
  language?: string
  can_login_boffice?: boolean
  can_login_procurement?: boolean
  can_login_portal?: boolean
  can_login_admin?: boolean
  can_login_hris?: boolean
  profile?: UserProfile | null
}

export interface SupplierListUser {
  id: number
  username: string
  name?: string | null
  tel?: string | null
  email?: string | null
  gender?: string | number | null
  status?: string
  language?: string
  can_update?: boolean
  can_delete?: boolean
  is_locked?: boolean
  locked_until?: string | null
}

export type SystemUsersScope = 'supplier'

const SYSTEM_USERS_BASE: Record<SystemUsersScope, string> = {
  supplier: '/supplier-users'
}

const PMSX_SUPPLIER_USERS_BASE = '/suppliers/supplier-users'

export type SystemUsersApi = ReturnType<typeof createSystemUsersApi>

function createSystemUsersApi(
  $api: ReturnType<typeof useNuxtApp>['$api'],
  base: string
) {
  return {
    listUsers: (params: Record<string, unknown>) =>
      $api<GridListResponse<SystemUser>>(base, { params }),
    showUser: (id: number) =>
      $api<{ data: SystemUser }>(`${base}/${id}`),
    createUser: (body: Record<string, unknown>) =>
      $api(base, { method: 'POST', body }),
    updateUser: (id: number, body: Record<string, unknown>) =>
      $api(`${base}/${id}`, { method: 'PATCH', body }),
    deleteUser: (id: number) => $api(`${base}/${id}`, { method: 'DELETE' }),
    unlockUser: (id: number) =>
      $api<{ data: SystemUser, message?: string }>(`${base}/${id}/unlock`, {
        method: 'POST'
      })
  }
}

export function useSystemUsers(scope: SystemUsersScope) {
  const { $api } = useNuxtApp()
  return createSystemUsersApi($api, SYSTEM_USERS_BASE[scope])
}

export function useSupplierUsers() {
  return useSystemUsers('supplier')
}

export function usePmsxSupplierUsers() {
  const { $api } = useNuxtApp()
  return createSystemUsersApi($api, PMSX_SUPPLIER_USERS_BASE)
}
