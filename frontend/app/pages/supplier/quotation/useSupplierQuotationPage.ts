import { hasSingleFileExtension } from '~/utils/uploadName'
import type { TabsItem } from '@nuxt/ui'
import type {
  CellClickedEvent,
  CellValueChangedEvent,
  ColDef,
  GridApi,
  GridReadyEvent,
  IDatasource,
  IGetRowsParams
} from 'ag-grid-community'
import { useTranslation } from 'i18next-vue'
import { computed, nextTick, ref, shallowRef, watch } from 'vue'
import {
  createServerSideDatasource,
  ToggleSelectCellEditor,
  type AgGridActionsConfig,
  type GridRequestPayload,
  useAgGridColumnLabel,
  useAgGridForm,
  useAgGridInfiniteList
} from '~/composables/useAgGrid'
import {
  SUPPLIER_PENDING_QUOTATIONS_KEY,
  useQuotationManagement,
  type ImportedReplyItem,
  type QuotationItemForReply,
  type SupplierQuotationRow
} from '~/composables/useQuotationManagement'
import { formatUserLookupLabel, useLookup, type LookupItem, type TaxLookupItem } from '~/composables/useLookup'
import { useFormat, parseLocaleNumber } from '~/composables/useFormat'
import {
  resolveQuotationStatusDisplayLabel,
  QUOTATION_GRID_NO_SERVER_OPS,
  quotationStatusColDef,
  quotationStatusTextColDef,
  getQuotationRowClass,
  normalizeQuotationStatus,
  quotationItemSupplierCanRespond,
  supplierQuotationListEditReadOnly,
  supplierQuotationShowListEditAction,
  quotationStatusTabIcon,
  type CurrencyOption,
  isVndCurrency,
  parseQuotationGridNumber,
  clampQuotationVatRate,
  formatQuotationVatType,
  quotationEditableNumberColDef,
  quoteTotalInVnd,
  normalizeOriginDisplayText,
  filterOriginLookupItems
} from '~/utils/quotationManagement'
import { getApiFieldErrors, getApiErrorDisplay } from '~/utils/response'

export function useSupplierQuotationPage() {
  const { t } = useTranslation()
  const { formatNumber, formatDate, formatDateTime, intlLocale } = useFormat()
  useHead(() => ({ title: t('supplierPortal.quotePageTitle') }))

  const STATUS_BADGE_COLOR: Record<string, 'neutral' | 'warning' | 'info' | 'success' | 'error' | 'primary'> = {
    draft: 'neutral',
    pending_response: 'warning',
    pending_evaluation: 'info',
    returned: 'warning',
    responded: 'success',
    no_quote: 'neutral',
    completed: 'success',
    cancelled: 'error'
  }

  function statusBadgeColor(status: unknown) {
    return STATUS_BADGE_COLOR[normalizeQuotationStatus(status)] ?? 'neutral'
  }

  const quotationApi = useQuotationManagement()
  const lookupApi = useLookup()
  const auth = useAuth()
  const colLabel = useAgGridColumnLabel()
  const toast = useToast()
  const isSupplierUser = computed(() => auth.user.value?.type === 'supplier')
  const loading = ref(true)
  const initialized = ref(false)
  const activeStatus = ref<string | null>(null)

  const statusTabItems = computed<TabsItem[]>(() => {
    const slugs = ['all', 'pending_response', 'returned', 'pending_evaluation', 'completed', 'cancelled'] as const
    const labels: Record<string, string> = {
      all: t('common.all'),
      pending_response: t('common.statusPendingResponse'),
      returned: t('quotation.statusReturned'),
      pending_evaluation: t('common.statusPendingEvaluation'),
      completed: t('common.statusCompleted'),
      cancelled: t('common.statusCancelled')
    }
    return slugs.map(slug => ({
      label: labels[slug] ?? slug,
      value: slug,
      icon: quotationStatusTabIcon(slug)
    }))
  })

  const selectedStatusItem = computed(() =>
    (statusTabItems.value ?? []).find(item => item.value === activeStatusTab.value)
  )

  const statusSelectWidthCh = computed(() => {
    const labels = (statusTabItems.value ?? []).map(item => String(item.label ?? '').trim())
    const longest = labels.reduce((max, s) => Math.max(max, s.length), 0)
    return Math.min(42, Math.max(18, longest + 8))
  })

  const activeStatusTab = computed<string>({
    get: () => activeStatus.value ?? 'all',
    set: (v) => {
      const next = v === 'all' ? null : v
      if (next === activeStatus.value) return
      activeStatus.value = next
    }
  })

  function createDatasource(): IDatasource {
    return createServerSideDatasource<SupplierQuotationRow>(
      50,
      (payload: GridRequestPayload, request: IGetRowsParams) => {
        const filterModel = (request.filterModel ?? {}) as Record<string, unknown>
        return {
          ...payload,
          status: activeStatus.value ?? undefined,
          filters: Object.keys(filterModel).length > 0 ? filterModel : undefined
        }
      },
      async (payload) => {
        listGrid.loadError.value = null
        if (!initialized.value) loading.value = true
        const res = await quotationApi.listQuotations(payload)
        return res
      },
      () => { initialized.value = true; loading.value = false },
      (err) => {
        listGrid.loadError.value = getApiErrorDisplay(err)
        initialized.value = true
        loading.value = false
      }
    )
  }

  const listGrid = useAgGridInfiniteList({
    createDatasource,
    // status labels come from the server in the request language
    reloadDeps: [activeStatus, intlLocale]
  })

  const listGridApi = shallowRef<GridApi | null>(null)

  function onListGridReady(params: GridReadyEvent) {
    listGridApi.value = params.api
  }

  function patchListQuotationRow(quotationId: number, patch: Partial<SupplierQuotationRow>) {
    const api = listGridApi.value
    if (!api || api.isDestroyed()) return

    api.forEachNode((node) => {
      const data = node.data as SupplierQuotationRow | undefined
      if (data?.id !== quotationId) return
      node.setData({ ...data, ...patch })
    })
  }

  function modalQuotationStatus(fallbackRow?: SupplierQuotationRow | null): string {
    return String(selectedRow.value?.status ?? fallbackRow?.status ?? '')
  }

  const sqReplyCardUi = {
    body: 'p-0 sm:p-0',
    header: 'qr-rfq-card__header'
  }

  type ReplyHeaderAccent = {
    icon: string
    iconBox: string
    card: string
  }

  type ReplyModalHeaderField = {
    key: string
    label: string
    value: string
    mono?: boolean
    emphasis?: boolean
    wide?: boolean
  }

  const REPLY_HEADER_FIELD_ICONS: Record<string, string> = {
    quotation_request_code: 'i-lucide-file-input',
    quotation_code: 'i-lucide-file-badge',
    request_date: 'i-lucide-calendar-days',
    expired_date: 'i-lucide-calendar-clock',
    person_in_charge_username: 'i-lucide-user-cog',
    quote_date: 'i-lucide-calendar-check',
    created_at: 'i-lucide-clock-plus',
    updated_at: 'i-lucide-history',
    quoter_user_id: 'i-lucide-user-check',
    currency_code: 'i-lucide-banknote',
    currency_rate: 'i-lucide-arrow-left-right',
    description: 'i-lucide-align-left',
    payment_terms_code: 'i-lucide-credit-card',
    ship_via_code: 'i-lucide-truck',
    freight_terms_code: 'i-lucide-package',
    fob_point_code: 'i-lucide-handshake',
    port_of_loading: 'i-lucide-map-pin'
  }

  const REPLY_HEADER_INFO_ACCENT: Record<string, ReplyHeaderAccent> = {
    quotation_request_code: { icon: 'qr-accent-icon--sky', iconBox: 'qr-accent-icon-box--sky', card: 'qr-accent-card--sky' },
    quotation_code: { icon: 'qr-accent-icon--primary', iconBox: 'qr-accent-icon-box--primary', card: 'qr-accent-card--primary' },
    request_date: { icon: 'qr-accent-icon--violet', iconBox: 'qr-accent-icon-box--violet', card: 'qr-accent-card--violet' },
    expired_date: { icon: 'qr-accent-icon--amber', iconBox: 'qr-accent-icon-box--amber', card: 'qr-accent-card--amber' },
    person_in_charge_username: { icon: 'qr-accent-icon--emerald', iconBox: 'qr-accent-icon-box--emerald', card: 'qr-accent-card--emerald' },
    quote_date: { icon: 'qr-accent-icon--violet', iconBox: 'qr-accent-icon-box--violet', card: 'qr-accent-card--violet' },
    created_at: { icon: 'qr-accent-icon--sky', iconBox: 'qr-accent-icon-box--sky', card: 'qr-accent-card--sky' },
    updated_at: { icon: 'qr-accent-icon--violet', iconBox: 'qr-accent-icon-box--violet', card: 'qr-accent-card--violet' },
    quoter_user_id: { icon: 'qr-accent-icon--primary', iconBox: 'qr-accent-icon-box--primary', card: 'qr-accent-card--primary' },
    currency_code: { icon: 'qr-accent-icon--amber', iconBox: 'qr-accent-icon-box--amber', card: 'qr-accent-card--amber' },
    currency_rate: { icon: 'qr-accent-icon--sky', iconBox: 'qr-accent-icon-box--sky', card: 'qr-accent-card--sky' },
    description: { icon: 'qr-accent-icon--violet', iconBox: 'qr-accent-icon-box--violet', card: 'qr-accent-card--violet' },
    payment_terms_code: { icon: 'qr-accent-icon--emerald', iconBox: 'qr-accent-icon-box--emerald', card: 'qr-accent-card--emerald' },
    ship_via_code: { icon: 'qr-accent-icon--sky', iconBox: 'qr-accent-icon-box--sky', card: 'qr-accent-card--sky' },
    freight_terms_code: { icon: 'qr-accent-icon--amber', iconBox: 'qr-accent-icon-box--amber', card: 'qr-accent-card--amber' },
    fob_point_code: { icon: 'qr-accent-icon--primary', iconBox: 'qr-accent-icon-box--primary', card: 'qr-accent-card--primary' },
    port_of_loading: { icon: 'qr-accent-icon--violet', iconBox: 'qr-accent-icon-box--violet', card: 'qr-accent-card--violet' },
    total_amount: { icon: 'qr-accent-icon--emerald', iconBox: 'qr-accent-icon-box--emerald', card: 'qr-accent-card--emerald' }
  }

  const DEFAULT_REPLY_HEADER_ACCENT: ReplyHeaderAccent = {
    icon: 'qr-accent-icon--default',
    iconBox: 'qr-accent-icon-box--default',
    card: 'qr-accent-card--default'
  }

  function replyHeaderFieldIcon(key: string): string {
    return REPLY_HEADER_FIELD_ICONS[key] ?? 'i-lucide-circle-dot'
  }

  function replyHeaderInfoAccent(key: string): ReplyHeaderAccent {
    return REPLY_HEADER_INFO_ACCENT[key] ?? DEFAULT_REPLY_HEADER_ACCENT
  }

  function replyModalDocSubtitle(row: SupplierQuotationRow): string {
    return String(row.quotation_request_code ?? '').trim()
  }

  function replyModalStatusLabel(row: SupplierQuotationRow): string {
    return resolveQuotationStatusDisplayLabel(
      modalQuotationStatus(row),
      row.status_label,
      t,
      'supplier'
    )
  }

  function buildReplyModalHeaderFields(row: SupplierQuotationRow): ReplyModalHeaderField[] {
    const fields: ReplyModalHeaderField[] = [
      {
        key: 'quotation_code',
        label: colLabel('quotation_code'),
        value: String(row.quotation_code ?? '').trim(),
        mono: true,
        emphasis: true
      },
      {
        key: 'expired_date',
        label: colLabel('expired_date'),
        value: formatDate(row.expired_date)
      },
      {
        key: 'person_in_charge_username',
        label: colLabel('person_in_charge_username'),
        value: String(row.person_in_charge_lookup_label ?? row.person_in_charge_username ?? '').trim()
      }
    ]

    if (row.quote_date) {
      fields.push({
        key: 'quote_date',
        label: colLabel('quote_date'),
        value: formatDate(row.quote_date)
      })
    }

    fields.push(
      {
        key: 'created_at',
        label: colLabel('created_at'),
        value: formatDateTime(row.created_at)
      },
      {
        key: 'updated_at',
        label: colLabel('updated_at'),
        value: formatDateTime(row.updated_at)
      }
    )

    return fields
  }

  function getRowId(params: { data?: SupplierQuotationRow }): string {
    return params.data?.id != null ? String(params.data.id) : ''
  }

  const columnDefs = computed<ColDef<SupplierQuotationRow>[]>(() => [
    quotationStatusTextColDef<SupplierQuotationRow>('status', colLabel('status'), t, { minWidth: 180 }),
    {
      field: 'quotation_code',
      headerName: colLabel('quotation_code'),
      headerTooltip: colLabel('quotation_code'),
      tooltipValueGetter: ({ value }) => String(value ?? '')
    },
    {
      field: 'responder_username',
      headerName: t('supplierPortal.quoterFieldLabel'),
      headerTooltip: t('supplierPortal.quoterFieldLabel'),
      valueFormatter: ({ value }) => formatQuoterListName(value),
      tooltipValueGetter: ({ value }) => formatQuoterListName(value)
    },
    {
      field: 'request_date',
      headerName: colLabel('request_date'),
      headerTooltip: colLabel('request_date'),
      valueFormatter: ({ value }) => formatDate(value),
      tooltipValueGetter: ({ value }) => formatDate(value)
    },
    {
      field: 'expired_date',
      headerName: colLabel('expired_date'),
      headerTooltip: colLabel('expired_date'),
      valueFormatter: ({ value }) => formatDate(value),
      tooltipValueGetter: ({ value }) => formatDate(value)
    }
  ])

  const replyReadOnly = ref(false)

  const gridActions = computed<AgGridActionsConfig>(() => ({
    delete: { hide: true },
    edit: {
      size: 'fullscreen',
      show: row => supplierQuotationShowListEditAction(row as SupplierQuotationRow),
      onClick: (row) => { void prepareEditFromRow(row as SupplierQuotationRow) }
    }
  }))

  const selectedRow = ref<SupplierQuotationRow | null>(null)
  const replyGridApi = shallowRef<GridApi | null>(null)
  type RowResponseMode = 'quote' | 'no_quote'
  const rowResponseModeById = ref(new Map<number, RowResponseMode>())
  const replyItemsInputRevision = ref(0)
  const replyItemsLoading = ref(false)
  const replyItemsGridInitialized = ref(false)
  const replyItemsError = ref<string | null>(null)
  const replySubmitting = ref(false)
  const currencyRateFieldError = ref<string | undefined>()
  const currenciesLoading = ref(false)
  const currencyOptions = ref<CurrencyOption[]>([])
  const taxesLoading = ref(false)
  const taxOptions = ref<TaxLookupItem[]>([])
  const originsLoading = ref(false)
  const originOptions = ref<LookupItem[]>([])
  const replyHeaderLookupsLoading = ref(false)
  const paymentTermOptions = ref<LookupItem[]>([])
  const shipViaOptions = ref<LookupItem[]>([])
  const freightTermOptions = ref<LookupItem[]>([])
  const fobPointOptions = ref<LookupItem[]>([])
  const replyDescription = ref('')
  const replyPaymentTermsCode = ref<string | undefined>()
  /** Not a Bravo code: the supplier types the terms into replyPaymentTermsNote instead. */
  const PAYMENT_TERMS_OTHER = '__other__'
  const replyPaymentTermsNote = ref('')
  const paymentTermsNoteError = ref<string>()
  const replyShipViaCode = ref<string | undefined>()
  const replyFreightTermsCode = ref<string | undefined>()
  const replyFobPointCode = ref<string | undefined>()
  const replyPortOfLoading = ref('')
  const taxByCode = computed(() => {
    const map = new Map<string, TaxLookupItem>()
    for (const tax of taxOptions.value) {
      map.set(String(tax.code), tax)
    }
    return map
  })

  function findTaxByCode(code: string): TaxLookupItem | undefined {
    const trimmed = String(code ?? '').trim()
    if (!trimmed) return undefined
    const direct = taxByCode.value.get(trimmed)
    if (direct) return direct
    const upper = trimmed.toUpperCase()
    return taxOptions.value.find(tax => String(tax.code).trim().toUpperCase() === upper)
  }

  /** Bravo stores a tax code: these are its plain input-VAT codes V00, V05, V08 and V10. */
  const VAT_RATES = [0, 5, 8, 10]

  function findTaxByRate(rate: number): TaxLookupItem | undefined {
    return VAT_RATES.includes(rate) ? findTaxByCode(`V${String(rate).padStart(2, '0')}`) : undefined
  }

  function isGridSelectEmptyValue(value: unknown): boolean {
    return String(value ?? '').trim() === ''
  }

  function findOriginByCode(code: string): LookupItem | undefined {
    const normalized = String(code ?? '').trim().toUpperCase()
    if (!normalized) return undefined
    return originOptions.value.find(item => String(item.code).trim().toUpperCase() === normalized)
  }

  function findOriginByName(name: string): LookupItem | undefined {
    const trimmed = String(name ?? '').trim()
    if (!trimmed) return undefined
    return originOptions.value.find(item => item.name === trimmed)
  }

  function resolveOriginDisplayName(data: QuotationItemForReply | undefined): string {
    if (!data) return ''
    const fromName = normalizeOriginDisplayText(data.origin_name)
    if (fromName) return fromName
    return findOriginByCode(String(data.origin ?? ''))?.name ?? ''
  }

  function formatOriginCellValue(value: unknown): string {
    return normalizeOriginDisplayText(value)
  }
  const selectedCurrencyCode = ref<string | undefined>()
  const customCurrencyRate = ref<number | null>(null)

  function toCodeSelectItems(options: LookupItem[]) {
    return options.map(item => ({
      label: item.name,
      value: item.code
    }))
  }

  const paymentTermSelectItems = computed(() => [
    ...toCodeSelectItems(paymentTermOptions.value),
    { label: t('supplierPortal.paymentTermsOther'), value: PAYMENT_TERMS_OTHER }
  ])
  const replyPaymentTermsIsOther = computed(() => replyPaymentTermsCode.value === PAYMENT_TERMS_OTHER)
  watch([replyPaymentTermsCode, replyPaymentTermsNote], () => {
    paymentTermsNoteError.value = undefined
  })
  const shipViaSelectItems = computed(() => toCodeSelectItems(shipViaOptions.value))
  const freightTermSelectItems = computed(() => toCodeSelectItems(freightTermOptions.value))
  const fobPointSelectItems = computed(() => toCodeSelectItems(fobPointOptions.value))

  function resolveLookupLabel(code: string | null | undefined, options: LookupItem[]): string {
    const trimmed = String(code ?? '').trim()
    if (!trimmed) return ''
    return options.find(item => item.code === trimmed)?.name ?? trimmed
  }

  function syncReplyHeaderFromRow(row: SupplierQuotationRow | null) {
    replyDescription.value = String(row?.description ?? '')
    const paymentCode = String(row?.payment_terms_code ?? '').trim()
    const shipCode = String(row?.ship_via_code ?? '').trim()
    const freightCode = String(row?.freight_terms_code ?? '').trim()
    const fobCode = String(row?.fob_point_code ?? '').trim()
    replyPaymentTermsNote.value = String(row?.payment_terms_note ?? '')
    replyPaymentTermsCode.value = replyPaymentTermsNote.value ? PAYMENT_TERMS_OTHER : paymentCode || undefined
    replyShipViaCode.value = shipCode || undefined
    replyFreightTermsCode.value = freightCode || undefined
    replyFobPointCode.value = fobCode || undefined
    replyPortOfLoading.value = String(row?.port_of_loading ?? '')
  }

  function resetReplyHeaderFields() {
    replyDescription.value = ''
    replyPaymentTermsCode.value = undefined
    replyPaymentTermsNote.value = ''
    replyShipViaCode.value = undefined
    replyFreightTermsCode.value = undefined
    replyFobPointCode.value = undefined
    replyPortOfLoading.value = ''
    paymentTermOptions.value = []
    shipViaOptions.value = []
    freightTermOptions.value = []
    fobPointOptions.value = []
  }

  function buildReplyHeaderPayload() {
    return {
      description: replyDescription.value.trim(),
      payment_terms_code: replyPaymentTermsIsOther.value ? '' : replyPaymentTermsCode.value?.trim() ?? '',
      payment_terms_note: replyPaymentTermsIsOther.value ? replyPaymentTermsNote.value.trim() : '',
      ship_via_code: replyShipViaCode.value?.trim() ?? '',
      freight_terms_code: replyFreightTermsCode.value?.trim() ?? '',
      fob_point_code: replyFobPointCode.value?.trim() ?? '',
      port_of_loading: replyPortOfLoading.value.trim()
    }
  }

  async function loadReplyHeaderLookups() {
    replyHeaderLookupsLoading.value = true
    try {
      const [paymentRes, shipRes, freightRes, fobRes] = await Promise.all([
        lookupApi.getPaymentTerms(),
        lookupApi.getShipVia(),
        lookupApi.getFreightTerms(),
        lookupApi.getFobPoint()
      ])
      paymentTermOptions.value = paymentRes.data ?? []
      shipViaOptions.value = shipRes.data ?? []
      freightTermOptions.value = freightRes.data ?? []
      fobPointOptions.value = fobRes.data ?? []
    } catch {
      paymentTermOptions.value = []
      shipViaOptions.value = []
      freightTermOptions.value = []
      fobPointOptions.value = []
    } finally {
      replyHeaderLookupsLoading.value = false
    }
  }

  function normalizeQuoterUserId(value: unknown): number | undefined {
    if (value == null || value === '') return undefined
    const id = Number(value)
    return Number.isFinite(id) && id > 0 ? id : undefined
  }

  function formatCompanyUserLabel(userId: number): string {
    const session = auth.user.value
    if (session?.id === userId) {
      return formatUserLookupLabel({
        username: session.username,
        name: session.name
      }) || String(userId)
    }
    return String(userId)
  }

  function resolveQuoterDisplayName(userId?: number): string {
    if (!userId) return ''
    const label = formatCompanyUserLabel(userId)
    return label === String(userId) ? '' : label
  }

  function resolveQuoterNameOnly(userId?: number): string {
    if (!userId) return ''
    const session = auth.user.value
    if (session?.id === userId) {
      return String(session.name ?? '').trim() || String(session.username ?? '').trim()
    }
    return ''
  }

  function formatQuoterListName(value: unknown): string {
    const label = String(value ?? '').trim()
    if (!label) return ''
    const separator = label.indexOf(': ')
    if (separator > 0) return label.slice(separator + 2).trim() || label
    return label
  }

  const persistedResponderId = computed(() =>
    normalizeQuoterUserId(selectedRow.value?.responder)
  )

  const assignedQuoterLabel = computed(() => {
    const id = persistedResponderId.value ?? 0
    if (id > 0) {
      const resolved = resolveQuoterDisplayName(id)
      if (resolved) return resolved
    }
    return String(selectedRow.value?.responder_lookup_label ?? '').trim()
  })

  const respondableItemIds = ref(new Set<number>())

  function recordRespondableItemIds(items: QuotationItemForReply[]) {
    const next = new Set(respondableItemIds.value)
    let changed = false
    for (const item of items) {
      if (!quotationItemSupplierCanRespond(item.status)) continue
      const id = Number(item.id)
      if (!Number.isInteger(id) || id <= 0) continue
      if (!next.has(id)) {
        next.add(id)
        changed = true
      }
    }
    if (changed) respondableItemIds.value = next
    hydrateRowResponseModesFromItems(items)
  }

  function inferRowResponseModeFromData(row: QuotationItemForReply): RowResponseMode | null {
    if (hasRowNoQuoteInput(row)) return 'no_quote'
    if (hasRowQuoteInput(row)) return 'quote'
    return null
  }

  function getExplicitRowResponseMode(row: QuotationItemForReply | undefined): RowResponseMode | null {
    if (!row) return null
    return rowResponseModeById.value.get(Number(row.id)) ?? null
  }

  function hydrateRowResponseModesFromItems(items: QuotationItemForReply[]) {
    const quotationReturned = normalizeQuotationStatus(selectedRow.value?.status) === 'returned'
    const next = new Map(rowResponseModeById.value)
    let changed = false
    for (const item of items) {
      const id = Number(item.id)
      if (!Number.isInteger(id) || id <= 0 || next.has(id)) continue
      if (quotationReturned) continue
      const inferred = inferRowResponseModeFromData(item)
      if (!inferred) continue
      next.set(id, inferred)
      changed = true
    }
    if (changed) {
      rowResponseModeById.value = next
      const api = replyGridApi.value
      if (api && !api.isDestroyed()) {
        api.refreshCells({ force: true })
      }
    }
  }

  function bumpReplyItemsInputRevision() {
    replyItemsInputRevision.value += 1
  }

  const allRespondableItemsComplete = computed(() => {
    void rowResponseModeById.value
    void replyItemsInputRevision.value
    if (!replyItemsGridInitialized.value || replyItemsLoading.value) return false
    const ids = respondableItemIds.value
    if (ids.size === 0) return false

    const api = replyGridApi.value
    if (!api || api.isDestroyed()) return false

    const seen = new Set<number>()
    let allComplete = true
    api.forEachNode((node) => {
      const row = node.data as QuotationItemForReply | undefined
      if (!row || !quotationItemSupplierCanRespond(row.status)) return
      const id = Number(row.id)
      if (!Number.isInteger(id) || id <= 0) return
      seen.add(id)
      if (!isRowResponseComplete(row)) allComplete = false
    })

    if (!allComplete) return false
    for (const id of ids) {
      if (!seen.has(id)) return false
    }
    return true
  })

  const showSubmitReplyButton = computed(() =>
    !replyReadOnly.value
    && allRespondableItemsComplete.value
  )

  const showReplyModalFooter = computed(() => showSubmitReplyButton.value)

  function canShowRowResponseActions(row: QuotationItemForReply | undefined): boolean {
    if (!row || replyReadOnly.value) return false
    return quotationItemSupplierCanRespond(row.status)
  }

  function hasRowQuoteInput(row: QuotationItemForReply | undefined): boolean {
    if (!row) return false
    if (parseQuotationGridNumber(row.moq) > 0) return true
    if (parseQuotationGridNumber(row.unit_price_before_tax) > 0) return true
    if (String(row.tax_code ?? '').trim() !== '') return true
    if (row.vat_rate != null && row.vat_rate !== '') return true
    if (row.lead_time_days != null && row.lead_time_days !== '') return true
    if (String(row.origin ?? '').trim() !== '') return true
    if (String(row.specification ?? '').trim() !== '') return true
    if (String(row.manufacturer ?? '').trim() !== '') return true
    if (String(row.invoice_item_name ?? '').trim() !== '') return true
    if (String(row.quote_valid_until ?? '').trim() !== '') return true
    if (row.unit_from_supplier && String(row.unit ?? '').trim() !== '') return true
    if (String(row.remark ?? '').trim() !== '') return true
    return false
  }

  function hasRowNoQuoteInput(row: QuotationItemForReply | undefined): boolean {
    return String(row?.no_quote_reason ?? '').trim() !== ''
  }

  function getRowResponseMode(row: QuotationItemForReply | undefined): RowResponseMode | null {
    if (!row) return null
    const explicit = getExplicitRowResponseMode(row)
    if (explicit) return explicit
    if (replyReadOnly.value) {
      return inferRowResponseModeFromData(row)
    }
    return null
  }

  function isRowResponseComplete(row: QuotationItemForReply | undefined): boolean {
    if (!row) return false
    if (normalizeQuotationStatus(selectedRow.value?.status) === 'returned' && !getExplicitRowResponseMode(row)) {
      return false
    }
    const mode = getRowResponseMode(row)
    if (mode === 'no_quote') return hasRowNoQuoteInput(row)
    if (mode === 'quote') {
      return parseQuotationGridNumber(row?.moq) > 0
        && parseQuotationGridNumber(row?.unit_price_before_tax) > 0
    }
    return false
  }

  function isRowNoQuoteMode(row: QuotationItemForReply | undefined): boolean {
    return getRowResponseMode(row) === 'no_quote'
  }

  function isRowQuoteMode(row: QuotationItemForReply | undefined): boolean {
    return getRowResponseMode(row) === 'quote'
  }

  function setRowResponseMode(row: QuotationItemForReply, mode: RowResponseMode) {
    const next = new Map(rowResponseModeById.value)
    next.set(Number(row.id), mode)
    rowResponseModeById.value = next
    bumpReplyItemsInputRevision()
    const api = replyGridApi.value
    if (api && !api.isDestroyed()) {
      api.refreshCells({ force: true })
    }
  }

  function clearQuoteForRow(row: QuotationItemForReply) {
    row.moq = null
    row.unit_price_before_tax = null
    row.tax_code = null
    row.tax_name = null
    row.vat_rate = null
    row.unit_price_after_tax = null
    row.tax_amount = null
    row.total_amount = null
    row.total_amount_foreign = null
    row.lead_time_days = null
    row.origin = null
    row.origin_name = null
    row.manufacturer = null
    row.invoice_item_name = null
    row.quote_valid_until = null
    if (row.unit_from_supplier) row.unit = ''
    row.remark = null
    row.specification = null
  }

  function markNoQuoteForRow(row: QuotationItemForReply) {
    setRowResponseMode(row, 'no_quote')
    clearQuoteForRow(row)
    openReplyTextFieldModal('no_quote_reason', row)
  }

  function clearNoQuoteReasonForRow(row: QuotationItemForReply) {
    row.no_quote_reason = null
  }

  function focusQuoteMoqCell(row: QuotationItemForReply) {
    const api = replyGridApi.value
    if (!api || api.isDestroyed()) return

    void nextTick(() => {
      api.refreshCells({ force: true })
      window.setTimeout(() => {
        if (api.isDestroyed()) return
        api.forEachNode((node) => {
          const data = node.data as QuotationItemForReply | undefined
          if (!data || data.id !== row.id) return
          if (node.rowIndex == null) return
          api.ensureIndexVisible(node.rowIndex)
          api.startEditingCell({
            rowIndex: node.rowIndex,
            colKey: 'moq'
          })
        })
      }, 0)
    })
  }

  function markQuoteProductForRow(row: QuotationItemForReply) {
    setRowResponseMode(row, 'quote')
    clearNoQuoteReasonForRow(row)
    row.total_amount = null
    row.total_amount_foreign = null
    row.tax_amount = null
    focusQuoteMoqCell(row)
  }

  function canEditQuoteFields(data: QuotationItemForReply | undefined): boolean {
    if (!data) return false
    return canShowRowResponseActions(data) && getExplicitRowResponseMode(data) === 'quote'
  }

  function canEditNoQuoteReason(data: QuotationItemForReply | undefined): boolean {
    if (!data) return false
    return canShowRowResponseActions(data) && getExplicitRowResponseMode(data) === 'no_quote'
  }

  type ReplyTextFieldKey = 'invoice_item_name' | 'specification' | 'manufacturer' | 'remark' | 'no_quote_reason' | 'return_reason'

  const REPLY_SHORT_TEXT_MAX_LENGTH = 500

  const REPLY_TEXT_FIELD_COLS = new Set<ReplyTextFieldKey>([
    'invoice_item_name',
    'specification',
    'manufacturer',
    'remark',
    'no_quote_reason',
    'return_reason'
  ])

  const REPLY_TEXT_FIELD_ICONS: Record<ReplyTextFieldKey, string> = {
    invoice_item_name: 'i-lucide-receipt-text',
    specification: 'i-lucide-clipboard-list',
    manufacturer: 'i-lucide-factory',
    remark: 'i-lucide-message-square-text',
    no_quote_reason: 'i-lucide-ban',
    return_reason: 'i-lucide-undo-2'
  }

  const replyTextFieldModalOpen = ref(false)
  const replyTextFieldModalField = ref<ReplyTextFieldKey | null>(null)
  const replyTextFieldModalRow = ref<QuotationItemForReply | null>(null)
  const replyTextFieldDraft = ref('')
  const replyTextFieldDraftBaseline = ref('')

  function replyTextFieldLabel(field: ReplyTextFieldKey): string {
    switch (field) {
      case 'invoice_item_name':
        return colLabel('invoice_item_name')
      case 'specification':
        return colLabel('specification')
      case 'manufacturer':
        return colLabel('manufacturer')
      case 'remark':
        return colLabel('remark')
      case 'no_quote_reason':
        return t('quotation.columnNoQuoteReason')
      case 'return_reason':
        return t('quotation.columnReturnReasonSupplier')
    }
  }

  function replyTextFieldIcon(field: ReplyTextFieldKey | null): string {
    return field ? REPLY_TEXT_FIELD_ICONS[field] : 'i-lucide-text'
  }

  function isReplyTextFieldClickable(
    field: ReplyTextFieldKey,
    row: QuotationItemForReply | undefined
  ): boolean {
    if (!row) return false

    const text = String(row[field] ?? '').trim()
    if (field === 'return_reason') return text !== ''

    if (replyReadOnly.value) return text !== ''
    if (!canShowRowResponseActions(row)) return text !== ''

    if (field === 'invoice_item_name' || field === 'specification' || field === 'manufacturer' || field === 'remark') {
      return getExplicitRowResponseMode(row) === 'quote' || text !== ''
    }

    if (field === 'no_quote_reason') {
      return getExplicitRowResponseMode(row) === 'no_quote' || text !== ''
    }

    return false
  }

  function isReplyTextFieldEditable(
    field: ReplyTextFieldKey,
    row: QuotationItemForReply | undefined
  ): boolean {
    if (!row || field === 'return_reason') return false
    if (replyReadOnly.value || !canShowRowResponseActions(row)) return false
    if (field === 'invoice_item_name' || field === 'specification' || field === 'manufacturer' || field === 'remark') return canEditQuoteFields(row)
    if (field === 'no_quote_reason') return canEditNoQuoteReason(row)
    return false
  }

  const replyTextFieldModalEditable = computed(() =>
    isReplyTextFieldEditable(
      replyTextFieldModalField.value as ReplyTextFieldKey,
      replyTextFieldModalRow.value ?? undefined
    )
  )

  const replyTextFieldModalUseTextarea = computed(() => replyTextFieldModalEditable.value)

  const replyTextFieldModalShowSave = computed(() =>
    replyTextFieldModalUseTextarea.value
    && replyTextFieldDraft.value !== replyTextFieldDraftBaseline.value
  )

  const replyTextFieldModalTitle = computed(() => {
    const field = replyTextFieldModalField.value
    if (!field) return ''
    return replyTextFieldLabel(field)
  })

  function replyTextFieldMaxLength(field: ReplyTextFieldKey | null): number | undefined {
    if (field === 'manufacturer' || field === 'invoice_item_name') return REPLY_SHORT_TEXT_MAX_LENGTH
    return undefined
  }

  const replyTextFieldModalMaxLength = computed(() =>
    replyTextFieldMaxLength(replyTextFieldModalField.value)
  )

  function clampReplyTextDraft(field: ReplyTextFieldKey, value: string): string {
    const max = replyTextFieldMaxLength(field)
    if (!max) return value
    return value.slice(0, max)
  }

  function formatReplyTextCellValue(
    value: unknown,
    field: ReplyTextFieldKey,
    row?: QuotationItemForReply
  ): string {
    const text = String(value ?? '').trim()
    if (text) {
      return text.length > 48 ? `${text.slice(0, 48)}…` : text
    }
    if (isReplyTextFieldEditable(field, row)) {
      return t('supplierPortal.textFieldClickToEdit')
    }
    return ''
  }

  function replyTextFieldCellClass(field: ReplyTextFieldKey) {
    return (params: { data?: QuotationItemForReply, value?: unknown }) => {
      const classes = ['sq-reply-text-cell']
      if (isReplyTextFieldClickable(field, params.data)) {
        classes.push('sq-reply-text-cell--clickable')
      }
      if (String(params.value ?? '').trim()) {
        classes.push('sq-reply-text-cell--filled')
      } else if (isReplyTextFieldEditable(field, params.data)) {
        classes.push('sq-reply-text-cell--placeholder')
      }
      return classes
    }
  }

  function openReplyTextFieldModal(field: ReplyTextFieldKey, row: QuotationItemForReply) {
    if (!isReplyTextFieldClickable(field, row)) return
    replyTextFieldModalField.value = field
    replyTextFieldModalRow.value = row
    const initial = clampReplyTextDraft(field, String(row[field] ?? ''))
    replyTextFieldDraft.value = initial
    replyTextFieldDraftBaseline.value = initial
    replyTextFieldModalOpen.value = true
  }

  function closeReplyTextFieldModal() {
    replyTextFieldModalOpen.value = false
  }

  function onReplyTextFieldModalClosed() {
    replyTextFieldModalField.value = null
    replyTextFieldModalRow.value = null
    replyTextFieldDraft.value = ''
    replyTextFieldDraftBaseline.value = ''
  }

  function saveReplyTextFieldModal() {
    const row = replyTextFieldModalRow.value
    const field = replyTextFieldModalField.value
    if (!row || !field || field === 'return_reason' || !isReplyTextFieldEditable(field, row)) {
      closeReplyTextFieldModal()
      return
    }

    let trimmed = replyTextFieldDraft.value.trim()
    trimmed = clampReplyTextDraft(field, trimmed)
    row[field] = trimmed || null
    bumpReplyItemsInputRevision()
    replyGridApi.value?.refreshCells({ force: true })
    closeReplyTextFieldModal()
  }

  function onReplyCellClicked(event: CellClickedEvent<QuotationItemForReply>) {
    const field = event.colDef.field as ReplyTextFieldKey | undefined
    if (!field || !REPLY_TEXT_FIELD_COLS.has(field)) return
    const row = event.data
    if (!row) return
    openReplyTextFieldModal(field, row)
  }

  const selectedCurrency = computed(() => {
    const code = String(selectedCurrencyCode.value ?? '').trim().toUpperCase()
    const fromOptions = currencyOptions.value.find(r => String(r.code).toUpperCase() === code)
    if (fromOptions) return fromOptions
    const row = selectedRow.value
    const rowCode = String(row?.currency_code ?? '').trim().toUpperCase()
    if (row && rowCode && rowCode === code) {
      return {
        id: 0,
        name: String(row.currency_name ?? ''),
        code: rowCode,
        amount: row.currency_rate ?? 1
      }
    }
    return null
  })

  const isForeignCurrencySelected = computed(() => !isVndCurrency(selectedCurrency.value))

  function resolveDefaultCurrencyRate(): number {
    const amount = Number(selectedCurrency.value?.amount ?? 1)
    return Number.isFinite(amount) && amount > 0 ? amount : 1
  }

  function effectiveCurrencyRate(): number {
    const custom = customCurrencyRate.value
    if (custom != null && Number.isFinite(custom) && custom > 0) {
      return custom
    }
    return resolveDefaultCurrencyRate()
  }

  const effectiveSelectedCurrency = computed(() => {
    const base = selectedCurrency.value
    if (!base) return null
    return { ...base, amount: effectiveCurrencyRate() }
  })

  function syncCurrencyRateFromSelection() {
    const row = selectedRow.value
    const code = String(selectedCurrencyCode.value ?? '').trim().toUpperCase()
    const rowCode = String(row?.currency_code ?? '').trim().toUpperCase()
    const rowRate = Number(row?.currency_rate)
    if (rowCode === code && Number.isFinite(rowRate) && rowRate > 0) {
      customCurrencyRate.value = rowRate
    } else {
      customCurrencyRate.value = resolveDefaultCurrencyRate()
    }
    currencyRateDraft.value = formatNumber(effectiveCurrencyRate())
  }

  function refreshComputedAmountCells(columns?: string[]) {
    if (!replyGridApi.value || replyGridApi.value.isDestroyed()) return
    replyGridApi.value.refreshCells({
      columns: columns ?? [...REPLY_QUOTE_COMPUTED_COL_IDS],
      force: true
    })
  }

  function refreshVndAmountCells() {
    refreshComputedAmountCells(['line_subtotal_vnd', 'tax_amount_vnd'])
  }

  function parseCurrencyRateInput(raw: string): number | null {
    const trimmed = raw.trim()
    if (!trimmed) return null
    return parseLocaleNumber(trimmed, intlLocale.value)
  }

  const currencyRateDraft = ref('')

  function onCurrencyRateFocusIn() {
    const parsed = parseCurrencyRateInput(currencyRateDraft.value)
    if (parsed == null || parsed <= 0) return
    currencyRateDraft.value = Number.isInteger(parsed)
      ? String(Math.trunc(parsed))
      : String(parsed)
  }

  function onCurrencyRateBlur() {
    const parsed = parseCurrencyRateInput(currencyRateDraft.value)
    if (parsed != null && parsed > 0) {
      customCurrencyRate.value = parsed
      currencyRateDraft.value = formatNumber(parsed)
    } else {
      customCurrencyRate.value = null
      currencyRateDraft.value = ''
    }
    refreshComputedAmountCells()
  }

  function onCurrencyRateDraftInput(raw: string | number | null | undefined) {
    const text = raw == null ? '' : String(raw)
    currencyRateDraft.value = text
    currencyRateFieldError.value = undefined
    const parsed = parseCurrencyRateInput(text)
    if (parsed != null && parsed > 0) {
      customCurrencyRate.value = parsed
    } else {
      customCurrencyRate.value = null
    }
    refreshComputedAmountCells()
  }

  const selectedCurrencyAmountLabel = computed(() => formatNumber(effectiveCurrencyRate()))

  function resolveUnitPriceAfterTax(data: QuotationItemForReply | undefined): number {
    if (!data) return 0
    const before = parseQuotationGridNumber(data.unit_price_before_tax)
    const vat = clampQuotationVatRate(data.vat_rate)
    if (before <= 0) return 0
    return before * (1 + vat / 100)
  }

  function shouldUseStoredLineTotals(_data?: QuotationItemForReply | undefined): boolean {
    return replyReadOnly.value
  }

  function computeLiveLineTotalForeign(data: QuotationItemForReply | undefined): number | '' {
    if (!data || isRowNoQuoteMode(data)) return ''
    if (data.moq == null || data.moq === '') return ''
    const qty = parseQuotationGridNumber(data.moq)
    const after = resolveUnitPriceAfterTax(data)
    return qty > 0 && after > 0 ? qty * after : ''
  }

  function computeLineSubtotal(data: QuotationItemForReply | undefined): number | '' {
    if (!data || isRowNoQuoteMode(data)) return ''
    if (shouldUseStoredLineTotals(data)) {
      const storedForeign = parseQuotationGridNumber(data.total_amount_foreign)
      if (storedForeign > 0) return storedForeign
      if (!isForeignCurrencySelected.value) {
        const storedVnd = parseQuotationGridNumber(data.total_amount)
        if (storedVnd > 0) return storedVnd
      }
    }
    if (data.moq == null || data.moq === '') return ''
    const qty = parseQuotationGridNumber(data.moq)
    const before = parseQuotationGridNumber(data.unit_price_before_tax)
    return qty > 0 && before > 0 ? qty * before : ''
  }

  function computeTaxAmountInCurrency(data: QuotationItemForReply | undefined): number | '' {
    if (!data || isRowNoQuoteMode(data)) return ''
    if (shouldUseStoredLineTotals(data)) {
      const stored = parseQuotationGridNumber(data.tax_amount)
      if (stored > 0) return stored
    }
    return computeTaxAmount(data)
  }

  function convertAmountToVnd(amount: number | ''): number | '' {
    if (amount === '') return ''
    if (!isForeignCurrencySelected.value) return amount
    return quoteTotalInVnd(amount, effectiveSelectedCurrency.value)
  }

  function computeLineSubtotalVnd(data: QuotationItemForReply | undefined): number | '' {
    if (shouldUseStoredLineTotals(data)) {
      const stored = parseQuotationGridNumber(data?.total_amount)
      if (stored > 0) return stored
    }
    return convertAmountToVnd(computeLineSubtotal(data))
  }

  function computeTaxAmountVnd(data: QuotationItemForReply | undefined): number | '' {
    if (shouldUseStoredLineTotals(data)) {
      const stored = parseQuotationGridNumber(data?.tax_amount_vnd)
      if (stored > 0) return stored
    }
    return convertAmountToVnd(computeTaxAmountInCurrency(data))
  }

  function replyAmountColumnLabel(key: string, currency: string): string {
    return t(`supplierPortal.${key}`, { currency })
  }

  function computeTaxAmount(data: QuotationItemForReply | undefined): number | '' {
    if (!data || isRowNoQuoteMode(data)) return ''
    if (data.moq == null || data.moq === '') return ''
    const qty = parseQuotationGridNumber(data.moq)
    const before = parseQuotationGridNumber(data.unit_price_before_tax)
    const vat = clampQuotationVatRate(data.vat_rate)
    return qty > 0 && before > 0 ? qty * before * vat / 100 : ''
  }

  function computeLineTotalForeign(data: QuotationItemForReply | undefined): number | '' {
    if (!data || isRowNoQuoteMode(data)) return ''
    if (shouldUseStoredLineTotals(data)) {
      const storedForeign = parseQuotationGridNumber(data.total_amount_foreign)
      if (storedForeign > 0) return storedForeign
      if (!isForeignCurrencySelected.value) {
        const storedVnd = parseQuotationGridNumber(data.total_amount)
        if (storedVnd > 0) return storedVnd
      }
    }
    return computeLiveLineTotalForeign(data)
  }

  function parseReplyDocumentAmount(value: number | ''): number {
    if (value === '' || value == null) return 0
    const amount = Number(value)
    return Number.isFinite(amount) ? amount : 0
  }

  function sumReplyDocumentTotals() {
    const empty = {
      subtotalForeign: 0,
      subtotalVnd: 0,
      vatForeign: 0,
      vatVnd: 0,
      grandTotalForeign: 0,
      grandTotalVnd: 0
    }
    const api = replyGridApi.value
    if (!api || api.isDestroyed()) return empty

    let subtotalForeign = 0
    let subtotalVnd = 0
    let vatForeign = 0
    let vatVnd = 0

    api.forEachNode((node) => {
      const row = node.data as QuotationItemForReply | undefined
      if (!row || isRowNoQuoteMode(row)) return
      subtotalForeign += parseReplyDocumentAmount(computeLineSubtotal(row))
      subtotalVnd += parseReplyDocumentAmount(computeLineSubtotalVnd(row))
      vatForeign += parseReplyDocumentAmount(computeTaxAmountInCurrency(row))
      vatVnd += parseReplyDocumentAmount(computeTaxAmountVnd(row))
    })

    return {
      subtotalForeign,
      subtotalVnd,
      vatForeign,
      vatVnd,
      grandTotalForeign: subtotalForeign + vatForeign,
      grandTotalVnd: subtotalVnd + vatVnd
    }
  }

  const replyDocumentTotals = computed(() => {
    void replyItemsInputRevision.value
    void rowResponseModeById.value
    void selectedCurrencyCode.value
    void customCurrencyRate.value
    return sumReplyDocumentTotals()
  })

  const replyDocumentTotalFields = computed(() => {
    void intlLocale.value
    const totals = replyDocumentTotals.value
    const currency = effectiveSelectedCurrency.value?.code ?? 'VND'
    const fmt = (amount: number) => formatNumber(amount) || '0'

    if (isForeignCurrencySelected.value) {
      return [
        { key: 'subtotal_foreign', label: t('supplierPortal.totalSubtotalForeign', { currency }), value: fmt(totals.subtotalForeign) },
        { key: 'subtotal_vnd', label: t('supplierPortal.totalSubtotalVnd'), value: fmt(totals.subtotalVnd) },
        { key: 'vat_foreign', label: t('supplierPortal.totalVatForeign', { currency }), value: fmt(totals.vatForeign) },
        { key: 'vat_vnd', label: t('supplierPortal.totalVatVnd'), value: fmt(totals.vatVnd) },
        { key: 'grand_total_foreign', label: t('supplierPortal.totalAmountForeign', { currency }), value: fmt(totals.grandTotalForeign) },
        { key: 'grand_total_vnd', label: t('supplierPortal.totalAmountVnd'), value: fmt(totals.grandTotalVnd) }
      ]
    }

    return [
      { key: 'subtotal_vnd', label: t('supplierPortal.totalSubtotal'), value: fmt(totals.subtotalVnd) },
      { key: 'vat_vnd', label: t('supplierPortal.totalVat'), value: fmt(totals.vatForeign) },
      { key: 'grand_total_vnd', label: t('supplierPortal.totalAmountVnd'), value: fmt(totals.grandTotalVnd) }
    ]
  })

  function computeLineTotalVnd(data: QuotationItemForReply | undefined): number | '' {
    if (!data || isRowNoQuoteMode(data)) return ''
    if (!isForeignCurrencySelected.value) {
      return computeLineTotalForeign(data)
    }
    if (shouldUseStoredLineTotals(data)) {
      const storedForeign = parseQuotationGridNumber(data.total_amount_foreign)
      if (storedForeign > 0) {
        const storedVnd = parseQuotationGridNumber(data.total_amount)
        if (storedVnd > 0) return storedVnd
      }
    }
    const foreign = computeLiveLineTotalForeign(data)
    if (foreign === '') return ''
    return quoteTotalInVnd(foreign, effectiveSelectedCurrency.value)
  }

  const REPLY_QUOTE_COMPUTED_COL_IDS = [
    'line_subtotal',
    'line_subtotal_vnd',
    'tax_amount',
    'tax_amount_vnd'
  ] as const

  function onReplyCellValueChanged(event: CellValueChangedEvent) {
    const columnKey = event.colDef.field ?? event.colDef.colId
    if (columnKey && ['moq', 'unit_price_before_tax', 'tax_code', 'vat_rate'].includes(columnKey)) {
      event.api.refreshCells({
        rowNodes: [event.node],
        columns: [...REPLY_QUOTE_COMPUTED_COL_IDS],
        force: true
      })
    }
    if (columnKey && ['moq', 'unit_price_before_tax', 'tax_code', 'vat_rate', 'unit', 'lead_time_days', 'quote_valid_until', 'origin', 'invoice_item_name', 'specification', 'manufacturer', 'remark', 'no_quote_reason'].includes(columnKey)) {
      bumpReplyItemsInputRevision()
      event.api.refreshCells({ force: true })
    }
  }

  function buildRespondItemPayload(row: QuotationItemForReply): {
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
  } {
    const id = Number(row.id)
    const mode = getRowResponseMode(row)
    const reason = String(row.no_quote_reason ?? '').trim()

    if (mode === 'no_quote') {
      return {
        id,
        response_type: 'no_quote',
        no_quote_reason: reason
      }
    }

    const taxCode = row.tax_code ? String(row.tax_code).trim() : ''
    const hasTax = taxCode !== ''
    const qtyRaw = row.moq
    const qty = qtyRaw == null || qtyRaw === '' ? null : parseQuotationGridNumber(qtyRaw)
    const before = parseQuotationGridNumber(row.unit_price_before_tax)
    const vat = hasTax ? clampQuotationVatRate(row.vat_rate) : null
    const vatForCalc = vat ?? 0
    const after = before > 0 ? before * (1 + vatForCalc / 100) : 0

    const payload = {
      id,
      response_type: 'quote' as const,
      moq: qty != null && qty > 0 ? qty : null,
      unit_price_before_tax: before > 0 ? before : null,
      tax_code: taxCode || null,
      vat_rate: hasTax ? vat : null,
      unit_price_after_tax: after > 0 ? after : null,
      lead_time_days: row.lead_time_days != null && row.lead_time_days !== '' ? Math.max(0, Math.trunc(parseQuotationGridNumber(row.lead_time_days))) : null,
      origin: row.origin ? String(row.origin).trim().toUpperCase() : null,
      ...(row.unit_from_supplier ? { unit: String(row.unit ?? '').trim() || null } : {}),
      quote_valid_until: String(row.quote_valid_until ?? '').slice(0, 10) || null,
      invoice_item_name: row.invoice_item_name ? String(row.invoice_item_name).trim() : null,
      manufacturer: row.manufacturer ? String(row.manufacturer).trim() : null,
      specification: row.specification ? String(row.specification).trim() : null,
      remark: row.remark ? String(row.remark).trim() : null
    }

    return payload
  }

  const replyItemsGridActions = computed<AgGridActionsConfig>(() => ({
    edit: { hide: true },
    delete: { hide: true },
    extraActions: [
      {
        key: 'quote-product',
        icon: 'i-lucide-circle-dollar-sign',
        color: 'primary',
        tooltip: t('supplierPortal.quoteProductRow'),
        show: row => canShowRowResponseActions(row as QuotationItemForReply)
          && getExplicitRowResponseMode(row as QuotationItemForReply) !== 'quote',
        onClick: row => markQuoteProductForRow(row as QuotationItemForReply)
      },
      {
        key: 'mark-no-quote',
        icon: 'i-lucide-ban',
        tooltip: t('supplierPortal.noQuoteProductRow'),
        color: 'error',
        show: row => canShowRowResponseActions(row as QuotationItemForReply)
          && getExplicitRowResponseMode(row as QuotationItemForReply) !== 'no_quote',
        onClick: row => markNoQuoteForRow(row as QuotationItemForReply)
      }
    ]
  }))

  const showReplyItemsRowActions = computed(() => !replyReadOnly.value)

  function resolveVndCurrencyCode(): string | undefined {
    const vnd = currencyOptions.value.find(r => isVndCurrency(r))
    return vnd?.code
  }

  function resolveCurrencyCodeFromRow(row: SupplierQuotationRow | null): string | undefined {
    const savedCode = String(row?.currency_code ?? '').trim().toUpperCase()
    if (savedCode && currencyOptions.value.some(r => String(r.code).toUpperCase() === savedCode)) {
      return savedCode
    }
    return resolveVndCurrencyCode()
  }

  async function loadCurrencies() {
    currenciesLoading.value = true
    try {
      const res = await lookupApi.getCurrencies()
      currencyOptions.value = (res.data ?? []).map(r => ({
        id: Number(r.id),
        name: String(r.name),
        code: String(r.code ?? r.name),
        amount: r.amount
      }))
    } catch {
      currencyOptions.value = []
    } finally {
      currenciesLoading.value = false
    }
  }

  function refreshReplyTaxColumnCells() {
    const api = replyGridApi.value
    if (!api || api.isDestroyed()) return
    api.refreshCells({
      columns: ['tax_code'],
      force: true
    })
  }

  async function loadTaxes() {
    taxesLoading.value = true
    try {
      const res = await lookupApi.getTaxes()
      taxOptions.value = (res.data ?? []).map(r => ({
        code: String(r.code).trim(),
        name: String(r.name).trim(),
        rate: clampQuotationVatRate(r.rate)
      }))
    } catch {
      taxOptions.value = []
    } finally {
      taxesLoading.value = false
      await nextTick()
      refreshReplyTaxColumnCells()
    }
  }

  function refreshReplyOriginColumnCells() {
    const api = replyGridApi.value
    if (!api || api.isDestroyed()) return
    api.refreshCells({
      columns: ['origin'],
      force: true
    })
  }

  async function loadOrigins() {
    originsLoading.value = true
    try {
      const res = await lookupApi.getOrigins()
      originOptions.value = filterOriginLookupItems(res.data)
    } catch {
      originOptions.value = []
    } finally {
      originsLoading.value = false
      await nextTick()
      refreshReplyOriginColumnCells()
    }
  }

  watch(
    () => taxOptions.value.length,
    () => {
      void nextTick(() => refreshReplyTaxColumnCells())
    }
  )

  watch(
    () => originOptions.value.length,
    () => {
      void nextTick(() => refreshReplyOriginColumnCells())
    }
  )

  watch(intlLocale, () => {
    if (selectedRow.value) {
      void loadReplyHeaderLookups()
      void loadTaxes()
      void loadOrigins()
    }
  })

  function onCurrencySelected() {
    currencyRateFieldError.value = undefined
    syncCurrencyRateFromSelection()
    refreshComputedAmountCells()
  }

  const currencySelectItems = computed(() =>
    currencyOptions.value.map(r => ({
      label: `${r.name} (${r.code})`,
      value: r.code
    }))
  )

  const replyItemColumnDefs = computed<ColDef<QuotationItemForReply>[]>(() => {
    void intlLocale.value
    void customCurrencyRate.value
    void taxOptions.value.length
    void originOptions.value.length
    const currencyCode = effectiveSelectedCurrency.value?.code ?? 'VND'
    const foreign = isForeignCurrencySelected.value
    const displayCurrency = foreign ? currencyCode : 'VND'

    const quoteAmountColumns: ColDef<QuotationItemForReply>[] = [
      {
        field: 'moq',
        colId: 'moq',
        headerName: t('common.quantity'),
        headerTooltip: t('common.quantity'),
        ...QUOTATION_GRID_NO_SERVER_OPS,
        ...quotationEditableNumberColDef<QuotationItemForReply>('moq'),
        editable: params => canEditQuoteFields(params.data),
        singleClickEdit: true,
        valueFormatter: ({ value }) => formatNumber(value),
        tooltipValueGetter: ({ value }) => formatNumber(value)
      },
      {
        field: 'unit_price_before_tax',
        colId: 'unit_price_before_tax',
        headerName: replyAmountColumnLabel('columnUnitPrice', displayCurrency),
        headerTooltip: replyAmountColumnLabel('columnUnitPrice', displayCurrency),
        ...QUOTATION_GRID_NO_SERVER_OPS,
        ...quotationEditableNumberColDef<QuotationItemForReply>('unit_price_before_tax'),
        editable: params => canEditQuoteFields(params.data),
        singleClickEdit: true,
        valueFormatter: ({ value }) => formatNumber(value),
        tooltipValueGetter: ({ value }) => formatNumber(value)
      },
      {
        colId: 'line_subtotal',
        headerName: replyAmountColumnLabel('columnLineAmount', displayCurrency),
        headerTooltip: replyAmountColumnLabel('columnLineAmount', displayCurrency),
        ...QUOTATION_GRID_NO_SERVER_OPS,
        valueGetter: ({ data }) => computeLineSubtotal(data),
        valueFormatter: ({ value }) => formatNumber(value),
        tooltipValueGetter: ({ value }) => formatNumber(value)
      },
      ...(foreign
        ? [{
            colId: 'line_subtotal_vnd',
            headerName: t('supplierPortal.columnLineAmountVnd'),
            headerTooltip: t('supplierPortal.columnLineAmountVnd'),
            ...QUOTATION_GRID_NO_SERVER_OPS,
            valueGetter: ({ data }: { data?: QuotationItemForReply }) => computeLineSubtotalVnd(data),
            valueFormatter: ({ value }: { value?: unknown }) => formatNumber(value as number | string),
            tooltipValueGetter: ({ value }: { value?: unknown }) => formatNumber(value as number | string)
          } as ColDef<QuotationItemForReply>]
        : []),
      {
        colId: 'tax_code',
        headerName: t('supplierPortal.columnVatType'),
        headerTooltip: t('supplierPortal.columnVatType'),
        ...QUOTATION_GRID_NO_SERVER_OPS,
        editable: params => canEditQuoteFields(params.data),
        singleClickEdit: true,
        cellEditor: ToggleSelectCellEditor,
        cellEditorParams: () => ({
          values: VAT_RATES.filter(rate => findTaxByRate(rate)).map(rate => `${rate}%`)
        }),
        valueGetter: ({ data }) => formatQuotationVatType(data),
        valueFormatter: ({ value }) => String(value ?? ''),
        tooltipValueGetter: ({ value }) => String(value ?? ''),
        valueSetter: (params) => {
          if (!params.data) return false
          if (isGridSelectEmptyValue(params.newValue)) {
            params.data.tax_code = null
            params.data.tax_name = null
            params.data.vat_rate = null
            return true
          }
          // Closing the list without a choice keeps the line's own code (import tax, for example).
          if (params.newValue === params.oldValue) return false
          const tax = findTaxByRate(Number.parseFloat(String(params.newValue)))
          if (!tax) return false
          params.data.tax_code = tax.code
          params.data.tax_name = tax.name
          params.data.vat_rate = tax.rate
          return true
        }
      },
      {
        field: 'tax_amount',
        colId: 'tax_amount',
        headerName: replyAmountColumnLabel('columnTaxAmount', displayCurrency),
        headerTooltip: replyAmountColumnLabel('columnTaxAmount', displayCurrency),
        ...QUOTATION_GRID_NO_SERVER_OPS,
        valueGetter: ({ data }) => computeTaxAmountInCurrency(data),
        valueFormatter: ({ value }) => formatNumber(value),
        tooltipValueGetter: ({ value }) => formatNumber(value)
      },
      ...(foreign
        ? [{
            colId: 'tax_amount_vnd',
            headerName: t('supplierPortal.columnTaxAmountVnd'),
            headerTooltip: t('supplierPortal.columnTaxAmountVnd'),
            ...QUOTATION_GRID_NO_SERVER_OPS,
            valueGetter: ({ data }: { data?: QuotationItemForReply }) => computeTaxAmountVnd(data),
            valueFormatter: ({ value }: { value?: unknown }) => formatNumber(value as number | string),
            tooltipValueGetter: ({ value }: { value?: unknown }) => formatNumber(value as number | string)
          } as ColDef<QuotationItemForReply>]
        : [])
    ]

    return [
      {
        field: 'item_name',
        headerName: colLabel('item_name'),
        headerTooltip: colLabel('item_name'),
        tooltipValueGetter: ({ value }) => String(value ?? '')
      },
      {
        field: 'request_pakd_specifications',
        headerName: t('supplierPortal.fieldBatecoSpecification'),
        headerTooltip: t('supplierPortal.fieldBatecoSpecification'),
        tooltipValueGetter: ({ value }) => String(value ?? '')
      },
      {
        field: 'unit',
        headerName: colLabel('unit'),
        headerTooltip: colLabel('unit'),
        editable: params => Boolean(params.data?.unit_from_supplier) && canEditQuoteFields(params.data),
        singleClickEdit: true,
        cellEditor: 'agTextCellEditor',
        cellEditorParams: { maxLength: 50 },
        tooltipValueGetter: ({ value }) => String(value ?? '')
      },
      {
        field: 'request_quantity',
        headerName: t('supplierPortal.fieldBatecoQuantity'),
        headerTooltip: t('supplierPortal.fieldBatecoQuantity'),
        valueFormatter: ({ value }) => formatNumber(value),
        tooltipValueGetter: ({ value }) => formatNumber(value)
      },
      {
        field: 'request_pakd_remark',
        headerName: t('supplierPortal.fieldBatecoRemark'),
        headerTooltip: t('supplierPortal.fieldBatecoRemark'),
        tooltipValueGetter: ({ value }) => String(value ?? '')
      },
      ...quoteAmountColumns,
      {
        field: 'invoice_item_name',
        headerName: colLabel('invoice_item_name'),
        headerTooltip: colLabel('invoice_item_name'),
        ...QUOTATION_GRID_NO_SERVER_OPS,
        editable: false,
        cellClass: replyTextFieldCellClass('invoice_item_name'),
        valueFormatter: ({ value, data }) => formatReplyTextCellValue(value, 'invoice_item_name', data),
        tooltipValueGetter: ({ value }) => String(value ?? '')
      },
      {
        field: 'specification',
        headerName: colLabel('specification'),
        headerTooltip: colLabel('specification'),
        ...QUOTATION_GRID_NO_SERVER_OPS,
        editable: false,
        cellClass: replyTextFieldCellClass('specification'),
        valueFormatter: ({ value, data }) => formatReplyTextCellValue(value, 'specification', data),
        tooltipValueGetter: ({ value }) => String(value ?? '')
      },
      {
        field: 'manufacturer',
        headerName: colLabel('manufacturer'),
        headerTooltip: colLabel('manufacturer'),
        ...QUOTATION_GRID_NO_SERVER_OPS,
        editable: false,
        cellClass: replyTextFieldCellClass('manufacturer'),
        valueFormatter: ({ value, data }) => formatReplyTextCellValue(value, 'manufacturer', data),
        tooltipValueGetter: ({ value }) => String(value ?? '')
      },
      {
        colId: 'origin',
        headerName: colLabel('origin'),
        headerTooltip: colLabel('origin'),
        ...QUOTATION_GRID_NO_SERVER_OPS,
        editable: params => canEditQuoteFields(params.data),
        singleClickEdit: true,
        cellEditor: ToggleSelectCellEditor,
        cellEditorParams: () => ({
          values: originOptions.value.map(item => item.name),
          searchable: true,
          searchPlaceholder: t('supplierPortal.originSelectSearchPlaceholder'),
          searchEmptyText: t('supplierPortal.originSelectSearchEmpty')
        }),
        valueGetter: ({ data }) => resolveOriginDisplayName(data),
        valueFormatter: ({ value }) => formatOriginCellValue(value),
        tooltipValueGetter: ({ value }) => formatOriginCellValue(value),
        valueSetter: (params) => {
          if (!params.data) return false
          if (isGridSelectEmptyValue(params.newValue)) {
            params.data.origin = null
            params.data.origin_name = null
            return true
          }
          const selected = String(params.newValue ?? '').trim()
          const origin = findOriginByName(selected)
          params.data.origin = origin?.code ?? null
          params.data.origin_name = origin?.name ?? null
          return true
        }
      },
      {
        field: 'lead_time_days',
        headerName: colLabel('lead_time_days'),
        headerTooltip: colLabel('lead_time_days'),
        ...QUOTATION_GRID_NO_SERVER_OPS,
        ...quotationEditableNumberColDef<QuotationItemForReply>('lead_time_days', { integer: true }),
        editable: params => canEditQuoteFields(params.data),
        singleClickEdit: true,
        valueFormatter: ({ value }) => formatNumber(value),
        tooltipValueGetter: ({ value }) => formatNumber(value)
      },
      {
        field: 'quote_valid_until',
        headerName: colLabel('quote_valid_until'),
        headerTooltip: colLabel('quote_valid_until'),
        ...QUOTATION_GRID_NO_SERVER_OPS,
        editable: params => canEditQuoteFields(params.data),
        singleClickEdit: true,
        cellEditor: 'agDateStringCellEditor',
        valueFormatter: ({ value }) => formatDate(value),
        tooltipValueGetter: ({ value }) => formatDate(value)
      },
      {
        field: 'remark',
        headerName: colLabel('remark'),
        headerTooltip: colLabel('remark'),
        ...QUOTATION_GRID_NO_SERVER_OPS,
        editable: false,
        cellClass: replyTextFieldCellClass('remark'),
        valueFormatter: ({ value, data }) => formatReplyTextCellValue(value, 'remark', data),
        tooltipValueGetter: ({ value }) => String(value ?? '')
      },
      quotationStatusColDef<QuotationItemForReply>('status', colLabel('status'), t),
      {
        field: 'no_quote_reason',
        headerName: t('quotation.columnNoQuoteReason'),
        headerTooltip: t('quotation.columnNoQuoteReason'),
        ...QUOTATION_GRID_NO_SERVER_OPS,
        editable: false,
        cellClass: replyTextFieldCellClass('no_quote_reason'),
        valueFormatter: ({ value, data }) => formatReplyTextCellValue(value, 'no_quote_reason', data),
        tooltipValueGetter: ({ value }) => String(value ?? '')
      },
      {
        field: 'return_reason',
        headerName: t('quotation.columnReturnReasonSupplier'),
        headerTooltip: t('quotation.columnReturnReasonSupplier'),
        ...QUOTATION_GRID_NO_SERVER_OPS,
        editable: false,
        cellClass: replyTextFieldCellClass('return_reason'),
        valueFormatter: ({ value, data }) => formatReplyTextCellValue(value, 'return_reason', data),
        tooltipValueGetter: ({ value }) => String(value ?? '')
      }
    ]
  })

  function createReplyItemsDatasource(quotationId: number): IDatasource {
    return createServerSideDatasource<QuotationItemForReply>(
      200,
      (payload: GridRequestPayload, request: IGetRowsParams) => {
        const filterModel = (request.filterModel ?? {}) as Record<string, unknown>
        return {
          ...payload,
          filters: Object.keys(filterModel).length > 0 ? filterModel : undefined
        }
      },
      (payload) => {
        replyItemsError.value = null
        if (!replyItemsGridInitialized.value) {
          replyItemsLoading.value = true
        }
        return quotationApi.listQuotationItemsForReply(quotationId, payload)
      },
      (items) => {
        recordRespondableItemIds(items)
        replyItemsGridInitialized.value = true
        replyItemsLoading.value = false
        void nextTick(() => refreshReplyTaxColumnCells())
      },
      (err: unknown) => {
        replyItemsError.value = getApiErrorDisplay(err)
        replyItemsGridInitialized.value = true
        replyItemsLoading.value = false
      }
    )
  }

  const replyTemplateBusy = ref(false)
  /** Upload percent while sending the file; 100 means the server is reading it. */
  const replyImportProgress = ref<number | null>(null)
  const replyImportErrors = ref<string[]>([])

  async function downloadReplyTemplate(lang: 'vi' | 'en') {
    const row = selectedRow.value
    if (!row || replyTemplateBusy.value) return
    replyTemplateBusy.value = true
    try {
      saveQuotationTemplate(await quotationApi.downloadSupplierQuotationTemplate(row.id, lang), row.quotation_request_code, lang)
    } catch (err: unknown) {
      toast.add({ title: getApiErrorDisplay(err) || t('quotation.downloadTemplateFailed'), color: 'error', icon: 'i-lucide-circle-alert' })
    } finally {
      replyTemplateBusy.value = false
    }
  }

  /** Fills the reply grid from the supplier's Excel; nothing is saved until they submit. */
  async function importReplyTemplate(file: File | null | undefined) {
    const row = selectedRow.value
    const api = replyGridApi.value
    if (!file || !row || !api || api.isDestroyed() || replyTemplateBusy.value || replyReadOnly.value) return
    if (!hasSingleFileExtension(file.name) || !file.name.toLowerCase().endsWith('.xlsx')) {
      toast.add({ title: t('uploads.invalidName'), color: 'error', icon: 'i-lucide-circle-alert' })
      return
    }
    replyTemplateBusy.value = true
    try {
      replyImportProgress.value = 0
      const res = await quotationApi.readSupplierQuotationTemplate(row.id, file, (percent) => {
        replyImportProgress.value = percent
      })
      const currency = res.data?.currency
      if (currency) {
        const option = currencyOptions.value.find(item => item.code.trim().toUpperCase() === currency.code)
        if (!option) {
          // Never fill prices under a currency other than the file's.
          toast.add({ title: t('supplierPortal.importCurrencyUnavailable', { currency: currency.code }), color: 'error', icon: 'i-lucide-circle-alert' })
          return
        }
        selectedCurrencyCode.value = option.code
        onCurrencySelected()
        if (currency.rate != null) {
          customCurrencyRate.value = currency.rate
          currencyRateDraft.value = formatNumber(currency.rate)
        }
      }
      const errors = [...(res.data?.errors ?? [])]
      const pending = new Map<number, ImportedReplyItem>((res.data?.items ?? []).map(item => [item.id, item]))
      const modes = new Map(rowResponseModeById.value)
      let filled = 0
      api.forEachNode((node) => {
        const data = node.data as QuotationItemForReply | undefined
        const item = data ? pending.get(Number(data.id)) : undefined
        if (!data || !item) return
        pending.delete(item.id)
        if (!quotationItemSupplierCanRespond(data.status)) return
        if (item.response_type === 'no_quote') {
          clearQuoteForRow(data)
          data.no_quote_reason = item.no_quote_reason
          modes.set(item.id, 'no_quote')
          filled++
          return
        }
        const vatRate = item.vat_rate
        const tax = item.tax_code
          ? findTaxByCode(item.tax_code)
          : vatRate == null ? undefined : findTaxByRate(vatRate)
        if (!item.tax_code && vatRate != null && !tax) {
          errors.push(t('supplierPortal.importVatUnknown', { row: item.row, rate: vatRate }))
          return
        }
        clearNoQuoteReasonForRow(data)
        Object.assign(data, {
          moq: item.moq,
          unit_price_before_tax: item.unit_price_before_tax,
          tax_code: item.tax_code ?? tax?.code ?? null,
          tax_name: tax?.name || item.tax_name || null,
          vat_rate: item.tax_code ? vatRate : tax?.rate ?? null,
          lead_time_days: item.lead_time_days,
          origin: item.origin,
          origin_name: item.origin ? (findOriginByCode(item.origin)?.name ?? null) : null,
          ...(item.invoice_item_name === undefined ? {} : { invoice_item_name: item.invoice_item_name }),
          ...(item.quote_valid_until === undefined ? {} : { quote_valid_until: item.quote_valid_until }),
          ...(item.unit === undefined || !data.unit_from_supplier ? {} : { unit: item.unit }),
          manufacturer: item.manufacturer,
          specification: item.specification,
          remark: item.remark
        })
        modes.set(item.id, 'quote')
        filled++
      })
      // shortcut: only rows already loaded in the grid (first 200) are filled; page through first for longer requests.
      for (const item of pending.values()) {
        errors.push(t('supplierPortal.importRowNotLoaded', { row: item.row }))
      }
      rowResponseModeById.value = modes
      bumpReplyItemsInputRevision()
      api.refreshCells({ force: true })
      replyImportErrors.value = errors
      toast.add({
        title: t('supplierPortal.importFilled', { count: filled }),
        description: filled > 0 ? t('supplierPortal.importReviewHint') : undefined,
        color: errors.length > 0 ? 'warning' : 'success',
        icon: errors.length > 0 ? 'i-lucide-circle-alert' : 'i-lucide-circle-check'
      })
    } catch (err: unknown) {
      toast.add({ title: getApiErrorDisplay(err), color: 'error', icon: 'i-lucide-circle-alert' })
    } finally {
      replyTemplateBusy.value = false
      replyImportProgress.value = null
    }
  }

  function onReplyGridReady(params: GridReadyEvent) {
    replyGridApi.value = params.api
    params.api.addEventListener('cellValueChanged', onReplyCellValueChanged)
    params.api.addEventListener('cellClicked', onReplyCellClicked)
    const id = selectedRow.value?.id
    if (id != null) {
      params.api.setGridOption('datasource', createReplyItemsDatasource(id))
    }
  }

  function resetReplyModalState() {
    closeReplyTextFieldModal()
    onReplyTextFieldModalClosed()
    replyReadOnly.value = false
    rowResponseModeById.value = new Map()
    replyItemsInputRevision.value = 0
    respondableItemIds.value = new Set()
    replyItemsGridInitialized.value = false
    replyItemsLoading.value = false
    replyItemsError.value = null
    replyImportErrors.value = []
    currencyRateFieldError.value = undefined
    currencyOptions.value = []
    taxOptions.value = []
    originOptions.value = []
    resetReplyHeaderFields()
    selectedCurrencyCode.value = undefined
    customCurrencyRate.value = null
    currencyRateDraft.value = ''
    selectedRow.value = null
    if (replyGridApi.value && !replyGridApi.value.isDestroyed()) {
      replyGridApi.value.setGridOption('datasource', undefined as unknown as IDatasource)
    }
    replyGridApi.value = null
  }

  async function prepareEditFromRow(row: SupplierQuotationRow) {
    rowResponseModeById.value = new Map()
    replyItemsInputRevision.value = 0
    respondableItemIds.value = new Set()
    replyItemsGridInitialized.value = false
    replyItemsLoading.value = false
    replyItemsError.value = null
    selectedRow.value = row
    replyReadOnly.value = supplierQuotationListEditReadOnly(row)
    currencyRateFieldError.value = undefined
    await loadCurrencies()
    await loadTaxes()
    await loadOrigins()
    await loadReplyHeaderLookups()

    let headerRow: SupplierQuotationRow = row
    try {
      const res = await quotationApi.getSupplierQuotation(row.id)
      if (res.data) {
        headerRow = { ...row, ...res.data }
        selectedRow.value = headerRow
        patchListQuotationRow(row.id, res.data)
      }
    } catch {

    }

    syncReplyHeaderFromRow(headerRow)
    selectedCurrencyCode.value = resolveCurrencyCodeFromRow(headerRow)
    syncCurrencyRateFromSelection()
  }

  useAgGridForm({
    reset: resetReplyModalState,
    formModalFooterVisible: showReplyModalFooter
  })

  function markReplyModalSubmitted() {
    void refreshNuxtData(SUPPLIER_PENDING_QUOTATIONS_KEY)
    replyReadOnly.value = true
    if (!selectedRow.value) return

    const actorId = Number(auth.user.value?.id ?? 0)
    const responderId = actorId > 0 ? actorId : persistedResponderId.value
    const responderName = responderId
      ? (resolveQuoterNameOnly(responderId) || String(selectedRow.value.responder_username ?? '').trim())
      : String(selectedRow.value.responder_username ?? '').trim()
    const responderLookupLabel = responderId
      ? (resolveQuoterDisplayName(responderId) || String(selectedRow.value.responder_lookup_label ?? '').trim())
      : String(selectedRow.value.responder_lookup_label ?? '').trim()

    const nextRow: SupplierQuotationRow = {
      ...selectedRow.value,
      status: 'pending_evaluation',
      ...(responderId
        ? {
            responder: responderId,
            responder_username: responderName || selectedRow.value.responder_username,
            responder_lookup_label: responderLookupLabel || selectedRow.value.responder_lookup_label
          }
        : {})
    }
    selectedRow.value = nextRow
    patchListQuotationRow(nextRow.id, {
      status: 'pending_evaluation',
      ...(responderId
        ? {
            responder: responderId,
            responder_username: nextRow.responder_username
          }
        : {})
    })
  }

  async function submitReply() {
    if (!selectedRow.value || replySubmitting.value || replyReadOnly.value) return

    replySubmitting.value = true
    try {
      const items: ReturnType<typeof buildRespondItemPayload>[] = []
      let hasIncompleteRow = false
      replyGridApi.value?.forEachNode((node) => {
        const row = node.data as QuotationItemForReply | undefined
        if (!row) return
        if (!quotationItemSupplierCanRespond(row.status)) return
        const id = Number(row.id)
        if (!Number.isInteger(id) || id <= 0) return
        if (!isRowResponseComplete(row)) {
          hasIncompleteRow = true
          return
        }
        items.push(buildRespondItemPayload(row))
      })

      if (hasIncompleteRow) {
        toast.add({
          title: t('supplierPortal.respondIncompleteRows'),
          color: 'warning',
          icon: 'i-lucide-circle-alert'
        })
        return
      }

      if (items.length === 0) {
        markReplyModalSubmitted()
        toast.add({
          title: t('supplierPortal.respondSuccess'),
          description: t('supplierPortal.viewOnlyHint'),
          color: 'info',
          icon: 'i-lucide-info'
        })
        return
      }

      const currencyCode = String(selectedCurrencyCode.value ?? '').trim().toUpperCase()
      if (!currencyCode) {
        toast.add({
          title: t('supplierPortal.currencyLabel'),
          description: t('supplierPortal.currencyPlaceholder'),
          color: 'warning',
          icon: 'i-lucide-circle-alert'
        })
        return
      }

      if (replyPaymentTermsIsOther.value && !replyPaymentTermsNote.value.trim()) {
        paymentTermsNoteError.value = t('supplierPortal.paymentTermsNoteRequired')
        toast.add({ title: paymentTermsNoteError.value, color: 'warning', icon: 'i-lucide-circle-alert' })
        return
      }

      currencyRateFieldError.value = undefined
      const currencyRatePayload = customCurrencyRate.value != null && customCurrencyRate.value > 0
        ? customCurrencyRate.value
        : effectiveCurrencyRate()

      const res = await quotationApi.respondToQuotation(selectedRow.value.id, {
        currency_code: currencyCode,
        currency_rate: currencyRatePayload,
        ...buildReplyHeaderPayload(),
        items
      })
      toast.add({
        title: res.message,
        color: 'success',
        icon: 'i-lucide-circle-check'
      })
      markReplyModalSubmitted()
      rowResponseModeById.value = new Map()
      replyGridApi.value?.purgeInfiniteCache()
      listGrid.reload()
    } catch (err: unknown) {
      const fieldErrors = getApiFieldErrors(err)
      const rateErr = fieldErrors.find(e => e.name === 'currency_rate')
      if (rateErr) {
        currencyRateFieldError.value = rateErr.message
      }
      paymentTermsNoteError.value = fieldErrors.find(e => e.name === 'payment_terms_note')?.message
      toast.add({
        title: getApiErrorDisplay(err),
        color: 'error',
        icon: 'i-lucide-circle-alert'
      })
    } finally {
      replySubmitting.value = false
    }
  }

  return {
    t,
    formatNumber,
    formatDate,
    formatDateTime,
    intlLocale,
    resolveQuotationStatusDisplayLabel,
    getQuotationRowClass,
    statusBadgeColor,
    quotationApi,
    lookupApi,
    auth,
    colLabel,
    toast,
    isSupplierUser,
    loading,
    initialized,
    activeStatus,
    statusTabItems,
    activeStatusTab,
    selectedStatusItem,
    statusSelectWidthCh,
    sqReplyCardUi,
    replyHeaderFieldIcon,
    replyHeaderInfoAccent,
    replyModalDocSubtitle,
    replyModalStatusLabel,
    buildReplyModalHeaderFields,
    createDatasource,
    listGrid,
    listGridApi,
    onListGridReady,
    patchListQuotationRow,
    modalQuotationStatus,
    getRowId,
    columnDefs,
    replyReadOnly,
    gridActions,
    selectedRow,
    replyGridApi,
    rowResponseModeById,
    replyItemsInputRevision,
    replyItemsLoading,
    replyItemsGridInitialized,
    replyItemsError,
    replySubmitting,
    currencyRateFieldError,
    currenciesLoading,
    currencyOptions,
    selectedCurrencyCode,
    customCurrencyRate,
    formatCompanyUserLabel,
    assignedQuoterLabel,
    persistedResponderId,
    respondableItemIds,
    recordRespondableItemIds,
    bumpReplyItemsInputRevision,
    allRespondableItemsComplete,
    showSubmitReplyButton,
    showReplyModalFooter,
    canShowRowResponseActions,
    hasRowQuoteInput,
    hasRowNoQuoteInput,
    getRowResponseMode,
    isRowResponseComplete,
    isRowNoQuoteMode,
    isRowQuoteMode,
    setRowResponseMode,
    clearQuoteForRow,
    markNoQuoteForRow,
    clearNoQuoteReasonForRow,
    focusQuoteMoqCell,
    markQuoteProductForRow,
    canEditQuoteFields,
    canEditNoQuoteReason,
    replyHeaderLookupsLoading,
    replyDescription,
    replyPaymentTermsCode,
    replyPaymentTermsNote,
    replyPaymentTermsIsOther,
    paymentTermsNoteError,
    replyShipViaCode,
    replyFreightTermsCode,
    replyFobPointCode,
    replyPortOfLoading,
    paymentTermSelectItems,
    shipViaSelectItems,
    freightTermSelectItems,
    fobPointSelectItems,
    resolveLookupLabel,
    paymentTermOptions,
    shipViaOptions,
    freightTermOptions,
    fobPointOptions,
    replyTextFieldModalOpen,
    replyTextFieldModalField,
    replyTextFieldModalRow,
    replyTextFieldDraft,
    replyTextFieldLabel,
    replyTextFieldIcon,
    isReplyTextFieldClickable,
    isReplyTextFieldEditable,
    replyTextFieldModalEditable,
    replyTextFieldModalUseTextarea,
    replyTextFieldModalShowSave,
    replyTextFieldModalTitle,
    replyTextFieldModalMaxLength,
    formatReplyTextCellValue,
    replyTextFieldCellClass,
    openReplyTextFieldModal,
    onReplyTextFieldModalClosed,
    saveReplyTextFieldModal,
    onReplyCellClicked,
    selectedCurrency,
    isForeignCurrencySelected,
    resolveDefaultCurrencyRate,
    effectiveCurrencyRate,
    effectiveSelectedCurrency,
    syncCurrencyRateFromSelection,
    refreshComputedAmountCells,
    refreshVndAmountCells,
    parseCurrencyRateInput,
    currencyRateDraft,
    onCurrencyRateFocusIn,
    onCurrencyRateBlur,
    onCurrencyRateDraftInput,
    selectedCurrencyAmountLabel,
    replyDocumentTotalFields,
    resolveUnitPriceAfterTax,
    shouldUseStoredLineTotals,
    computeLiveLineTotalForeign,
    computeTaxAmount,
    computeLineTotalForeign,
    computeLineTotalVnd,
    onReplyCellValueChanged,
    buildRespondItemPayload,
    replyItemsGridActions,
    showReplyItemsRowActions,
    resolveVndCurrencyCode,
    resolveCurrencyCodeFromRow,
    loadCurrencies,
    onCurrencySelected,
    currencySelectItems,
    replyItemColumnDefs,
    createReplyItemsDatasource,
    onReplyGridReady,
    replyTemplateBusy,
    replyImportProgress,
    replyImportErrors,
    downloadReplyTemplate,
    importReplyTemplate,
    resetReplyModalState,
    prepareEditFromRow,
    markReplyModalSubmitted,
    submitReply,
  }
}
