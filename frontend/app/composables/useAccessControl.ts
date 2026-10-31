export interface AccessControlNamedItem {
  id: number
  code: string
  name: string
  name_vi?: string
  name_en?: string
  is_active?: boolean
}

export interface AccessControlFunction extends AccessControlNamedItem {
  module_id: number
}

export interface AccessControlModule extends AccessControlNamedItem {
  route?: string | null
  functions: AccessControlFunction[]
}

export interface AccessControlCatalog {
  modules: AccessControlModule[]
}

export interface JobPositionModuleRow {
  department_id: number
  department_name: string
  job_position_id: string
  job_position_name: string
  module_ids: number[]
  module_codes: string[]
}

export interface UserFunctionAssignment {
  id: number
  code: string
  module_id: number
  module_code: string
}

export interface UserFunctionRow {
  user_id: number
  username: string
  function_ids: number[]
  functions: UserFunctionAssignment[]
}

export function useAccessControl() {
  const { $api } = useNuxtApp()

  return {
    getCatalog: () =>
      $api<{ data: AccessControlCatalog }>('/system/access-control/catalog'),
    getJobPositionModules: () =>
      $api<{ data: JobPositionModuleRow[] }>('/system/access-control/job-position-modules'),
    syncJobPositionModules: (body: {
      department_id: number
      job_position_id: string
      module_ids: number[]
    }) =>
      $api<{ message?: string }>('/system/access-control/job-position-modules', {
        method: 'PUT',
        body
      }),
    getUserFunctions: () =>
      $api<{ data: UserFunctionRow[] }>('/system/access-control/user-functions'),
    syncUserFunctions: (body: { user_id: number, function_ids: number[] }) =>
      $api<{ message?: string }>('/system/access-control/user-functions', {
        method: 'PUT',
        body
      })
  }
}
