export interface EmployeeLookupItem {
  id: number
  name: string
}

export type EmployeeParentLookupItem = EmployeeLookupItem

export interface UserLookupItem {
  id: number
  username: string
  name: string
  label: string
}

export type EmployeeOption = UserLookupItem

export function formatUserLookupLabel(item: {
  username?: string | null
  name?: string | null
}): string {
  const username = String(item.username ?? '').trim()
  const name = String(item.name ?? '').trim()
  if (username && name) {
    return `${username} · ${name}`
  }
  return username || name
}

export function normalizeUserLookupItems(
  items: Array<{ id: number, username?: string | null, name?: string | null }> | null | undefined
): UserLookupItem[] {
  return (items ?? []).map((item) => {
    const username = String(item.username ?? '').trim()
    const name = String(item.name ?? item.username ?? item.id).trim()

    return {
      id: Number(item.id),
      username,
      name,
      label: formatUserLookupLabel({ username, name })
    }
  })
}

export interface LookupItem {
  code: string
  name: string
}

export interface SupplierCompanyLookupItem {
  id: number
  company_code: string
  name: string
}

export function supplierCompanyPickerValue(item: Pick<SupplierCompanyLookupItem, 'id'>): string {
  return String(item.id)
}

export function matchSupplierCompanyLookupItem(
  items: SupplierCompanyLookupItem[],
  raw: string,
): SupplierCompanyLookupItem | undefined {
  const trimmed = String(raw ?? '').trim()
  if (!trimmed) return undefined

  return items.find(item => String(item.id) === trimmed)
    ?? items.find(item => item.company_code === trimmed)
    ?? items.find(item => item.company_code.toLowerCase() === trimmed.toLowerCase())
}

export interface SupplierCompanyLookupParams {
  q?: string
  page?: number
  per_page?: number
}

export interface SupplierCompanyLookupResponse {
  items: SupplierCompanyLookupItem[]
  pagination?: {
    page: number
    per_page: number
    total: number
    last_page: number
  }
}

export interface SupplierCompanyUserLookup {
  id: number
  username: string
  name: string | null
}

export interface CurrencyLookupItem {
  id: number
  name: string
  code: string
  amount: number | string
}

export interface TaxLookupItem {
  code: string
  name: string
  rate: number
}

export interface BankLookupItem {
  id: number
  name: string
}

export interface BankLookupParams {
  q?: string
  page?: number
  per_page?: number
}

export interface BankLookupResponse {
  items: BankLookupItem[]
  pagination?: {
    page: number
    per_page: number
    total: number
    last_page: number
  }
}

export interface DepartmentLookupItem {
  id: number
  name: string
}

export interface DocStatusLookupItem {
  id: number
  name: string
}

export interface PositionLookupItem {
  row_id: string
  name: string
}

export interface MaritalStatusLookupItem {
  code: string
  name: string
}

export interface ItemLookupItem {
  id: number
  code: string
  name: string
  unit: string
  item_group_code: string
  item_group_name: string
}

export interface ProductLookupItem {
  id: number
  code: string
  name: string
}

export interface ItemLookupParams {
  q?: string
  page?: number
  per_page?: number
}

export interface ItemLookupResponse {
  items: ItemLookupItem[]
  pagination?: {
    page: number
    per_page: number
    total: number
    last_page: number
  }
}

export interface ProductLookupParams {
  q?: string
  page?: number
  per_page?: number
}

export interface ProductLookupResponse {
  items: ProductLookupItem[]
  pagination?: {
    page: number
    per_page: number
    total: number
    last_page: number
  }
}

export function useLookup() {
  const { $api } = useNuxtApp()

  return {
    getInternalUsers: async () => {
      const res = await $api<{ data: Array<{ id: number, username?: string, name?: string }> }>('/lookup/internal-users')
      return { ...res, data: normalizeUserLookupItems(res.data) }
    },
    getEmployees: (params?: { exclude_user_id?: number }) =>
      $api<{ data: EmployeeLookupItem[] }>('/lookup/employees', { params }),
    getProductGroups: () =>
      $api<{ data: LookupItem[] }>('/lookup/product-groups'),
    getManufacturers: () =>
      $api<{ data: LookupItem[] }>('/lookup/manufacturers'),
    getItems: (params: ItemLookupParams = {}) =>
      $api<{ data: ItemLookupResponse }>('/lookup/items', { params }),
    getProducts: (params: ProductLookupParams = {}) =>
      $api<{ data: ProductLookupResponse }>('/lookup/products', { params }),
    getGenders: () =>
      $api<{ data: LookupItem[] }>('/lookup/genders'),
    getPaymentTerms: () =>
      $api<{ data: LookupItem[] }>('/lookup/payment-terms'),
    getShipVia: () =>
      $api<{ data: LookupItem[] }>('/lookup/ship-via'),
    getFreightTerms: () =>
      $api<{ data: LookupItem[] }>('/lookup/freight-terms'),
    getFobPoint: () =>
      $api<{ data: LookupItem[] }>('/lookup/fob-point'),
    getSupplierCompanies: (params: SupplierCompanyLookupParams = {}) =>
      $api<{ data: SupplierCompanyLookupResponse }>('/lookup/supplier-companies', { params }),
    getSuppliers: async () => {
      const res = await $api<{ data: Array<{ id: number, username?: string, name?: string }> }>('/lookup/suppliers')
      return { ...res, data: normalizeUserLookupItems(res.data) }
    },
    getSupplierUsers: async (params: { customer_id?: number, exclude_user_id?: number } = {}) => {
      const res = await $api<{ data: Array<{ id: number, username?: string, name?: string }> }>('/lookup/supplier-users', { params })
      return { ...res, data: normalizeUserLookupItems(res.data) }
    },
    getPositions: () =>
      $api<{ data: PositionLookupItem[] }>('/lookup/positions'),
    getDepartments: () =>
      $api<{ data: DepartmentLookupItem[] }>('/lookup/departments'),
    getDocStatuses: () =>
      $api<{ data: DocStatusLookupItem[] }>('/lookup/doc-statuses'),
    getNationalities: () =>
      $api<{ data: PositionLookupItem[] }>('/lookup/nationalities'),
    getOrigins: () =>
      $api<{ data: LookupItem[] }>('/lookup/origins'),
    getEthnicities: () =>
      $api<{ data: PositionLookupItem[] }>('/lookup/ethnicities'),
    getMaritalStatuses: () =>
      $api<{ data: MaritalStatusLookupItem[] }>('/lookup/marital-statuses'),
    getEducationalAttainments: () =>
      $api<{ data: PositionLookupItem[] }>('/lookup/educational-attainments'),
    getCurrencies: () =>
      $api<{ data: CurrencyLookupItem[] }>('/lookup/currencies'),
    getTaxes: () =>
      $api<{ data: TaxLookupItem[] }>('/lookup/taxes'),
    getBanks: (params: BankLookupParams = {}) =>
      $api<{ data: BankLookupResponse }>('/lookup/banks', { params }),
    getQuotationReviewCriteria: () =>
      $api<{ data: Array<{ code: string, name: string, version?: string, description?: string }> }>('/lookup/quotation-review-criteria'),
  }
}
