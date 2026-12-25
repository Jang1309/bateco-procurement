import type { GridListResponse } from '~/composables/useAgGrid'
import type { ItemSupplierQuotesData } from '~/composables/useQuotationManagement'

export type RequestInquiryRow = Record<string, unknown>

export type RequestInquiryDetailRow = Record<string, unknown>

export type PrDocumentApiKind = 'hh' | 'tt' | 'nl'

export interface RequestInquiryShowResponse {
  success: boolean
  message?: string
  data: RequestInquiryRow
}

function apiBase(kind: PrDocumentApiKind = 'hh'): string {
  if (kind === 'tt') return '/goods-requests/purchase-request'
  if (kind === 'nl') return '/goods-requests/purchase-request-exception'
  return '/goods-requests/request-inquiry'
}

export function useRequestInquiry(kind: PrDocumentApiKind = 'hh') {
  const { $api } = useNuxtApp()
  const base = apiBase(kind)

  return {
    list: (params: Record<string, unknown>) =>
      $api<GridListResponse<RequestInquiryRow>>(base, { params }),

    show: (bizDocId: string | number) =>
      $api<RequestInquiryShowResponse>(`${base}/${bizDocId}`),

    listItems: (bizDocId: string | number, params: Record<string, unknown>) =>
      $api<GridListResponse<RequestInquiryDetailRow>>(`${base}/${bizDocId}/items`, { params }),

    getItemSupplierQuotes: (rowId: string) =>
      $api<{ success: boolean, data: ItemSupplierQuotesData }>(`${base}/items/${encodeURIComponent(rowId)}/supplier-quotes`),

    nextDocNo: (params?: { doc_date?: string }) =>
      $api<{ success: boolean, data: { doc_no: string } }>(`${base}/next-doc-no`, { params }),

    create: (payload: Record<string, unknown>) =>
      $api<RequestInquiryShowResponse>(base, {
        method: 'POST',
        body: payload
      })
  }
}
