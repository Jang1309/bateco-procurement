import type { ColDef, ICellRendererParams } from 'ag-grid-community'
import { formatDateTime, formatNumber, parseLocaleNumber } from '~/composables/useFormat'

function normalizeStatusSlug(value: unknown): string {
  return String(value ?? '').trim().toLowerCase()
}

export function normalizeQuotationStatus(value: unknown): string {
  return normalizeStatusSlug(value)
}

/** Map Bravo B30BizDoc.DocStatus → slug nội bộ (dùng cho action/badge trên page Quotation docs). */
export function slugFromBravoDocStatus(docStatus: unknown): string {
  const key = Number(docStatus)
  if (!Number.isFinite(key)) return ''
  switch (key) {
    case 0:
      return 'draft'
    case 1:
      return 'pending_response'
    case 2:
      return 'pending_evaluation'
    case 4:
      return 'completed'
    case 6:
      return 'responded'
    case 9:
      return 'cancelled'
    default:
      return ''
  }
}

/** Ưu tiên DocStatus Bravo; fallback normalize status text/slug. */
export function resolveQuotationDocRowStatus(row: {
  doc_status?: unknown
  status?: unknown
} | null | undefined): string {
  if (!row) return ''
  const fromDoc = slugFromBravoDocStatus(row.doc_status)
  if (fromDoc) return fromDoc
  return normalizeQuotationStatus(row.status)
}

export function normalizeOriginDisplayText(value: unknown): string {
  const text = String(value ?? '').trim()
  if (!text || text.toLowerCase() === 'null' || text.toLowerCase() === 'undefined') {
    return ''
  }
  return text
}

export function filterOriginLookupItems<T extends { code?: unknown, name?: unknown }>(items: T[] | null | undefined): Array<{ code: string, name: string }> {
  return (items ?? [])
    .map((item) => ({
      code: normalizeOriginDisplayText(item.code).toUpperCase(),
      name: normalizeOriginDisplayText(item.name)
    }))
    .filter(item => item.code.length === 2 && item.name.length > 0)
}

export const normalizeReviewStatus = normalizeQuotationStatus

export function quotationItemIsNoQuoteLine(status: unknown): boolean {
  return normalizeQuotationStatus(status) === 'no_quote'
}

export function quotationItemBuyerCanReturn(status: unknown): boolean {
  const s = normalizeQuotationStatus(status)
  return s === 'responded' || s === 'no_quote'
}

export function quotationItemBuyerCanCancel(status: unknown): boolean {
  const s = normalizeQuotationStatus(status)
  return s !== 'cancelled' && s !== 'completed'
}

export function formatResponseSummary(status: unknown, t: (key: string) => string): string {
  const s = normalizeQuotationStatus(status)
  if (s === 'responded') return t('quotation.responseSummaryQuote')
  if (s === 'no_quote') return t('common.statusNoQuote')
  if (s === 'returned') return t('quotation.responseSummaryReturned')
  return t('common.statusPendingResponse')
}

export type QuotationStatusLabelContext = 'buyer' | 'supplier' | 'matrix'

const STATUS_LABEL_KEYS: Record<QuotationStatusLabelContext, Record<string, string>> = {
  buyer: {
    draft: 'common.statusDraft',
    pending_response: 'quotation.statusPendingResponseBuyer',
    pending_evaluation: 'common.statusPendingEvaluation',
    returned: 'quotation.statusReturned',
    responded: 'quotation.statusResponded',
    no_quote: 'common.statusNoQuote',
    completed: 'common.statusCompleted',
    cancelled: 'common.statusCancelled'
  },
  supplier: {
    draft: 'common.statusDraft',
    pending_response: 'quotation.supplierStatusNeedResponse',
    pending_evaluation: 'quotation.supplierStatusWaitingBuyer',
    returned: 'quotation.supplierStatusNeedResubmit',
    responded: 'quotation.statusResponded',
    no_quote: 'common.statusNoQuote',
    completed: 'common.statusCompleted',
    cancelled: 'common.statusCancelled'
  },
  matrix: {
    draft: 'common.statusDraft',
    pending_response: 'common.statusPendingResponse',
    pending_evaluation: 'quotation.matrixStatusSubmitted',
    returned: 'common.statusReturned',
    responded: 'quotation.matrixStatusQuoted',
    no_quote: 'common.statusNoQuote',
    completed: 'common.statusCompleted',
    cancelled: 'common.statusCancelled'
  }
}

export function formatQuotationStatusLabel(
  value: unknown,
  t: (key: string) => string,
  context: QuotationStatusLabelContext = 'buyer'
): string {
  const raw = normalizeQuotationStatus(value)
  if (!raw) return ''
  const key = STATUS_LABEL_KEYS[context][raw]
  return key ? t(key) : raw
}

export function quotationStatusLabelField(field: string): string {
  return field === 'status' ? 'status_label' : `${field}_label`
}

export function resolveQuotationStatusDisplayLabel(
  slug: unknown,
  label: unknown,
  t: (key: string) => string,
  context: QuotationStatusLabelContext = 'buyer',
): string {
  const resolved = typeof label === 'string' ? label.trim() : ''
  if (resolved) return resolved
  return formatQuotationStatusLabel(slug, t, context)
}

export function formatQuotationStatus(
  value: unknown,
  t: (key: string) => string,
  label?: unknown,
): string {
  return resolveQuotationStatusDisplayLabel(value, label, t, 'buyer')
}

export type QuotationStatusBadgeColor = 'neutral' | 'warning' | 'info' | 'success' | 'error' | 'primary'
export type QuotationStatusCellVariant = 'quotation' | 'review'

const QUOTATION_STATUS_BADGE_COLORS: Record<string, QuotationStatusBadgeColor> = {
  draft: 'neutral',
  pending_response: 'warning',
  pending_evaluation: 'info',
  returned: 'warning',
  responded: 'success',
  no_quote: 'neutral',
  completed: 'success',
  cancelled: 'error'
}

const REVIEW_STATUS_BADGE_COLORS: Record<string, QuotationStatusBadgeColor> = {
  draft: 'neutral',
  evaluating: 'primary',
  pending_evaluation: 'info',
  pending_approval: 'warning',
  approved: 'success',
  rejected: 'error',
  cancelled: 'error'
}

export function quotationStatusBadgeColor(
  variant: QuotationStatusCellVariant,
  status: unknown
): QuotationStatusBadgeColor {
  const slug = normalizeQuotationStatus(status)
  const map = variant === 'review' ? REVIEW_STATUS_BADGE_COLORS : QUOTATION_STATUS_BADGE_COLORS
  return map[slug] ?? 'neutral'
}

export function rfqListPrimaryActionKey(status: unknown): string {
  switch (normalizeQuotationStatus(status)) {
    case 'draft':
      return 'quotation.rfqPrimaryActionDraft'
    case 'pending_response':
      return 'quotation.rfqPrimaryActionTrack'
    case 'pending_evaluation':
      return 'quotation.rfqPrimaryActionEvaluate'
    default:
      return 'quotation.rfqPrimaryActionView'
  }
}

export const RFQ_LIFECYCLE_STEPS = [
  { slug: 'draft', key: 'common.statusDraft' },
  { slug: 'pending_response', key: 'quotation.lifecycleStepWaitingSupplier' },
  { slug: 'pending_evaluation', key: 'quotation.lifecycleStepEvaluation' },
  { slug: 'completed', key: 'common.statusCompleted' }
] as const

export function quotationStatusTabIcon(statusSlug: string): string {
  switch (normalizeQuotationStatus(statusSlug)) {
    case 'all':
      return 'i-lucide-layout-grid'
    case 'draft':
      return 'i-lucide-file-pen-line'
    case 'pending_response':
      return 'i-lucide-clock'
    case 'pending_evaluation':
      return 'i-lucide-clipboard-check'
    case 'returned':
      return 'i-lucide-undo-2'
    case 'completed':
      return 'i-lucide-circle-check-big'
    case 'cancelled':
      return 'i-lucide-ban'
    default:
      return 'i-lucide-circle-dashed'
  }
}

export function rfqEditTabIcon(
  tabValue: string,
  opts?: { quotationWorkMode?: boolean }
): string {
  if (opts?.quotationWorkMode && tabValue === 'evaluation') {
    return 'i-lucide-list-checks'
  }
  switch (tabValue) {
    case 'request_items':
      return 'i-lucide-boxes'
    case 'supplier_responses':
      return 'i-lucide-grid-3x3'
    case 'evaluation':
      return 'i-lucide-scale'
    default:
      return 'i-lucide-file-text'
  }
}

export function rfqLifecycleActiveIndex(status: unknown): number {
  const s = normalizeQuotationStatus(status)
  if (s === 'cancelled') return -1
  const idx = RFQ_LIFECYCLE_STEPS.findIndex(step => step.slug === s)
  if (idx >= 0) return idx
  if (s === 'pending_evaluation') return 2
  if (s === 'completed') return 3
  return 0
}

export function rfqShowCompleteBlockedHint(
  rfqStatus: unknown,
  canCompleteFromApi: unknown
): boolean {
  return rfqHeaderCanComplete(rfqStatus) && !rfqCanCompleteFromEdit(rfqStatus, canCompleteFromApi)
}

export function getQuotationRowClass(data: Record<string, unknown> | undefined): string | undefined {
  if (!data) return undefined
  switch (normalizeQuotationStatus(data.status)) {
    case 'returned':
      return 'bg-amber-500/10'
    case 'cancelled':
      return 'bg-muted/40'
    case 'completed':
      return 'bg-success-500/5'
    case 'pending_evaluation':
      return 'bg-info-500/5'
    case 'no_quote':
      return 'bg-muted/30'
    case 'responded':
      return 'bg-success-500/5'
    default:
      return undefined
  }
}

const RFQ_TERMINAL = new Set(['completed', 'cancelled'])

export function rfqCanSend(status: unknown): boolean {
  return normalizeQuotationStatus(status) === 'draft'
}

export function rfqCanShowSend(status: unknown, canSendFlag: unknown): boolean {
  if (!rfqCanSend(status)) return false
  return canSendFlag === true || canSendFlag === 1 || canSendFlag === '1'
}

export function rfqCanCancel(status: unknown): boolean {
  return normalizeQuotationStatus(status) === 'draft'
}

export function rfqCanOpenEditor(_status: unknown): boolean {
  return true
}

export function rfqIsFullEditor(status: unknown): boolean {
  return normalizeQuotationStatus(status) === 'draft'
}

export function rfqIsViewOnlyEditor(status: unknown): boolean {
  return RFQ_TERMINAL.has(normalizeQuotationStatus(status))
}

export function rfqCanSave(status: unknown): boolean {
  const s = normalizeQuotationStatus(status)
  return s === 'draft' || s === 'pending_response' || s === 'pending_evaluation'
}

export function normalizeQuotationDateIso(value: unknown): string {
  const raw = String(value ?? '').trim()
  if (/^\d{4}-\d{2}-\d{2}/.test(raw)) {
    return raw.slice(0, 10)
  }
  return ''
}

export function isQuotationResponseDeadlinePassed(expiredDate: unknown): boolean {
  const expired = normalizeQuotationDateIso(expiredDate)
  if (!expired) return false
  const today = new Date()
  today.setHours(0, 0, 0, 0)
  const deadline = new Date(`${expired}T00:00:00`)
  if (Number.isNaN(deadline.getTime())) return false
  return deadline.getTime() < today.getTime()
}

export function rfqIsExpired(expiredDate: unknown): boolean {
  return isQuotationResponseDeadlinePassed(expiredDate)
}

export function buyerRfqActionBlockedByExpiry(rfqExpiredDate: unknown): boolean {
  return rfqIsExpired(rfqExpiredDate)
}

export function rfqCanExtendDeadline(status: unknown, rfqExpiredDate?: unknown): boolean {
  const s = normalizeQuotationStatus(status)
  if (s !== 'pending_response' && s !== 'pending_evaluation') return false
  return !buyerRfqActionBlockedByExpiry(rfqExpiredDate)
}

export function rfqHeaderCanComplete(status: unknown, rfqExpiredDate?: unknown): boolean {
  if (normalizeQuotationStatus(status) !== 'pending_evaluation') return false
  return !buyerRfqActionBlockedByExpiry(rfqExpiredDate)
}

export function rfqCanComplete(status: unknown, rfqExpiredDate?: unknown): boolean {
  return rfqHeaderCanComplete(status, rfqExpiredDate)
}

const RFQ_COMPLETE_BLOCKING_QRI = new Set(['pending_response'])
const RFQ_COMPLETE_BLOCKING_QUOTATION = new Set(['pending_response', 'returned'])
const RFQ_COMPLETE_BLOCKING_QUOTATION_ITEM = new Set(['draft', 'pending_response', 'returned'])

function isActiveQuotationStatus(status: unknown): boolean {
  return normalizeQuotationStatus(status) !== 'cancelled'
}

export function rfqHasPendingChildrenForComplete(opts: {
  requestItemStatuses?: unknown[]
  quotationStatuses?: unknown[]
  quotationItemStatuses?: unknown[]
}): boolean {
  for (const raw of opts.requestItemStatuses ?? []) {
    const s = normalizeQuotationStatus(raw)
    if (isActiveQuotationStatus(s) && RFQ_COMPLETE_BLOCKING_QRI.has(s)) {
      return true
    }
  }
  for (const raw of opts.quotationStatuses ?? []) {
    const s = normalizeQuotationStatus(raw)
    if (isActiveQuotationStatus(s) && RFQ_COMPLETE_BLOCKING_QUOTATION.has(s)) {
      return true
    }
  }
  for (const raw of opts.quotationItemStatuses ?? []) {
    const s = normalizeQuotationStatus(raw)
    if (isActiveQuotationStatus(s) && RFQ_COMPLETE_BLOCKING_QUOTATION_ITEM.has(s)) {
      return true
    }
  }
  return false
}

function parseCanCompleteFlag(value: unknown): boolean | null {
  if (value === true || value === 1 || value === '1' || value === 'true') {
    return true
  }
  if (value === false || value === 0 || value === '0' || value === 'false') {
    return false
  }
  return null
}

export function rfqCanCompleteFromEdit(
  rfqStatus: unknown,
  canCompleteFromApi: unknown,
  rfqExpiredDate?: unknown
): boolean {
  if (buyerRfqActionBlockedByExpiry(rfqExpiredDate)) return false
  const fromApi = parseCanCompleteFlag(canCompleteFromApi)
  if (fromApi !== null) {
    return fromApi
  }
  return rfqHeaderCanComplete(rfqStatus, rfqExpiredDate)
}

export function rfqItemCanAssignSupplier(rfqStatus: unknown): boolean {
  const s = normalizeQuotationStatus(rfqStatus)
  return s === 'draft' || s === 'pending_response' || s === 'pending_evaluation'
}

export function rfqCanRemoveSupplierAssignment(rfqStatus: unknown): boolean {
  return normalizeQuotationStatus(rfqStatus) === 'draft'
}

export function rfqItemCanDelete(rfqStatus: unknown, itemStatus: unknown): boolean {
  if (normalizeQuotationStatus(rfqStatus) !== 'draft') return false
  return normalizeQuotationStatus(itemStatus) !== 'cancelled'
}

export function rfqItemCanCancelLine(
  rfqStatus: unknown,
  itemStatus: unknown,
  rfqExpiredDate?: unknown
): boolean {
  if (buyerRfqActionBlockedByExpiry(rfqExpiredDate)) return false
  const rfq = normalizeQuotationStatus(rfqStatus)
  if (rfq !== 'pending_response' && rfq !== 'pending_evaluation') return false
  return normalizeQuotationStatus(itemStatus) !== 'cancelled'
}

export function rfqItemShowActionsColumn(rfqStatus: unknown): boolean {
  const rfq = normalizeQuotationStatus(rfqStatus)
  if (RFQ_TERMINAL.has(rfq)) return false
  return rfq === 'draft' || rfq === 'pending_response' || rfq === 'pending_evaluation'
}

export function buyerQuotationCanViewDetail(_status: unknown): boolean {
  return true
}

export function editModalQuotationCanViewItems(_status: unknown): boolean {
  return true
}

export function buyerQuotationIsViewOnly(status: unknown): boolean {
  const s = normalizeQuotationStatus(status)
  return s === 'completed' || s === 'cancelled'
}

export function buyerQuotationCanReturn(
  status: unknown,
  rfqExpiredDate?: unknown
): boolean {
  if (buyerRfqActionBlockedByExpiry(rfqExpiredDate)) return false
  return normalizeQuotationStatus(status) === 'pending_evaluation'
    || normalizeQuotationStatus(status) === 'responded'
}

export function buyerQuotationCanCancel(
  status: unknown,
  rfqExpiredDate?: unknown
): boolean {
  if (buyerRfqActionBlockedByExpiry(rfqExpiredDate)) return false
  const s = normalizeQuotationStatus(status)
  return s === 'pending_response' || s === 'returned' || s === 'responded' || s === 'pending_evaluation'
}

export function buyerQuotationCanExtendDeadline(
  status: unknown,
  rfqExpiredDate?: unknown
): boolean {
  if (buyerRfqActionBlockedByExpiry(rfqExpiredDate)) return false
  const s = normalizeQuotationStatus(status)
  return s === 'pending_response' || s === 'returned' || s === 'pending_evaluation'
}

export type QuotationResponseLockRow = {
  quotation_request_expired_date?: unknown
  expired_date?: unknown
  status?: unknown
  is_response_locked?: unknown
}

export function supplierQuotationIsResponseLocked(row: QuotationResponseLockRow): boolean {
  if (row.is_response_locked === true || row.is_response_locked === 1 || row.is_response_locked === '1') {
    return true
  }
  const s = normalizeQuotationStatus(row.status)
  if (s !== 'pending_response' && s !== 'returned') return false
  if (isQuotationResponseDeadlinePassed(row.quotation_request_expired_date)) return true
  if (isQuotationResponseDeadlinePassed(row.expired_date)) return true
  return false
}

export function formatQuotationResponseLockedLabel(
  locked: boolean,
  t: (key: string) => string
): string {
  return locked ? t('quotation.lockedYes') : ''
}

export function rfqAllowsBuyerReturnToSupplier(
  rfqStatus: unknown,
  rfqExpiredDate?: unknown
): boolean {
  if (buyerRfqActionBlockedByExpiry(rfqExpiredDate)) return false
  const s = normalizeQuotationStatus(rfqStatus)
  return s === 'pending_response' || s === 'pending_evaluation'
}

export type SupplierQuotationActionRow = {
  status?: unknown
  responder?: number | null
  quotation_request_expired_date?: unknown
  expired_date?: unknown
  is_response_locked?: unknown
}

export type InternalQuoteListPermissions = {
  can_view: boolean
  can_edit: boolean
  can_send?: boolean
  can_cancel?: boolean
  can_complete?: boolean
  can_extend?: boolean
  can_return?: boolean
  can_cancel_action?: boolean
}

export type QuotationReviewListPermissions = {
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
  qc_bravo_unavailable?: boolean
  approval_stage?: 'level1' | 'level2' | null
}

export function rowHasQuotePermission(
  row: Record<string, unknown>,
  key: keyof InternalQuoteListPermissions
): boolean {
  const perms = row.permissions as InternalQuoteListPermissions | undefined
  return perms?.[key] === true
}

export function rowReviewPermissions(
  row: Record<string, unknown>
): QuotationReviewListPermissions | undefined {
  return row.permissions as QuotationReviewListPermissions | undefined
}

export function quotationItemSupplierCanRespond(status: unknown): boolean {
  const s = normalizeQuotationStatus(status)
  return s === 'pending_response' || s === 'returned'
}

export function supplierQuotationIsViewOnly(status: unknown): boolean {
  const s = normalizeQuotationStatus(status)
  return s === 'pending_evaluation' || s === 'completed' || s === 'cancelled'
}

export function supplierQuotationCanRespond(row: SupplierQuotationActionRow): boolean {
  const s = normalizeQuotationStatus(row.status)
  if (s !== 'pending_response' && s !== 'returned') return false
  return !supplierQuotationIsResponseLocked(row)
}

export function supplierQuotationShowListEditAction(row: SupplierQuotationActionRow): boolean {
  return normalizeQuotationStatus(row.status) !== 'draft'
}

export function supplierQuotationListEditReadOnly(row: SupplierQuotationActionRow): boolean {
  return supplierQuotationIsViewOnly(row.status) || !supplierQuotationCanRespond(row)
}

export function supplierQuotationShowViewAction(
  row: SupplierQuotationActionRow,
  _opts?: { isManager?: boolean, userId?: number | null }
): boolean {
  return supplierQuotationListEditReadOnly(row)
}

export function supplierQuotationCanViewReadOnly(status: unknown): boolean {
  return supplierQuotationIsViewOnly(status)
    || ['completed', 'cancelled'].includes(normalizeQuotationStatus(status))
}

export function editModalCanReturnQuotation(
  rfqStatus: unknown,
  quotationStatus: unknown,
  rfqExpiredDate?: unknown
): boolean {
  return rfqAllowsBuyerReturnToSupplier(rfqStatus, rfqExpiredDate)
    && buyerQuotationCanReturn(quotationStatus, rfqExpiredDate)
}

export type CurrencyOption = {
  id: number
  name: string
  code: string
  amount: number | string
}

export function normalizeCurrencyCode(code: unknown): string {
  return String(code ?? '').trim().toUpperCase()
}

export function isVndCurrency(currency: Pick<CurrencyOption, 'code'> | null | undefined): boolean {
  const c = normalizeCurrencyCode(currency?.code)
  return c === '' || c === 'VND'
}

export function currencyRateMultiplier(currency: Pick<CurrencyOption, 'amount'> | null | undefined): number {
  if (!currency) return 1
  const amount = Number(currency.amount)
  return Number.isFinite(amount) && amount > 0 ? amount : 1
}

export function quoteTotalInVnd(
  totalForeign: unknown,
  currency: Pick<CurrencyOption, 'code' | 'amount'> | null | undefined
): number {
  const total = Number(totalForeign)
  if (!Number.isFinite(total) || total <= 0) return 0
  if (isVndCurrency(currency)) return total
  return total * currencyRateMultiplier(currency)
}

export const QUOTATION_GRID_NO_SERVER_OPS = { sortable: false, filter: false } as const

export const QUOTATION_DETAIL_TEXT_FIELDS = [
  'specifications',
  'request_pakd_specifications',
  'specification',
  'manufacturer',
  'invoice_item_name',
  'remark',
  'request_pakd_remark'
] as const

export type QuotationDetailTextField = (typeof QUOTATION_DETAIL_TEXT_FIELDS)[number]

export function isQuotationDetailTextField(colId: string): colId is QuotationDetailTextField {
  return (QUOTATION_DETAIL_TEXT_FIELDS as readonly string[]).includes(colId)
}

export function isQuotationDetailTextClickable(value: unknown): boolean {
  return String(value ?? '').trim() !== ''
}

export function formatQuotationViewTextCellValue(value: unknown): string {
  const text = String(value ?? '').trim()
  if (!text) return ''
  return text.length > 48 ? `${text.slice(0, 48)}…` : text
}

export function quotationViewTextCellClass(value?: unknown): string[] {
  const classes = ['qr-return-reason-cell']
  if (isQuotationDetailTextClickable(value)) {
    classes.push('qr-return-reason-cell--clickable', 'qr-return-reason-cell--filled')
  }
  return classes
}

export function quotationDetailTextCellClass(value?: unknown): string[] {
  return quotationViewTextCellClass(value)
}

export function resolveQuotationDetailTextValue(
  row: Record<string, unknown> | null | undefined,
  field: string
): string {
  return String(row?.[field] ?? '').trim()
}

export function quotationDetailTextModalTitle(
  field: string,
  t: (key: string) => string,
  colLabel: (key: string) => string
): string {
  switch (field) {
    case 'specifications':
      return t('quotation.fieldPakdSpecification')
    case 'request_pakd_specifications':
      return colLabel('specifications')
    case 'specification':
      return colLabel('specification')
    case 'manufacturer':
      return colLabel('manufacturer')
    case 'remark':
    case 'request_pakd_remark':
      return colLabel('remark')
    default:
      return colLabel(field)
  }
}

export function parseQuotationGridNumber(value: unknown): number {
  return parseLocaleNumber(value as string | number | null | undefined) ?? 0
}

export function normalizeQuotationVatRatePercent(value: unknown): number {
  const n = parseQuotationGridNumber(value)
  if (!Number.isFinite(n) || n <= 0) return 0
  if (n <= 1) return n * 100
  return n
}

export function clampQuotationVatRate(value: unknown): number {
  const n = normalizeQuotationVatRatePercent(value)
  return Math.max(0, Math.min(100, n))
}

export function quotationHasTaxSelected(taxCode?: unknown, taxName?: unknown): boolean {
  return [taxCode, taxName].some(v => v != null && String(v).trim() !== '')
}

function parseQuotationVatRatePercentValue(value: unknown): number | null {
  if (value == null || value === '') return null
  const n = parseLocaleNumber(value as string | number | null | undefined)
  if (n == null || !Number.isFinite(n)) return null
  if (n <= 0) return n === 0 ? 0 : null
  if (n <= 1) return n * 100
  return n
}

export function formatQuotationVatRateDisplay(
  value: unknown,
  options?: { taxCode?: unknown, taxName?: unknown }
): string {
  const percent = parseQuotationVatRatePercentValue(value)
  if (percent == null) return ''
  const hasTax = quotationHasTaxSelected(options?.taxCode, options?.taxName)
  if (percent === 0 && !hasTax) return ''
  return formatNumber(percent)
}

/** VAT as one value, e.g. "8%". Falls back to the Bravo tax name when the line has no rate. */
export function formatQuotationVatType(row?: { vat_rate?: unknown, tax_code?: unknown, tax_name?: unknown } | null): string {
  const rate = formatQuotationVatRateDisplay(row?.vat_rate, { taxCode: row?.tax_code, taxName: row?.tax_name })
  return rate === '' ? String(row?.tax_name ?? '').trim() : `${rate}%`
}

export function quotationEditableNumberColDef<T extends Record<string, unknown>>(
  field: keyof T & string,
  options?: { integer?: boolean, min?: number, max?: number }
): Pick<ColDef<T>, 'valueGetter' | 'valueSetter' | 'valueParser'> {
  const normalize = (raw: unknown): number => {
    let n = parseQuotationGridNumber(raw)
    if (options?.integer) n = Math.trunc(n)
    if (options?.min != null && Number.isFinite(options.min)) n = Math.max(options.min, n)
    if (options?.max != null && Number.isFinite(options.max)) n = Math.min(options.max, n)
    return n
  }

  return {
    valueGetter: ({ data }) => {
      const v = data?.[field]
      if (v == null || v === '') return null
      return normalize(v)
    },
    valueSetter: ({ data, newValue }) => {
      if (!data) return false
      if (newValue == null || newValue === '') {
        (data as Record<string, unknown>)[field] = null
        return true
      }
      (data as Record<string, unknown>)[field] = normalize(newValue)
      return true
    },
    valueParser: ({ newValue }) => normalize(newValue)
  }
}

type StatusColDefOptions<T> = {
  minWidth?: number
  flex?: number
  tooltipValueGetter?: ColDef<T>['tooltipValueGetter']
  variant?: QuotationStatusCellVariant
}

function resolveStatusColValue(
  field: string,
  data: unknown,
  value: unknown
): unknown {
  if (value != null && value !== '') return value
  const row = data as Record<string, unknown> | undefined
  if (!row) return null
  const altField = field.charAt(0).toUpperCase() + field.slice(1)
  return row[field] ?? row[altField]
}

function createStatusColDef<T>(
  field: string,
  headerName: string,
  t: (key: string) => string,
  formatStatus: (value: unknown, t: (key: string) => string) => string,
  options?: StatusColDefOptions<T>
): ColDef<T> {
  return {
    field,
    headerName,
    headerTooltip: headerName,
    minWidth: options?.minWidth ?? 150,
    flex: options?.flex,
    ...QUOTATION_GRID_NO_SERVER_OPS,
    cellRenderer: renderQuotationStatusCell,
    cellRendererParams: { variant: options?.variant ?? 'quotation', t },
    valueGetter: ({ data, colDef }) => resolveStatusColValue(
      String(colDef?.field ?? field),
      data,
      (data as Record<string, unknown> | undefined)?.[field]
    ),
    valueFormatter: ({ value, data }) => {
      const row = data as Record<string, unknown> | undefined
      const label = row?.[quotationStatusLabelField(field)]
      if (typeof label === 'string' && label.trim()) return label.trim()
      return formatStatus(value, t)
    },
    tooltipValueGetter: options?.tooltipValueGetter
      ?? (({ value, data }) => {
        const row = data as Record<string, unknown> | undefined
        const label = row?.[quotationStatusLabelField(field)]
        if (typeof label === 'string' && label.trim()) return label.trim()
        return formatStatus(value, t)
      })
  } as ColDef<T>
}

export function quotationStatusColDef<T>(
  field: keyof T & string,
  headerName: string,
  t: (key: string) => string,
  options?: { minWidth?: number, flex?: number }
): ColDef<T> {
  return createStatusColDef<T>(
    field,
    headerName,
    t,
    formatQuotationStatus,
    {
      variant: 'quotation',
      minWidth: options?.minWidth,
      flex: options?.flex,
      tooltipValueGetter: ({ value, data }) => {
        const row = data as Record<string, unknown> | undefined
        const reason = row?.return_reason ?? row?.no_quote_reason
        const label = row?.[quotationStatusLabelField(field)]
        const base = typeof label === 'string' && label.trim()
          ? label.trim()
          : formatQuotationStatus(String(value ?? ''), t)
        return reason ? `${base}: ${reason}` : base
      }
    }
  )
}

export const ITEM_QUOTES_COL_ID = 'supplier_quotes'

/** Always-visible link column that opens the supplier-quotes modal; the page handles the cell click. */
export function itemQuotesColDef<T>(t: (key: string) => string): ColDef<T> {
  return {
    colId: ITEM_QUOTES_COL_ID,
    headerName: t('itemSupplierQuotes.column'),
    headerTooltip: t('itemSupplierQuotes.clickHint'),
    ...QUOTATION_GRID_NO_SERVER_OPS,
    pinned: 'right',
    flex: 0,
    width: 130,
    cellClass: 'cursor-pointer font-medium text-primary underline',
    valueGetter: ({ data }) => data ? t('itemSupplierQuotes.view') : '',
    tooltipValueGetter: () => t('itemSupplierQuotes.clickHint')
  }
}

export function quotationStatusTextColDef<T>(
  field: keyof T & string,
  headerName: string,
  t: (key: string) => string,
  options?: { minWidth?: number, flex?: number }
): ColDef<T> {
  const { cellRenderer: _renderer, cellRendererParams: _params, ...rest } = quotationStatusColDef(
    field,
    headerName,
    t,
    options
  )
  return {
    ...rest,
    sortable: true,
    filter: 'agTextColumnFilter',
    filterParams: { debounceMs: 400 }
  }
}

export function quotationDateTimeColDef<T>(
  field: keyof T & string,
  headerName: string,
  t: (key: string) => string,
  options?: { minWidth?: number, hide?: boolean }
): ColDef<T> {
  return {
    field,
    headerName,
    headerTooltip: headerName,
    minWidth: options?.minWidth ?? 160,
    hide: options?.hide ?? false,
    filter: 'agTextColumnFilter',
    valueFormatter: ({ value }) => formatDateTime(value),
    tooltipValueGetter: ({ value }) => formatDateTime(value)
  } as unknown as ColDef<T>
}

export type QuotationReviewWorkMode = 'view' | 'edit' | 'approve'

const REVIEW_STATUS_LABEL_KEYS: Record<string, string> = {
  draft: 'common.statusDraft',
  evaluating: 'common.statusEvaluating',
  pending_evaluation: 'common.statusPendingEvaluation',
  pending_approval: 'quotationReview.statusPendingApproval',
  approved: 'quotationReview.statusApproved',
  rejected: 'quotationReview.statusRejected',
  cancelled: 'common.statusCancelled'
}

export function formatCriterionItemDisplayName(
  item: {
    name?: string | null
    name_manual?: string | null
    name_auto?: string | null
  },
  columnLabel: (field: string) => string
): string {
  const manual = String(item.name_manual ?? '').trim()
  if (manual) return manual

  const auto = String(item.name_auto ?? '').trim()
  if (auto) return columnLabel(auto)

  return String(item.name ?? '').trim()
}

export function formatQuotationReviewStatus(
  value: unknown,
  t: (key: string) => string,
  label?: unknown,
  options?: { qcDocStatus?: number | null, approvalStage?: string | null },
): string {
  const stage = options?.approvalStage
    ?? (options?.qcDocStatus === 2
      ? 'level2'
      : options?.qcDocStatus === 1
        ? 'level1'
        : null)
  const raw = normalizeReviewStatus(value)
  if (raw === 'pending_approval' && stage === 'level2') {
    return t('quotationReview.statusPendingApprovalL2')
  }
  if (raw === 'pending_approval' && stage === 'level1') {
    return t('quotationReview.statusPendingApprovalL1')
  }
  const resolved = typeof label === 'string' ? label.trim() : ''
  if (resolved) return resolved
  if (!raw) return ''
  const key = REVIEW_STATUS_LABEL_KEYS[raw]
  return key ? t(key) : raw
}

export function formatQuotationStatusForCell(
  variant: QuotationStatusCellVariant,
  value: unknown,
  t: (key: string) => string,
  label?: unknown
): string {
  if (typeof label === 'string' && label.trim()) return label.trim()
  return variant === 'review'
    ? formatQuotationReviewStatus(value, t)
    : formatQuotationStatus(value, t)
}

const STATUS_BADGE_INLINE_STYLES: Record<QuotationStatusBadgeColor, string> = {
  neutral: 'background:#f3f4f6;color:#374151',
  warning: 'background:#fef3c7;color:#92400e',
  info: 'background:#e0f2fe;color:#075985',
  success: 'background:#d1fae5;color:#065f46',
  error: 'background:#fee2e2;color:#991b1b',
  primary: 'background:#e0e7ff;color:#3730a3'
}

type StatusCellParams = ICellRendererParams & {
  variant?: QuotationStatusCellVariant
  t?: (key: string) => string
}

function renderQuotationStatusCell(params: StatusCellParams): HTMLElement {
  const wrap = document.createElement('div')
  wrap.style.cssText = 'display:flex;align-items:center;height:100%;padding:0.25rem 0'
  const variant = params.variant ?? 'quotation'
  const field = String(params.colDef?.field ?? 'status')
  const row = params.data as Record<string, unknown> | undefined
  const raw = resolveStatusColValue(field, row, params.value)
  const status = normalizeQuotationStatus(raw)
  const translate = typeof params.t === 'function' ? params.t : ((key: string) => key)
  const label = formatQuotationStatusForCell(
    variant,
    status,
    translate,
    row?.[quotationStatusLabelField(field)]
  )
  if (!status && !label) return wrap

  const badge = document.createElement('span')
  badge.textContent = label
  badge.style.cssText = [
    STATUS_BADGE_INLINE_STYLES[quotationStatusBadgeColor(variant, status)],
    'display:inline-flex;align-items:center;border-radius:9999px;padding:0.125rem 0.5rem;font-size:0.75rem;font-weight:500;line-height:1.25rem;white-space:nowrap'
  ].join(';')
  wrap.appendChild(badge)
  return wrap
}

export function reviewStatusTabIcon(statusSlug: string): string {
  switch (normalizeReviewStatus(statusSlug)) {
    case 'all':
      return 'i-lucide-layout-grid'
    case 'draft':
      return 'i-lucide-file-pen-line'
    case 'evaluating':
      return 'i-lucide-loader-circle'
    case 'pending_evaluation':
      return 'i-lucide-clipboard-list'
    case 'pending_approval':
      return 'i-lucide-clock'
    case 'approved':
      return 'i-lucide-circle-check-big'
    case 'rejected':
      return 'i-lucide-circle-x'
    case 'cancelled':
      return 'i-lucide-ban'
    default:
      return 'i-lucide-circle'
  }
}

export function reviewCanEdit(status: unknown): boolean {
  const s = normalizeReviewStatus(status)
  return s === 'draft' || s === 'pending_evaluation' || s === 'rejected'
}

export function reviewCanSubmit(status: unknown): boolean {
  const s = normalizeReviewStatus(status)
  return s === 'pending_evaluation' || s === 'rejected'
}

export function reviewCanApprove(status: unknown): boolean {
  return normalizeReviewStatus(status) === 'pending_approval'
}

export function reviewCanCancel(status: unknown): boolean {
  const s = normalizeReviewStatus(status)
  return s === 'draft' || s === 'pending_approval'
}


export function quotationReviewStatusColDef<T>(
  field: keyof T & string,
  headerName: string,
  t: (key: string) => string,
  options?: { minWidth?: number, flex?: number }
): ColDef<T> {
  return createStatusColDef<T>(
    field,
    headerName,
    t,
    formatQuotationReviewStatus,
    {
      variant: 'review',
      minWidth: options?.minWidth,
      flex: options?.flex
    }
  )
}

export function quotationReviewStatusTextColDef<T>(
  field: keyof T & string,
  headerName: string,
  t: (key: string) => string,
  options?: { minWidth?: number, flex?: number }
): ColDef<T> {
  const { cellRenderer: _renderer, cellRendererParams: _params, ...rest } = quotationReviewStatusColDef(
    field,
    headerName,
    t,
    options
  )
  return {
    ...rest,
    sortable: true,
    filter: 'agTextColumnFilter',
    filterParams: { debounceMs: 400 }
  }
}

/** Saves a downloaded quotation Excel template as Bao_gia_<RFQ code>.xlsx, or Quotation_<RFQ code>.xlsx in English. */
export function saveQuotationTemplate(blob: Blob, requestCode: string | null | undefined, lang: 'vi' | 'en') {
  const link = document.createElement('a')
  link.href = URL.createObjectURL(blob)
  link.download = `${lang === 'en' ? 'Quotation' : 'Bao_gia'}_${String(requestCode ?? '').replace(/[^\w-]/g, '') || 'RFQ'}.xlsx`
  link.click()
  URL.revokeObjectURL(link.href)
}
