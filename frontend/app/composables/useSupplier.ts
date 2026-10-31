import type { GridListResponse } from '~/composables/useAgGrid'

export type SupplierRow = { id: number, code?: string | null, name: string | null } & Record<string, unknown>

export type SupplierDetails = {
  id: number
  code?: string | null
  name: string | null
  name2?: string | null
  short_name?: string | null
  tax_reg_no?: string | null
  address?: string | null
  billing_address?: string | null
  representative_name?: string | null
  representative_tel?: string | null
  tel?: string | null
  representative_email?: string | null
  fax?: string | null
  birthday?: string | null
  bank_account_no?: string | null
  bank_id?: number | null
  bank_name?: string | null
  territory_code?: string | null
}

export type SupplierEmployeeRow = {
  user_id: number
  username: string
  name: string | null
  email: string | null
  tel: string | null
}

export type SupplierShowResponse = {
  message?: string
  data: {
    supplier: SupplierDetails
  }
}

export type SupplierUpdatePayload = {
  code?: string | null
  name?: string | null
  name2?: string | null
  short_name?: string | null
  tax_reg_no?: string | null
  address?: string | null
  billing_address?: string | null
  representative_name?: string | null
  representative_tel?: string | null
  tel?: string | null
  representative_email?: string | null
  fax?: string | null
  birthday?: string | null
  bank_account_no?: string | null
  bank_id?: number | null
  bank_name?: string | null
  territory_code?: string | null
}

export function useSupplier() {
  const { $api } = useNuxtApp()

  return {
    list: (params: Record<string, unknown>) =>
      $api<GridListResponse<SupplierRow>>('/suppliers', { params }),
    show: (id: number) =>
      $api<SupplierShowResponse>(`/suppliers/${id}`),
    showByCompanyCode: (companyCode: string) =>
      $api<SupplierShowResponse>(`/suppliers/by-code/${encodeURIComponent(companyCode)}`),
    update: (id: number, payload: SupplierUpdatePayload) =>
      $api<SupplierShowResponse>(`/suppliers/${id}`, { method: 'PUT', body: payload }),
    listEmployees: (id: number, params: Record<string, unknown>) =>
      $api<GridListResponse<SupplierEmployeeRow>>(`/suppliers/${id}/employees`, { params })
  }
}

export type SupplierCompanyFieldKey =
  | 'code'
  | 'name'
  | 'name2'
  | 'short_name'
  | 'tax_reg_no'
  | 'address'
  | 'billing_address'
  | 'representative_name'
  | 'representative_tel'
  | 'tel'
  | 'representative_email'
  | 'fax'
  | 'birthday'
  | 'bank_account_no'
  | 'bank_id'
  | 'territory_code'

export type SupplierCompanyFieldDef = {
  key: SupplierCompanyFieldKey
  label: string
  span?: 1 | 2
  multiline?: boolean
  email?: boolean
  inputType?: 'text' | 'email' | 'date' | 'textarea' | 'bank'
}

export type SupplierCompanyProfileRow = {
  columns: 2 | 3 | 4
  fields: SupplierCompanyFieldDef[]
}

export type SupplierCompanyProfileSection = {
  key: string
  title: string
  rows: SupplierCompanyProfileRow[]
}

type TranslateFn = (key: string) => string

export const SUPPLIER_COMPANY_FIELD_ICONS: Record<SupplierCompanyFieldKey, string> = {
  code: 'i-lucide-hash',
  name: 'i-lucide-building-2',
  name2: 'i-lucide-text',
  short_name: 'i-lucide-case-sensitive',
  tax_reg_no: 'i-lucide-receipt',
  address: 'i-lucide-map-pin',
  billing_address: 'i-lucide-file-text',
  representative_name: 'i-lucide-user-round',
  representative_tel: 'i-lucide-phone',
  tel: 'i-lucide-phone-call',
  representative_email: 'i-lucide-mail',
  fax: 'i-lucide-printer',
  birthday: 'i-lucide-calendar',
  bank_account_no: 'i-lucide-credit-card',
  bank_id: 'i-lucide-landmark',
  territory_code: 'i-lucide-map'
}

export const SUPPLIER_COMPANY_FIELD_ACCENT: Record<
  SupplierCompanyFieldKey,
  { icon: string, iconBox: string, card: string }
> = {
  code: { icon: 'qr-accent-icon--primary', iconBox: 'qr-accent-icon-box--primary', card: 'qr-accent-card--primary' },
  name: { icon: 'qr-accent-icon--sky', iconBox: 'qr-accent-icon-box--sky', card: 'qr-accent-card--sky' },
  name2: { icon: 'qr-accent-icon--violet', iconBox: 'qr-accent-icon-box--violet', card: 'qr-accent-card--violet' },
  short_name: { icon: 'qr-accent-icon--amber', iconBox: 'qr-accent-icon-box--amber', card: 'qr-accent-card--amber' },
  tax_reg_no: { icon: 'qr-accent-icon--sky', iconBox: 'qr-accent-icon-box--sky', card: 'qr-accent-card--sky' },
  address: { icon: 'qr-accent-icon--primary', iconBox: 'qr-accent-icon-box--primary', card: 'qr-accent-card--primary' },
  billing_address: { icon: 'qr-accent-icon--violet', iconBox: 'qr-accent-icon-box--violet', card: 'qr-accent-card--violet' },
  representative_name: { icon: 'qr-accent-icon--emerald', iconBox: 'qr-accent-icon-box--emerald', card: 'qr-accent-card--emerald' },
  representative_tel: { icon: 'qr-accent-icon--sky', iconBox: 'qr-accent-icon-box--sky', card: 'qr-accent-card--sky' },
  tel: { icon: 'qr-accent-icon--amber', iconBox: 'qr-accent-icon-box--amber', card: 'qr-accent-card--amber' },
  representative_email: { icon: 'qr-accent-icon--violet', iconBox: 'qr-accent-icon-box--violet', card: 'qr-accent-card--violet' },
  fax: { icon: 'qr-accent-icon--emerald', iconBox: 'qr-accent-icon-box--emerald', card: 'qr-accent-card--emerald' },
  birthday: { icon: 'qr-accent-icon--violet', iconBox: 'qr-accent-icon-box--violet', card: 'qr-accent-card--violet' },
  bank_account_no: { icon: 'qr-accent-icon--violet', iconBox: 'qr-accent-icon-box--violet', card: 'qr-accent-card--violet' },
  bank_id: { icon: 'qr-accent-icon--amber', iconBox: 'qr-accent-icon-box--amber', card: 'qr-accent-card--amber' },
  territory_code: { icon: 'qr-accent-icon--sky', iconBox: 'qr-accent-icon-box--sky', card: 'qr-accent-card--sky' }
}

export function buildSupplierCompanyProfileSections(t: TranslateFn): SupplierCompanyProfileSection[] {
  return [
    {
      key: 'general',
      title: t('common.sectionGeneral'),
      rows: [
        {
          columns: 2,
          fields: [
            { key: 'name', label: t('common.name') },
            { key: 'name2', label: t('pmsxSupplier.name2Label') }
          ]
        },
        {
          columns: 3,
          fields: [
            { key: 'code', label: t('common.code') },
            { key: 'short_name', label: t('pmsxSupplier.shortNameLabel') },
            { key: 'tax_reg_no', label: t('common.taxCode') }
          ]
        }
      ]
    },
    {
      key: 'contact',
      title: t('pmsxSupplier.sectionContact'),
      rows: [
        {
          columns: 2,
          fields: [
            { key: 'address', label: t('pmsxSupplier.addressLabel'), multiline: true, inputType: 'textarea' },
            { key: 'billing_address', label: t('pmsxSupplier.billingAddressLabel'), multiline: true, inputType: 'textarea' }
          ]
        },
        {
          columns: 4,
          fields: [
            { key: 'representative_name', label: t('pmsxSupplier.contactPersonLabel'), span: 2 },
            { key: 'representative_tel', label: t('pmsxSupplier.contactPersonTelLabel') },
            { key: 'tel', label: t('common.phone') }
          ]
        },
        {
          columns: 4,
          fields: [
            { key: 'representative_email', label: t('common.email'), email: true, inputType: 'email', span: 2 },
            { key: 'fax', label: t('pmsxSupplier.faxLabel') },
            { key: 'birthday', label: t('pmsxSupplier.birthdayLabel'), inputType: 'date' }
          ]
        },
        {
          columns: 4,
          fields: [
            { key: 'bank_account_no', label: t('pmsxSupplier.bankAccountLabel') },
            { key: 'bank_id', label: t('common.bankName'), inputType: 'bank', span: 2 },
            { key: 'territory_code', label: t('pmsxSupplier.territoryCodeLabel') }
          ]
        }
      ]
    }
  ]
}
