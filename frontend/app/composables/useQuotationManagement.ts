import { expandGridHttpQuery, type GridListResponse, type GridRequestPayload } from '~/composables/useAgGrid'

/** useAsyncData key of the supplier sidebar's "needs a reply" count. */
export const SUPPLIER_PENDING_QUOTATIONS_KEY = 'supplier-pending-quotations'

export function buildTimestampedCode(prefix: string, index: number): string {
  const now = new Date()
  const date = [
    now.getFullYear(),
    String(now.getMonth() + 1).padStart(2, '0'),
    String(now.getDate()).padStart(2, '0')
  ].join('')
  const time = [
    String(now.getHours()).padStart(2, '0'),
    String(now.getMinutes()).padStart(2, '0'),
    String(now.getSeconds()).padStart(2, '0'),
    String(now.getMilliseconds()).padStart(3, '0')
  ].join('')
  const nonce = Math.floor(Math.random() * 90) + 10
  return `${prefix}-${date}-${time}-${String(index).padStart(2, '0')}-${nonce}`
}

export function toNumber(value: unknown): number {
  if (value === null || value === undefined || value === '') return 0

  const num
    = typeof value === 'string'
      ? Number(value.replace(/,/g, '').trim())
      : Number(value)

  return Number.isFinite(num) ? num : 0
}

function expandStepOneQueryParams(payload: Record<string, unknown>): Record<string, unknown> {
  const expanded = expandGridHttpQuery(payload as GridRequestPayload) as Record<string, unknown>
  const result: Record<string, unknown> = { ...expanded }

  for (const listKey of ['item_group_codes', 'manufacturer_codes'] as const) {
    const raw = payload[listKey]
    delete result[listKey]
    if (!Array.isArray(raw) || raw.length === 0) continue
    let idx = 0
    for (const item of raw) {
      let s = ''
      if (typeof item === 'string' || typeof item === 'number') {
        s = String(item).trim()
      } else if (item != null && typeof item === 'object' && 'code' in item) {
        s = String((item as { code?: unknown }).code ?? '').trim()
      }
      if (!s) continue
      result[`${listKey}[${idx}]`] = s
      idx++
    }
  }

  return result
}

export type QuotationRequestListRow = Record<string, unknown>

export interface QuotationRequestItemRow {
  id?: number
  status?: string
  status_label?: string
  quotation_request_id?: number
  project_code?: string
  item_group_code?: string
  item_group_name?: string
  item_code?: string
  item_name?: string
  specifications?: string | null
  unit?: string
  quantity?: number | string
  original_amount?: number | string
  estimated_quotation_date?: string | null
  estimated_time_delivery?: string | null
  project_name?: string | null
  current_quantity?: number | string | null
  customer_name?: string | null
  request_description?: string | null
  remark?: string | null
  arr_row_id_pr?: string[] | string
  arr_company_code?: string[] | string
  cancel_reason?: string | null
  created_at?: string
  updated_at?: string
}

export interface SupplierSuggestion {
  id: number
  name: string
  match: 'code' | 'similar'
  /** Times asked for a quote / times bought, within the history window. */
  count: number
  bought: number
  /** How many of the `total` selected lines this supplier was asked about before. */
  lines: number
  total: number
  last_date: string
}

export interface QuotationAttachment {
  id: number
  original_name: string
  file_size: number
  created_at: string | null
}

/** Currency picked in the Excel file; null for files issued before it could be picked there. */
export type ImportedReplyCurrency = { code: string, rate: number | null }

/** A line read from the supplier's filled Excel template (see QuotationTemplateService). */
export type ImportedReplyItem = { row: number, id: number } & (
  | { response_type: 'no_quote', no_quote_reason: string }
  | {
    response_type: 'quote'
    moq: number
    unit_price_before_tax: number
    vat_rate: number | null
    tax_code?: string
    tax_name?: string
    lead_time_days: number | null
    origin: string | null
    /** Present only on lines where Bateco left the unit blank. */
    unit?: string | null
    /** Absent in files issued before this column existed. */
    invoice_item_name?: string | null
    quote_valid_until?: string | null
    manufacturer: string | null
    specification: string | null
    remark: string | null
  }
)

export interface QuotationRequestEditResponse {
  success: boolean
  message: string
  data: {
    quotation_request: Record<string, unknown>
    quotation_request_items: QuotationRequestItemRow[]
  }
}

export interface ListResponse<T> {
  success: boolean
  message: string
  data: {
    items: T[]
    pagination: { total: number }
  }
}

export interface StepTwoSourceRow {
  project_code?: string | null
  specifications?: string | null
  item_code: string
  item_name: string
  unit: string
  original_amount: number | string
  quantity: number | string
  estimated_quotation_date?: string | null
  estimated_time_delivery?: string | null
  project_name?: string | null
  current_quantity?: number | string | null
  remark?: string | null
  arr_row_id_pr: string[] | string
}

export interface StepTwoRequestItemPayload {
  arr_row_id_pr: string[]
}

export interface StepTwoRequestPayload {
  code?: string
  status?: 'draft'
  person_in_charge_user_id: number
  items: StepTwoRequestItemPayload[]
}

export interface StepTwoRow extends StepTwoSourceRow {
  assignee_name?: string | null
  assignee_user_id?: number | null
}

export interface CreateQuotationRequestsResponse {
  success: boolean
  message: string
}

export type SupplierQuotationRow = {
  id: number
  biz_doc_id_qr?: string
  quotation_code?: string
  code?: string
  status: string
  doc_status?: number | null
  status_label?: string
  request_date: string | null
  expired_date: string | null
  quotation_request_expired_date?: string | null
  quote_date?: string | null
  company_code: string
  supplier_name?: string | null
  quotation_request_code: string
  quotation_request_id?: number | null
  person_in_charge_username: string
  person_in_charge_lookup_label?: string | null
  created_by_username?: string | null
  responder?: number | null
  responder_username?: string | null
  responder_lookup_label?: string | null
  currency_name?: string | null
  currency_code?: string | null
  currency_rate?: number | string | null
  description?: string | null
  cancel_reason?: string | null
  payment_terms_code?: string | null
  payment_terms_note?: string | null
  ship_via_code?: string | null
  freight_terms_code?: string | null
  fob_point_code?: string | null
  port_of_loading?: string | null
  address?: string | null
  employee_name?: string | null
  employee_plain_name?: string | null
  total_amount0?: number | string | null
  total_amount3?: number | string | null
  total_amount?: number | string | null
  total_original_amount0?: number | string | null
  total_original_amount3?: number | string | null
  total_original_amount?: number | string | null
  created_at: string | null
  updated_at: string | null
  is_response_locked?: boolean
}

export type QuotationItemForReply = {
  id: number
  quotation_request_item_id: number
  status?: string
  request_project_code?: string
  request_item_group_code?: string
  item_group_name?: string
  request_item_code?: string
  item_name: string
  request_item_status?: string
  request_original_amount?: number | string | null
  request_cancel_reason?: string | null
  specification?: string | null
  manufacturer?: string | null
  invoice_item_name?: string | null
  quote_valid_until?: string | null
  unit: string
  /** Bateco left the unit blank, so the supplier may fill it. */
  unit_from_supplier?: boolean
  request_quantity: number | string
  request_pakd_estimated_quotation_date?: string | null
  request_pakd_estimated_time_delivery?: string | null
  request_pakd_specifications?: string | null
  request_pakd_remark?: string | null
  project_name?: string | null
  current_quantity?: number | string | null
  moq?: number | string | null
  unit_price_before_tax?: number | string | null
  tax_code?: string | null
  tax_name?: string | null
  vat_rate?: number | string | null
  unit_price_after_tax?: number | string | null
  tax_amount?: number | string | null
  tax_amount_vnd?: number | string | null
  total_amount?: number | string | null
  total_amount_foreign?: number | string | null
  total_amount_vnd?: number | string | null
  lead_time_days?: number | string | null
  origin?: string | null
  origin_name?: string | null
  no_quote_reason?: string | null
  return_reason?: string | null
  cancel_reason?: string | null
  remark?: string | null
}

export type QuotationReviewListRow = {
  id: number
  code: string
  quotation_request_id: number
  quotation_request_code: string
  person_in_charge_username?: string | null
  status: string
  status_label?: string
  created_at: string | null
  updated_at: string | null
  permissions?: QuotationReviewPermissions
}

export type QuotationReviewCriterion = {
  id?: number
  criterion_id?: number
  name?: string
  criterion_name?: string
  criterion_snapshot?: Record<string, unknown>
  prompt?: string
  created_at?: string | null
  updated_at?: string | null
}

export type QuotationReviewCriterionPayload = {
  name: string
  prompt: string
}

export type QuotationReviewSkillFinding = {
  skill_name: string
  finding: string
  score_contribution?: number | string | null
  score_reason?: string | null
}

export type QuotationReviewCandidateAnalysis = {
  strengths?: string[]
  weaknesses?: string[]
  risks?: string[]
  missing_information?: string[]
  skill_findings?: QuotationReviewSkillFinding[]
}

export type QuotationReviewCandidate = {
  id: number
  quotation_item_id: number
  quotation_id?: number | null
  quotation_code?: string | null
  company_code: string
  company_name?: string
  score?: number | string | null
  rank?: number | null
  evaluation_reason?: string | null
  analysis?: QuotationReviewCandidateAnalysis
}

export type QuotationReviewComparison = {
  id?: number
  compared_quotation_item_id: number
  comparison_details?: Record<string, unknown>
}

export type QuotationReviewComparisonCandidate = {
  supplier_quotation: string
  score_contribution: number | null
  finding: string
  score_reason: string
}

export type QuotationReviewComparisonCriterion = {
  criterion_name: string
  candidates: QuotationReviewComparisonCandidate[]
}

export type QuotationReviewComparisonMatrix = {
  suppliers: string[]
  criteria: QuotationReviewComparisonCriterion[]
}

export type QuotationReviewSelectionPayloadItem = {
  quotation_review_item_id: number
  selected_quotation_item_id: number
  remark?: string
}

export type QuotationReviewItemDetail = {
  id: number
  quotation_request_item_id: number
  item_group_code?: string
  item_group_name?: string
  item_code: string
  item_name: string
  unit?: string
  quantity?: number | string | null
  recommended_quotation_item_id?: number | null
  recommendation_reason?: string | null
  selected_quotation_item_id?: number | null
  remark?: string | null
  candidates: QuotationReviewCandidate[]
  comparisons: QuotationReviewComparison[]
}

export type ItemSupplierQuote = {
  quotation_item_id: number
  quotation_id: number
  quotation_code?: string | null
  company_code: string
  company_name?: string | null
  quote: Record<string, unknown>
  quotation_header: Record<string, unknown>
  lead_time_days?: number | null
  origin?: string | null
  manufacturer?: string | null
  ai_score?: number | string | null
  ai_rank?: number | null
  ai_evaluation_reason?: string | null
  is_recommended: boolean
  is_selected: boolean
}

export type ItemSupplierQuotesData = {
  request_item_id?: number | null
  quotation_request_code?: string | null
  review: {
    id: number
    review_item_id: number
    code: string
    status: string
    recommendation_reason?: string | null
  } | null
  quotes: ItemSupplierQuote[]
}

export type QuotationReviewPermissions = {
  can_view: boolean
  can_edit: boolean
  can_update_selection?: boolean
  can_submit: boolean
  can_run_evaluation?: boolean
  can_approve: boolean
  can_approve_level1?: boolean
  can_approve_level2?: boolean
  can_reject?: boolean
  can_cancel: boolean
}

export type QuotationReviewDetail = {
  review: {
    id: number
    code: string
    quotation_request_id: number
    quotation_request_code: string
    status: string
    status_label?: string
    created_by_user_id: number
    created_by_username?: string | null
    person_in_charge_user_id: number
    person_in_charge_username?: string | null
    ai_summary?: string | null
    rejection_reason?: string | null
    cancel_reason?: string | null
    biz_doc_id_qc?: string | null
    qc_doc_no?: string | null
    qc_doc_status?: number | null
    created_at?: string | null
    updated_at?: string | null
  }
  criteria: QuotationReviewCriterion[]
  items: QuotationReviewItemDetail[]
  permissions: QuotationReviewPermissions
  available_actions?: string[]
}

export type QuotationReviewDetailResponse = {
  success: boolean
  message: string
  data: QuotationReviewDetail
}

export type QuotationReviewItemPatchResponse = {
  success: boolean
  message: string
  data: { review_item: QuotationReviewItemDetail }
}

export type QuotationReviewApi = ReturnType<typeof createQuotationReviewApi>

function createQuotationReviewApi($api: ReturnType<typeof useNuxtApp>['$api']) {
  return {
    list: (params: Record<string, unknown>) =>
      $api<GridListResponse<QuotationReviewListRow>>('/quotation-review/list', {
        params: expandGridHttpQuery(params as GridRequestPayload)
      }),

    listEligibleRfqs: (params: Record<string, unknown>) =>
      $api<GridListResponse<Record<string, unknown>>>('/quotation-review/eligible-rfqs', {
        params: expandGridHttpQuery(params as GridRequestPayload)
      }),

    listItemCandidates: (reviewItemId: number, params: Record<string, unknown>) =>
      $api<GridListResponse<Record<string, unknown>>>(`/quotation-review/items/${reviewItemId}/candidates`, {
        params: expandGridHttpQuery(params as GridRequestPayload)
      }),

    getItemComparisonMatrix: (reviewItemId: number) =>
      $api<{ success: boolean, message: string, data: QuotationReviewComparisonMatrix }>(`/quotation-review/items/${reviewItemId}/comparison`),

    listCriteria: (search?: string) =>
      $api<{ success: boolean, message: string, data: QuotationReviewCriterion[] }>('/quotation-review/criteria', {
        params: search ? { search } : undefined
      }),

    listCriteriaManage: (search?: string) =>
      $api<{ success: boolean, message: string, data: QuotationReviewCriterion[] }>('/quotation-review/criteria/manage', {
        params: search ? { search } : undefined
      }),

    createCriterion: (payload: QuotationReviewCriterionPayload) =>
      $api<{ success: boolean, message: string, data: QuotationReviewCriterion }>('/quotation-review/criteria', {
        method: 'POST',
        body: payload
      }),

    updateCriterion: (id: number, payload: Partial<QuotationReviewCriterionPayload>) =>
      $api<{ success: boolean, message: string, data: QuotationReviewCriterion }>(`/quotation-review/criteria/${id}`, {
        method: 'PUT',
        body: payload
      }),

    deleteCriterion: (id: number) =>
      $api<{ success: boolean, message: string }>(`/quotation-review/criteria/${id}`, {
        method: 'DELETE'
      }),

    createFromRfq: (payload: {
      quotation_request_id: number
      criteria_ids: number[]
      run_evaluation?: boolean
    }) =>
      $api<QuotationReviewDetailResponse>('/quotation-review/create-from-rfq', {
        method: 'POST',
        body: payload
      }),

    findActiveByRfq: (quotationRequestId: number) =>
      $api<{
        success: boolean
        message: string
        data: { review: { id: number, code: string, status: string, status_label?: string } | null }
      }>(`/quotation-review/by-rfq/${quotationRequestId}`),

    getDetail: (id: number) =>
      $api<QuotationReviewDetailResponse>(`/quotation-review/${id}`),

    runEvaluation: (id: number) =>
      $api<QuotationReviewDetailResponse>(`/quotation-review/${id}/evaluate`, {
        method: 'POST'
      }),

    updateSelections: (id: number, items: QuotationReviewSelectionPayloadItem[]) =>
      $api<QuotationReviewDetailResponse>(`/quotation-review/${id}/selections`, {
        method: 'PATCH',
        body: { items }
      }),

    submit: (id: number, description: string, items: QuotationReviewSelectionPayloadItem[]) =>
      $api<QuotationReviewDetailResponse>(`/quotation-review/${id}/submit`, {
        method: 'POST',
        body: { description, items }
      }),

    approve: (id: number) =>
      $api<QuotationReviewDetailResponse>(`/quotation-review/${id}/approve`, {
        method: 'POST'
      }),

    reject: (id: number, rejectionReason: string) =>
      $api<QuotationReviewDetailResponse>(`/quotation-review/${id}/reject`, {
        method: 'POST',
        body: { rejection_reason: rejectionReason }
      }),

    cancel: (id: number, cancelReason: string) =>
      $api<QuotationReviewDetailResponse>(`/quotation-review/${id}/cancel`, {
        method: 'POST',
        body: { cancel_reason: cancelReason }
      })
  }
}

export function useQuotationReview(): QuotationReviewApi {
  const { $api } = useNuxtApp()
  return createQuotationReviewApi($api)
}

export function useQuotationManagement() {
  const { $api } = useNuxtApp()
  const config = useRuntimeConfig()
  const auth = useAuth()
  const { language } = useAppLanguage()
  const review = createQuotationReviewApi($api)

  return {
    review,

    listQuotationRequests: (params: Record<string, unknown>) =>
      $api<GridListResponse<QuotationRequestListRow>>('/quotation-request/list', { params }),

    singleCancelQuotationRequest: (id: number, cancelReason: string) =>
      $api(`/quotation-request/cancel/${id}`, {
        method: 'PUT',
        body: { cancel_reason: cancelReason }
      }),

    getQuotationRequestForEdit: (id: number) =>
      $api<QuotationRequestEditResponse>(`/quotation-request/edit/${id}`),

    getItemSupplierQuotes: (itemId: number) =>
      $api<{ success: boolean, data: ItemSupplierQuotesData }>(`/quotation-request/items/${itemId}/supplier-quotes`),

    listQuotationRequestEditItems: (id: number, params: Record<string, unknown>) =>
      $api<GridListResponse<QuotationRequestItemRow>>(`/quotation-request/edit/${id}/items`, { params }),

    getSupplierSuggestions: (id: number, itemIds: number[]) =>
      $api<{ data: SupplierSuggestion[] }>(`/quotation-request/edit/${id}/supplier-suggestions`, {
        params: { item_ids: itemIds.join(',') }
      }),

    updateQuotationRequest: (payload: Record<string, unknown>) =>
      $api<{ success: boolean, message: string, data: unknown }>('/quotation-request/update', { method: 'PUT', body: payload }),

    deleteQuotationRequestItems: (itemIds: number[]) => {
      const ids = itemIds.filter(id => Number.isInteger(id) && id > 0)
      if (ids.length === 0) {
        return Promise.reject(new Error('itemIds required'))
      }
      if (ids.length === 1) {
        return $api<{ success: boolean, message: string, data: { deleted_count: number } }>(
          `/quotation-request/delete/${ids[0]}/item`,
          { method: 'DELETE' }
        )
      }
      return $api<{ success: boolean, message: string, data: { deleted_count: number } }>(
        '/quotation-request/delete/items',
        {
          method: 'DELETE',
          body: { item_ids: ids }
        }
      )
    },

    deleteQuotationRequestItem: (id: number) =>
      $api<{ success: boolean, message: string, data: { deleted_count: number } }>(
        `/quotation-request/delete/${id}/item`,
        { method: 'DELETE' }
      ),

    getStepOneSource: (payload: Record<string, unknown>) =>
      $api<ListResponse<StepTwoSourceRow>>('/quotation-request/step-1', {
        params: expandStepOneQueryParams(payload)
      }),

    createStepTwoRequests: (requests: StepTwoRequestPayload[]) =>
      $api<CreateQuotationRequestsResponse>('/quotation-request/step-2', {
        method: 'POST',
        body: { requests }
      }),

    addItemsToRequest: (requestId: number, items: StepTwoRequestItemPayload[]) =>
      $api<{ success: boolean, message: string, data: { added_count: number } }>(
        `/quotation-request/${requestId}/add-items`,
        {
          method: 'POST',
          body: { items }
        }
      ),

    sendQuotationRequest: (id: number) =>
      $api<{ success: boolean, message: string }>(`/quotation-request/send/${id}`, { method: 'PUT' }),

    completeQuotationRequest: (id: number) =>
      $api<{ success: boolean, message: string }>(`/quotation-request/complete/${id}`, { method: 'PUT' }),

    extendQuotationRequest: (id: number, expiredDate: string) =>
      $api<{ success: boolean, message: string }>(`/quotation-request/extend/${id}`, {
        method: 'PUT',
        body: { expired_date: expiredDate }
      }),

    cancelQuotationRequestItems: (itemIds: number[], cancelReason: string) => {
      const ids = itemIds.filter(id => Number.isInteger(id) && id > 0)
      if (ids.length === 0) {
        return Promise.reject(new Error('itemIds required'))
      }
      if (ids.length === 1) {
        return $api<{ success: boolean, message: string, data?: { updated_count: number } }>(
          `/quotation-request/items/${ids[0]}/cancel`,
          {
            method: 'PUT',
            body: { cancel_reason: cancelReason }
          }
        )
      }
      return $api<{ success: boolean, message: string, data?: { updated_count: number } }>(
        '/quotation-request/items/cancel',
        {
          method: 'PUT',
          body: {
            cancel_reason: cancelReason,
            item_ids: ids
          }
        }
      )
    },

    cancelQuotationRequestItem: (itemId: number, cancelReason: string) =>
      $api<{ success: boolean, message: string, data?: { updated_count: number } }>(
        `/quotation-request/items/${itemId}/cancel`,
        {
          method: 'PUT',
          body: { cancel_reason: cancelReason }
        }
      ),

    returnQuotation: (quotationId: number, payload: { items: Array<{ id: number, return_reason: string }> }) =>
      $api<{ success: boolean, message: string }>(`/quotations/${quotationId}/return`, {
        method: 'PUT',
        body: payload
      }),

    cancelQuotation: (quotationId: number, cancelReason: string) =>
      $api<{ success: boolean, message: string }>(`/quotations/${quotationId}/cancel`, {
        method: 'POST',
        body: { cancel_reason: cancelReason }
      }),

    cancelQuotationItems: (quotationId: number, itemIds: number[], cancelReason: string) => {
      const ids = itemIds.filter(id => Number.isInteger(id) && id > 0)
      if (ids.length === 0) {
        return Promise.reject(new Error('itemIds required'))
      }
      return $api<{ success: boolean, message: string, data?: { updated_count: number } }>(
        `/quotations/${quotationId}/items/cancel`,
        {
          method: 'PUT',
          body: {
            cancel_reason: cancelReason,
            item_ids: ids
          }
        }
      )
    },

    extendQuotation: (quotationId: number, expiredDate: string) =>
      $api<{ success: boolean, message: string }>(`/quotations/${quotationId}/extend`, {
        method: 'PUT',
        body: { expired_date: expiredDate }
      }),

    updateQuotationItem: (quotationId: number, itemId: number, payload: { item_code?: string, estimated_quotation_date?: string }) =>
      $api<{
        success: boolean
        message: string
        data: { item_code?: string, item_name?: string, item_group_code?: string, item_group_name?: string, unit?: string, estimated_quotation_date?: string }
      }>(`/quotations/${quotationId}/items/${itemId}`, {
        method: 'PUT',
        body: payload
      }),

    listQuotations: (params: Record<string, unknown>) =>
      $api<GridListResponse<SupplierQuotationRow>>('/supplier/quotations', { params }),

    getSupplierQuotation: (quotationId: number) =>
      $api<{ success: boolean, message: string, data: SupplierQuotationRow }>(`/supplier/quotations/${quotationId}`),

    listAllQuotations: (params: Record<string, unknown>) =>
      $api<GridListResponse<SupplierQuotationRow>>('/quotations/list', { params }),

    listQuotationItems: (quotationId: number, params: Record<string, unknown>) =>
      $api<GridListResponse<QuotationItemForReply>>(`/quotations/${quotationId}/items`, { params }),

    listQuotationItemsForReply: (quotationId: number, params: Record<string, unknown>) =>
      $api<GridListResponse<QuotationItemForReply>>(`/supplier/quotations/${quotationId}/items`, { params }),

    listQuotationAttachments: (scope: 'supplier' | 'internal', quotationId: number) =>
      $api<{ data: QuotationAttachment[] }>(`${scope === 'supplier' ? '/supplier' : ''}/quotations/${quotationId}/attachments`),

    downloadQuotationAttachment: (scope: 'supplier' | 'internal', quotationId: number, id: number) =>
      $api<Blob>(`${scope === 'supplier' ? '/supplier' : ''}/quotations/${quotationId}/attachments/${id}`, { responseType: 'blob' }),

    uploadQuotationAttachment: (quotationId: number, file: File) => {
      const body = new FormData()
      body.append('file', file)
      return $api<{ data: QuotationAttachment }>(`/supplier/quotations/${quotationId}/attachments`, { method: 'POST', body })
    },

    deleteQuotationAttachment: (quotationId: number, id: number) =>
      $api<{ message: string }>(`/supplier/quotations/${quotationId}/attachments/${id}`, { method: 'DELETE' }),

    downloadQuotationTemplate: (quotationId: number, lang: 'vi' | 'en') =>
      $api<Blob>(`/quotations/${quotationId}/template`, { params: { lang } }),

    downloadSupplierQuotationTemplate: (quotationId: number, lang: 'vi' | 'en') =>
      $api<Blob>(`/supplier/quotations/${quotationId}/template`, { params: { lang } }),

    /** XHR instead of $api because fetch cannot report upload progress. */
    readSupplierQuotationTemplate: (quotationId: number, file: File, onProgress?: (percent: number) => void) =>
      new Promise<{ message: string, data: { currency: ImportedReplyCurrency | null, items: ImportedReplyItem[], errors: string[] } }>((resolve, reject) => {
        const body = new FormData()
        body.append('file', file)
        const xhr = new XMLHttpRequest()
        xhr.open('POST', `${config.public.apiBase}/supplier/quotations/${quotationId}/template`)
        xhr.withCredentials = Boolean(config.public.authRefreshHttpOnly)
        xhr.setRequestHeader('Accept', 'application/json')
        xhr.setRequestHeader('Accept-Language', language.value === 'en' ? 'en' : 'vi')
        if (auth.accessToken.value) xhr.setRequestHeader('Authorization', `Bearer ${auth.accessToken.value}`)
        xhr.upload.onprogress = (event) => {
          if (event.lengthComputable) onProgress?.(Math.round((event.loaded / event.total) * 100))
        }
        xhr.onload = () => {
          let payload: unknown
          try {
            payload = xhr.responseText ? JSON.parse(xhr.responseText) : null
          } catch {
            payload = null
          }
          if (xhr.status >= 200 && xhr.status < 300 && payload) resolve(payload as never)
          else reject({ status: xhr.status, statusCode: xhr.status, data: payload })
        }
        xhr.onerror = () => reject({ status: 0, data: null })
        xhr.send(body)
      }),

    respondToQuotation: (
      quotationId: number,
      payload: {
        currency_code: string
        currency_rate?: number | null
        description?: string | null
        payment_terms_code?: string | null
        payment_terms_note?: string | null
        ship_via_code?: string | null
        freight_terms_code?: string | null
        fob_point_code?: string | null
        port_of_loading?: string | null
        items: Array<{
          id: number
          response_type: 'quote' | 'no_quote'
          moq?: number | null
          unit_price_before_tax?: number | null
          tax_code?: string | null
          vat_rate?: number | null
          unit_price_after_tax?: number | null
          lead_time_days?: number | null
          origin?: string | null
          manufacturer?: string | null
          invoice_item_name?: string | null
          quote_valid_until?: string | null
          unit?: string | null
          specification?: string | null
          remark?: string | null
          no_quote_reason?: string
        }>
      }
    ) =>
      $api<{ success: boolean, message: string }>(`/supplier/quotations/${quotationId}/respond`, { method: 'PUT', body: payload }),

    getSupplierQuotationItems: (quotationRequestId: number, params: Record<string, unknown>) =>
      $api<GridListResponse<QuotationRequestItemRow>>(`/supplier/quotation-request/${quotationRequestId}/items`, { params }),

    listAllQuotationDocs: (params: Record<string, unknown>) =>
      $api<GridListResponse<SupplierQuotationRow>>('/quotation-doc/list', { params }),

    listQuotationDocItems: (bizDocId: string, params: Record<string, unknown>) =>
      $api<GridListResponse<QuotationItemForReply>>(`/quotation-doc/${bizDocId}/items`, { params })
  }
}
