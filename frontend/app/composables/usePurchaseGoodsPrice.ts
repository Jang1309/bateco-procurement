import type { GridListResponse, GridRequestPayload } from '~/composables/useAgGrid'

export interface PurchaseGoodsPriceLine {
  id: number
  import_batch_id: number
  import_batch_row_id: number

  import_file_name: string
  source_id?: string | null
  source_row_id?: string | null

  doc_date: string
  doc_no: string
  doc_code?: string | null
  doc_group?: string | null
  business_code?: string | null

  invoice_no?: string | null
  attached_doc_no?: string | null
  invoice_ref_no?: string | null
  doc_serial_no?: string | null
  description?: string | null
  description_ref?: string | null

  currency_code?: string | null
  exchange_rate: number | string

  supplier_id?: string | null
  supplier_code?: string | null
  supplier_name?: string | null

  item_id?: string | null
  item_code: string
  item_name: string
  unit_name?: string | null

  product_id?: string | null
  product_code?: string | null
  product_name?: string | null
  product_file_no?: string | null

  quantity: number | string

  unit_cost: number | string
  original_unit_cost: number | string
  unit_price: number | string
  original_unit_price: number | string
  total_cost: number | string

  amount: number | string
  amount2: number | string
  amount3: number | string
  amount4: number | string
  amount5: number | string

  expense_amount: number | string
  original_amount: number | string
  original_amount2: number | string
  original_amount3: number | string
  original_expense_amount: number | string

  trans_cost: number | string
  trans_amount: number | string
  total_amount: number | string

  note?: string | null
  created_at?: string | null
  updated_at?: string | null
}

export interface PurchaseGoodsPriceListPayload extends GridRequestPayload {
  filters?: Record<string, unknown>
}

export interface ImportPurchaseGoodsPriceResponse {
  message: string
  data: {
    uuid: string
    status: string
    original_file_name: string
    progress_percent: number
  }
}

export interface ImportBatchStatusResponse {
  data: {
    uuid: string
    import_type: string
    original_file_name: string
    status: string
    total_rows: number
    processed_rows: number
    success_rows: number
    failed_rows: number
    skipped_rows: number
    progress_percent: number
    error_message?: string | null
    queued_at?: string | null
    started_at?: string | null
    finished_at?: string | null
    created_at?: string | null
  }
}

export function usePurchaseGoodsPrice() {
  const { $api } = useNuxtApp()

  return {
    listPurchaseGoodsPrices: (params: Record<string, unknown>) =>
      $api<GridListResponse<PurchaseGoodsPriceLine>>('/purchase-goods-prices/list', {
        params
      }),

    importPurchaseGoodsPrice: (file: File, chunkSize = 1000) => {
      const formData = new FormData()
      formData.append('file', file)
      formData.append('chunk_size', String(chunkSize))

      return $api<ImportPurchaseGoodsPriceResponse>('/imports/purchase-goods-prices', {
        method: 'POST',
        body: formData
      })
    },

    getImportStatus: (uuid: string) =>
      $api<ImportBatchStatusResponse>(`/imports/${uuid}`),

    listImportErrors: (uuid: string, params: Record<string, unknown> = {}) =>
      $api(`/imports/${uuid}/errors`, {
        params
      })
  }
}
