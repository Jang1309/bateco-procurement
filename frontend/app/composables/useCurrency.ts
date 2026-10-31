import type { GridListResponse } from '~/composables/useAgGrid'

export interface CurrencyRow {
  id: number
  code: string
  name: string
  name_english?: string
  subunit?: string
  subunit_english?: string
  symbol: string
  rate_operator: number
  decimal_round: number
  format?: string | null
  money_diff_value?: number
  vat_diff_value?: number
  segment_account1?: string
  segment_account2?: string
  segment_account3?: string
  currency_detail_id?: number | null
  start_date?: string | null
  buying_rate?: number | null
  selling_rate?: number | null
  description?: string | null
}

export interface CurrencyWriteBody {
  code: string
  name: string
  name_english: string
  subunit: string
  subunit_english: string
  symbol: string
  decimal_round: number
  money_diff_value: number
  vat_diff_value: number
  rate_operator: boolean
  segment_account1: string
  segment_account2: string
  segment_account3: string
  start_date: string
  buying_rate: number
  selling_rate: number
  description: string
}

export function useCurrency() {
  const { $api } = useNuxtApp()

  return {
    list: (params: Record<string, unknown>) =>
      $api<GridListResponse<CurrencyRow>>('/currencies', { params }),
    show: (id: number) =>
      $api<{ data: CurrencyRow }>(`/currencies/${id}`),
    create: (body: CurrencyWriteBody) =>
      $api('/currencies', { method: 'POST', body }),
    update: (id: number, body: Partial<CurrencyWriteBody>) =>
      $api(`/currencies/${id}`, { method: 'PUT', body }),
    delete: (id: number) =>
      $api(`/currencies/${id}`, { method: 'DELETE' })
  }
}
