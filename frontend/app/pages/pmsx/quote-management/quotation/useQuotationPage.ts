import type { TabsItem, CommandPaletteGroup } from '@nuxt/ui'
import type {
  CellClickedEvent,
  ColDef,
  GridApi,
  GridReadyEvent,
  IDatasource,
  IGetRowsParams
} from 'ag-grid-community'
import type { AnyCalendarDate } from '@internationalized/date'
import { CalendarDate } from '@internationalized/date'
import { useTranslation } from 'i18next-vue'
import { computed, defineComponent, h, markRaw, nextTick, ref, resolveComponent, shallowRef, watch } from 'vue'
import {
  createServerSideDatasource,
  mergeGridContextWithActions,
  type AgGridActionsConfig,
  type GridRequestPayload,
  useAgGridColumnLabel,
  useAgGridInfiniteList
} from '~/composables/useAgGrid'
import type { EmployeeOption, ItemLookupItem, LookupItem, SupplierCompanyLookupItem } from '~/composables/useLookup'
import { matchSupplierCompanyLookupItem, supplierCompanyPickerValue, useLookup } from '~/composables/useLookup'
import {
  buildTimestampedCode,
  useQuotationManagement,
  type QuotationItemForReply,
  type QuotationRequestItemRow,
  type SupplierQuotationRow
} from '~/composables/useQuotationManagement'
import { useFormat } from '~/composables/useFormat'
import { calendarDateToIso, parseDateToCalendar } from '~/utils/dateInput'
import {
  buyerQuotationCanCancel,
  buyerQuotationCanExtendDeadline,
  editModalQuotationCanViewItems,
  resolveQuotationStatusDisplayLabel,
  resolveQuotationDocRowStatus,
  getQuotationRowClass,
  isVndCurrency,
  normalizeQuotationStatus,
  formatQuotationStatus,
  quotationItemBuyerCanReturn,
  quotationItemBuyerCanCancel,
  QUOTATION_GRID_NO_SERVER_OPS,
  quotationStatusColDef,
  quoteTotalInVnd,
  RFQ_LIFECYCLE_STEPS,
  formatQuotationViewTextCellValue,
  rfqCanCancel,
  rfqCanRemoveSupplierAssignment,
  rfqCanSave,
  rfqCanSend,
  rfqCanExtendDeadline,
  buyerRfqActionBlockedByExpiry,
  rfqEditTabIcon,
  rfqIsFullEditor,
  rfqIsViewOnlyEditor,
  rfqItemCanAssignSupplier,
  rfqItemCanCancelLine,
  rfqItemCanDelete,
  rfqItemShowActionsColumn,
  rfqLifecycleActiveIndex,
  formatQuotationVatRateDisplay,
  formatQuotationVatType,
  normalizeOriginDisplayText,
  parseQuotationGridNumber,
  type CurrencyOption
} from '~/utils/quotationManagement'
import { getApiFieldErrors, getApiErrorDisplay } from '~/utils/response'

type QuotationHeaderLookupKey = 'payment_terms' | 'ship_via' | 'freight_terms' | 'fob_point'

type QuotationHeaderLookups = {
  paymentTermOptions: LookupItem[]
  shipViaOptions: LookupItem[]
  freightTermOptions: LookupItem[]
  fobPointOptions: LookupItem[]
}

const EMPTY_QUOTATION_HEADER_LOOKUPS: QuotationHeaderLookups = {
  paymentTermOptions: [],
  shipViaOptions: [],
  freightTermOptions: [],
  fobPointOptions: []
}

const QUOTATION_HEADER_FIELD_ICONS: Record<string, string> = {
  description: 'i-lucide-align-left',
  payment_terms_code: 'i-lucide-credit-card',
  ship_via_code: 'i-lucide-truck',
  freight_terms_code: 'i-lucide-package',
  fob_point_code: 'i-lucide-handshake',
  port_of_loading: 'i-lucide-map-pin',
  address: 'i-lucide-home',
  employee_name: 'i-lucide-user-round'
}

const QUOTATION_HEADER_INFO_ACCENT: Record<string, { icon: string, iconBox: string, card: string }> = {
  description: { icon: 'qr-accent-icon--violet', iconBox: 'qr-accent-icon-box--violet', card: 'qr-accent-card--violet' },
  payment_terms_code: { icon: 'qr-accent-icon--emerald', iconBox: 'qr-accent-icon-box--emerald', card: 'qr-accent-card--emerald' },
  ship_via_code: { icon: 'qr-accent-icon--sky', iconBox: 'qr-accent-icon-box--sky', card: 'qr-accent-card--sky' },
  freight_terms_code: { icon: 'qr-accent-icon--amber', iconBox: 'qr-accent-icon-box--amber', card: 'qr-accent-card--amber' },
  fob_point_code: { icon: 'qr-accent-icon--primary', iconBox: 'qr-accent-icon-box--primary', card: 'qr-accent-card--primary' },
  port_of_loading: { icon: 'qr-accent-icon--violet', iconBox: 'qr-accent-icon-box--violet', card: 'qr-accent-card--violet' },
  address: { icon: 'qr-accent-icon--rose', iconBox: 'qr-accent-icon-box--rose', card: 'qr-accent-card--rose' },
  employee_name: { icon: 'qr-accent-icon--amber', iconBox: 'qr-accent-icon-box--amber', card: 'qr-accent-card--amber' }
}

function resolveQuotationHeaderLookupLabel(
  code: string | null | undefined,
  options: LookupItem[]
): string {
  const trimmed = String(code ?? '').trim()
  if (!trimmed) return ''
  return options.find(item => item.code === trimmed)?.name ?? trimmed
}

async function fetchQuotationHeaderLookups(lookupApi: {
  getPaymentTerms: () => Promise<{ data?: LookupItem[] }>
  getShipVia: () => Promise<{ data?: LookupItem[] }>
  getFreightTerms: () => Promise<{ data?: LookupItem[] }>
  getFobPoint: () => Promise<{ data?: LookupItem[] }>
}): Promise<QuotationHeaderLookups> {
  const [paymentRes, shipRes, freightRes, fobRes] = await Promise.all([
    lookupApi.getPaymentTerms(),
    lookupApi.getShipVia(),
    lookupApi.getFreightTerms(),
    lookupApi.getFobPoint()
  ])

  return {
    paymentTermOptions: paymentRes.data ?? [],
    shipViaOptions: shipRes.data ?? [],
    freightTermOptions: freightRes.data ?? [],
    fobPointOptions: fobRes.data ?? []
  }
}

function formatQuotationHeaderLookupValue(
  resolve: QuotationHeaderLookupKey,
  quotation: SupplierQuotationRow | null | undefined,
  lookups: QuotationHeaderLookups
): string {
  if (!quotation) return '—'
  if (resolve === 'payment_terms' && quotation.payment_terms_note) return quotation.payment_terms_note

  const lookupMap: Record<QuotationHeaderLookupKey, { code: unknown, options: LookupItem[] }> = {
    payment_terms: { code: quotation.payment_terms_code, options: lookups.paymentTermOptions },
    ship_via: { code: quotation.ship_via_code, options: lookups.shipViaOptions },
    freight_terms: { code: quotation.freight_terms_code, options: lookups.freightTermOptions },
    fob_point: { code: quotation.fob_point_code, options: lookups.fobPointOptions }
  }

  const { code, options } = lookupMap[resolve]
  const label = resolveQuotationHeaderLookupLabel(
    code == null || code === '' ? null : String(code),
    options
  )
  return label || '—'
}

export const rfqCardUi = {
  body: 'p-0 sm:p-0',
  header: 'qr-rfq-card__header'
}

export function useQuotationPage() {
  const { t } = useTranslation()
  const { formatNumber, formatDate, formatDateTime, intlLocale } = useFormat()
  const auth = useAuth()
  useHead(() => ({ title: t('nav.pmsxQuoteManage') }))
  const quotationApi = useQuotationManagement()
  const lookupApi = useLookup()
  const colLabel = useAgGridColumnLabel()
  const toast = useToast()
  const isInternalQuotationManager = computed(() =>
    auth.isInternalUser.value && auth.hasModule('QUOTATION')
  )
  
  const loading = ref(true)
  const initialized = ref(false)
  
  function createDatasource(): IDatasource {
    return createServerSideDatasource<SupplierQuotationRow>(
      50,
      (payload: GridRequestPayload, request: IGetRowsParams) => {
        const filterModel = (request.filterModel ?? {}) as Record<string, unknown>
        return {
          ...payload,
          filters: Object.keys(filterModel).length > 0 ? filterModel : undefined
        }
      },
      (payload) => {
        listGrid.loadError.value = null
        if (!initialized.value) loading.value = true
        return quotationApi.listAllQuotationDocs(payload)
      },
      () => {
        initialized.value = true
        loading.value = false
      },
      (err) => {
        listGrid.loadError.value = getApiErrorDisplay(err)
        initialized.value = true
        loading.value = false
      }
    )
  }
  
  const listGrid = useAgGridInfiniteList({
    createDatasource
  })
  
  function getRowId(params: { data?: SupplierQuotationRow }): string {
    return params.data?.id != null ? String(params.data.id) : ''
  }
  
  const columnDefs = computed<ColDef<SupplierQuotationRow>[]>(() => {
    void intlLocale.value
    return [
      {
        field: 'status',
        headerName: colLabel('status'),
        headerTooltip: colLabel('status'),
        sortable: true,
        filter: 'agTextColumnFilter',
        filterParams: { debounceMs: 400 },
        tooltipValueGetter: ({ value }) => String(value ?? ''),
        valueFormatter: ({ value }) => String(value ?? '')
      },
      {
        field: 'quotation_code',
        headerName: colLabel('quotation_code'),
        headerTooltip: colLabel('quotation_code'),
        tooltipValueGetter: ({ value }) => String(value ?? '')
      },
      {
        // joined after paging from local quotations (list itself comes from Bravo), so no server sort/filter
        field: 'quotation_request_code',
        headerName: colLabel('quotation_request_code'),
        headerTooltip: colLabel('quotation_request_code'),
        sortable: false,
        filter: false,
        tooltipValueGetter: ({ value }) => String(value ?? '')
      },
      {
        field: 'supplier_name',
        headerName: colLabel('company_name'),
        headerTooltip: colLabel('company_name'),
        valueGetter: ({ data }) => String(data?.supplier_name ?? '').trim() || '',
        tooltipValueGetter: ({ data }) => String(data?.supplier_name ?? '').trim() || ''
      },
      {
        field: 'employee_name',
        headerName: colLabel('doc_creator'),
        headerTooltip: colLabel('doc_creator'),
        valueGetter: ({ data }) => String(data?.employee_plain_name ?? '').trim() || '',
        tooltipValueGetter: ({ data }) => String(data?.employee_plain_name ?? '').trim() || ''
      },
      {
        field: 'quote_date',
        headerName: colLabel('quote_date'),
        headerTooltip: colLabel('quote_date'),
        valueFormatter: ({ value }) => formatDate(value),
        tooltipValueGetter: ({ value }) => formatDate(value)
      }
    ]
  })
  
  const quickView = useListQuickView<SupplierQuotationRow, QuotationItemForReply>({
    rowId: row => row.biz_doc_id_qr ?? null,
    load: async (row) => {
      const res = await quotationApi.listQuotationDocItems(String(row.biz_doc_id_qr), { page: 1, per_page: 200 })
      const items = res.data?.items ?? []
      return { items, total: res.data?.pagination?.total ?? items.length }
    }
  })
  const quickViewColumnDefs = computed<ColDef<QuotationItemForReply>[]>(() => {
    void intlLocale.value
    const currency = quickView.row?.currency_code || 'VND'
    const text = (field: keyof QuotationItemForReply, headerName = colLabel(field)): ColDef<QuotationItemForReply> => ({
      field,
      headerName,
      headerTooltip: headerName,
      tooltipValueGetter: ({ value }) => String(value ?? '')
    })
    const number = (field: keyof QuotationItemForReply, headerName: string): ColDef<QuotationItemForReply> => ({
      ...text(field, headerName),
      valueFormatter: ({ value }) => formatNumber(value) || '',
      tooltipValueGetter: ({ value }) => formatNumber(value) || ''
    })
    return [
      text('request_project_code', colLabel('request_inquiry_code')),
      text('request_item_code', colLabel('item_code')),
      text('item_name'),
      text('specification'),
      text('unit'),
      number('moq', t('common.quantity')),
      number('unit_price_before_tax', t('supplierPortal.columnUnitPrice', { currency })),
      {
        ...text('vat_rate', t('supplierPortal.columnVatType')),
        valueFormatter: ({ data }) => formatQuotationVatType(data),
        tooltipValueGetter: ({ data }) => data?.tax_name || formatQuotationVatType(data)
      },
      text('remark')
    ]
  })

  function getQuotationRowStatus(row: SupplierQuotationRow): string {
    return resolveQuotationDocRowStatus(row)
  }
  
  const editModalOpen = ref(false)
  const editRequestId = ref<number | null>(null)
  const initialQuotationId = ref<number | null>(null)
  const initialQuotationRow = ref<SupplierQuotationRow | null>(null)
  function getRfqIdFromRow(row: SupplierQuotationRow): number | null {
    const raw = row.quotation_request_id
    const id = Number(raw)
    return Number.isInteger(id) && id > 0 ? id : null
  }
  
  function resolveSelectedQuotationId(): number | null {
    const id = Number(selectedQuotation.value?.id)
    return Number.isInteger(id) && id > 0 ? id : null
  }

  function applyQuotationDetailRow(row: SupplierQuotationRow) {
    selectedQuotation.value = { ...row }
    quotationItemsError.value = null
    clearMarkedReturnRows()
    clearMarkedQuotationItemCancelRows()
    syncQuotationExpiredBaseline()
    reloadQuotationItemsGrid()
  }

  function openRfqWorkModal(row: SupplierQuotationRow) {
    applyQuotationDetailRow(row)
    initialQuotationId.value = row.id
    initialQuotationRow.value = row
    editModalOpen.value = true
  }
  
  watch(editModalOpen, (isOpen) => {
    if (!isOpen) {
      initialQuotationId.value = null
      initialQuotationRow.value = null
      selectedQuotation.value = null
      quotationItemsError.value = null
    }
  })
  
  function handleRfqUpdated() {
    listGrid.reload()
  }
  
  const listCancelQuotationId = ref<number | null>(null)
  const listCancelQuotationReason = ref('')
  const listCancelModalOpen = ref(false)
  const listCancelSubmitting = ref(false)
  
  function openListCancelQuotationModal(row: SupplierQuotationRow) {
    const id = row.id
    if (!id || !buyerQuotationCanCancel(getQuotationRowStatus(row))) return
    listCancelQuotationId.value = id
    listCancelQuotationReason.value = ''
    listCancelModalOpen.value = true
  }
  
  async function confirmListCancelQuotation() {
    const id = listCancelQuotationId.value
    const reason = listCancelQuotationReason.value.trim()
    if (!id || !reason || listCancelSubmitting.value) return
    listCancelSubmitting.value = true
    try {
      const res = await quotationApi.cancelQuotation(id, reason)
      toast.add({
        title: res.message || t('quotation.cancelQuotationSuccess'),
        color: 'success',
        icon: 'i-lucide-circle-check'
      })
      listCancelModalOpen.value = false
      listCancelQuotationId.value = null
      listCancelQuotationReason.value = ''
      if (editModalOpen.value && resolveSelectedQuotationId() === id) {
        editModalOpen.value = false
      }
      handleRfqUpdated()
    } catch (err: unknown) {
      toast.add({
        title: getApiErrorDisplay(err),
        color: 'error',
        icon: 'i-lucide-circle-alert'
      })
    } finally {
      listCancelSubmitting.value = false
    }
  }
  
  const gridActions = computed<AgGridActionsConfig>(() => ({
    edit: {
      onClick: row => openRfqWorkModal(row as SupplierQuotationRow)
    }
  }))
  
  function getListRowClass(params: { data?: SupplierQuotationRow }) {
    return getQuotationRowClass(params.data as Record<string, unknown> | undefined)
  }
  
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
    return STATUS_BADGE_COLOR[normalizeQuotationStatus(status)] ?? 'primary'
  }
  
  const editGridApi = shallowRef<GridApi | null>(null)
  const editLoading = ref(false)
  const editError = ref<string | null>(null)
  const editForm = ref<Record<string, string>>({})
  const editFieldErrors = ref<Record<string, string>>({})
  const deletingItems = ref(false)
  const editEmployeeOptions = ref<EmployeeOption[]>([])
  const editEmployeeLoading = ref(false)
  const selectedPersonInChargeId = ref<number>()
  const editItemsLoading = ref(false)
  const supplierNameCache = ref<Record<string, string>>({})
  const supplierNameLoadingMap = ref<Record<string, boolean>>({})
  const supplierPickerOpen = ref(false)
  const supplierPickerSearch = ref('')
  const supplierPickerRows = ref<SupplierCompanyLookupItem[]>([])
  const supplierPickerLoading = ref(false)
  const supplierPickerDraftTaxNos = ref<string[]>([])
  const supplierPickerPage = ref(1)
  const supplierPickerLastPage = ref(1)
  const supplierPickerPageSize = 50
  const supplierPickerMountRef = ref<HTMLElement | null>(null)
  const supplierPickerEditingItemId = ref<number | null>(null)
  const supplierTaxNosByItemId = ref<Record<number, string[]>>({})
  const lockedSupplierTaxNosByItemId = ref<Record<number, string[]>>({})
  
  type EditBaseline = {
    personInChargeUserId?: number
    expiredDate: string
    quotationExpiredDate: string
    supplierAssignments: Record<number, string[]>
    activeItemIds: number[]
  }
  
  const editBaseline = ref<EditBaseline>({
    personInChargeUserId: undefined,
    expiredDate: '',
    quotationExpiredDate: '',
    supplierAssignments: {},
    activeItemIds: []
  })
  
  function mergeSupplierAssignments(
    baseline: Record<number, string[]>,
    overrides: Record<number, string[]>
  ): Record<number, string[]> {
    const merged: Record<number, string[]> = {}
    const ids = new Set([
      ...Object.keys(baseline).map(Number),
      ...Object.keys(overrides).map(Number)
    ])
    for (const id of ids) {
      if (!Number.isInteger(id) || id <= 0) continue
      merged[id] = overrides[id] !== undefined
        ? [...normalizeSupplierTaxNoList(overrides[id])]
        : [...normalizeSupplierTaxNoList(baseline[id])]
    }
    return merged
  }
  
  function supplierAssignmentTaxNoKey(taxNos: string[] | undefined): string {
    return normalizeSupplierTaxNoList(taxNos ?? []).slice().sort().join('\0')
  }
  
  function supplierAssignmentMapsEqual(
    a: Record<number, string[]>,
    b: Record<number, string[]>
  ): boolean {
    const ids = new Set([
      ...Object.keys(a).map(Number),
      ...Object.keys(b).map(Number)
    ].filter(id => Number.isInteger(id) && id > 0))
    for (const id of ids) {
      if (supplierAssignmentTaxNoKey(a[id]) !== supplierAssignmentTaxNoKey(b[id])) {
        return false
      }
    }
    return true
  }
  
  let supplierPickerSearchTimer: ReturnType<typeof setTimeout> | null = null
  let supplierPickerFetchSeq = 0
  let supplierPickerScrollEl: HTMLElement | null = null
  const readonlyEditFields = new Set([
    'code',
    'request_date',
    'cancel_reason',
    'status',
    'created_by_username',
    'created_at',
    'updated_at'
  ])
  const hiddenEditFields = new Set([
    'id',
    'created_by_user_id',
    'person_in_charge_username',
    'person_in_charge_user_id',
    'quotation_request_code'
  ])
  
  const editFieldKeys = computed(() => Object.keys(editForm.value))
  const editReadonlyFields = computed(() => editFieldKeys.value.filter(k => readonlyEditFields.has(k)))
  const editWritableFields = computed(() => editFieldKeys.value.filter(k => !readonlyEditFields.has(k) && !hiddenEditFields.has(k)))
  const fieldLabel = (key: string) => colLabel(key)
  const requestStatus = computed(() => String(editForm.value.status ?? '').trim().toLowerCase())
  const canEditProducts = computed(() => rfqIsFullEditor(requestStatus.value))
  const canEditSuppliers = computed(() =>
    isRfqWorkMode.value && rfqItemCanAssignSupplier(requestStatus.value)
  )
  const canRemoveSupplierAssignment = computed(() => rfqCanRemoveSupplierAssignment(requestStatus.value))
  const showItemsActionsColumn = computed(() => rfqItemShowActionsColumn(requestStatus.value))
  const canSaveRequest = computed(() => rfqCanSave(requestStatus.value))
  const isViewOnlyMode = computed(() => rfqIsViewOnlyEditor(requestStatus.value))
  const rfqExpiredDate = computed(() => editForm.value.expired_date)
  const isExpiredDateEditable = computed(() =>
    isRfqWorkMode.value
    && rfqCanExtendDeadline(requestStatus.value, rfqExpiredDate.value)
  )
  const isPersonInChargeEditable = computed(() =>
    isRfqWorkMode.value && requestStatus.value === 'draft'
  )
  const quotationExpiredDateDraft = ref('')
  
  const isQuotationExpiredDateEditable = computed(() =>
    isQuotationWorkMode.value
    && !!focusQuotation.value
    && buyerQuotationCanExtendDeadline(
      resolveQuotationDocRowStatus(focusQuotation.value),
      rfqExpiredDate.value
    )
  )
  const canCancelRequestLine = computed(() => {
    const s = requestStatus.value
    if (s !== 'pending_response' && s !== 'pending_evaluation') return false
    return !buyerRfqActionBlockedByExpiry(rfqExpiredDate.value)
  })
  const canSendRfq = computed(() => isRfqWorkMode.value && rfqCanSend(requestStatus.value))
  const canCancelRfq = computed(() => isRfqWorkMode.value && rfqCanCancel(requestStatus.value))
  const lifecycleActiveIndex = computed(() => rfqLifecycleActiveIndex(requestStatus.value))
  const isRfqCancelled = computed(() => requestStatus.value === 'cancelled')
  
  const currentSupplierAssignments = computed(() =>
    mergeSupplierAssignments(editBaseline.value.supplierAssignments, supplierTaxNosByItemId.value)
  )
  
  const hasPersonInChargeChanges = computed(() => {
    if (!isPersonInChargeEditable.value) return false
    return normalizePersonInChargeId(selectedPersonInChargeId.value)
      !== normalizePersonInChargeId(editBaseline.value.personInChargeUserId)
  })
  
  const hasExpiredDateChanges = computed(() => {
    if (!isExpiredDateEditable.value) return false
    return normalizeDateForApi(editForm.value.expired_date) !== editBaseline.value.expiredDate
  })
  
  const hasQuotationExpiredDateChanges = computed(() => {
    if (!isQuotationExpiredDateEditable.value) return false
    return normalizeDateForApi(quotationExpiredDateDraft.value) !== editBaseline.value.quotationExpiredDate
  })
  
  const hasSupplierAssignmentChanges = computed(() => {
    if (!canEditSuppliers.value) return false
    return !supplierAssignmentMapsEqual(
      editBaseline.value.supplierAssignments,
      currentSupplierAssignments.value
    )
  })
  
  const hasUnsavedEditableChanges = computed(() => {
    if (isQuotationWorkMode.value) {
      return hasQuotationExpiredDateChanges.value
        || hasQuotationItemProductChanges.value
        || hasQuotationItemDateChanges.value
    }
    return hasPersonInChargeChanges.value
      || hasExpiredDateChanges.value
      || hasSupplierAssignmentChanges.value
  })
  
  const showUpdateButton = computed(() => {
    if (isQuotationWorkMode.value) return false
    return canSaveRequest.value && hasUnsavedEditableChanges.value
  })
  
  const rfqReadyToSend = computed(() => {
    if (!canSendRfq.value) return false
    const { activeItemIds, supplierAssignments } = editBaseline.value
    if (activeItemIds.length === 0) return false
    return activeItemIds.every(itemId =>
      normalizeSupplierTaxNoList(supplierAssignments[itemId]).length > 0
    )
  })
  
  const canShowSendRfq = computed(() =>
    canSendRfq.value && rfqReadyToSend.value && !hasUnsavedEditableChanges.value
  )
  
  const showEditModalFooter = computed(() =>
    canCancelRfq.value
    || canCancelQuotation.value
    || canShowSendRfq.value
    || showUpdateButton.value
    || (canReturnQuotation.value && canSubmitMarkedReturns.value)
  )
  
  const rfqSummary = ref({
    products: 0,
    suppliers: 0,
    responded: 0,
    pending: 0,
    noQuote: 0,
    returned: 0
  })
  
  const sendingRfq = ref(false)
  const savingRequest = ref(false)
  const cancelRfqModalOpen = ref(false)
  const cancelRfqReason = ref('')
  const cancelRfqSubmitting = ref(false)
  const cancelQuotationModalOpen = ref(false)
  const cancelQuotationReason = ref('')
  const cancelQuotationSubmitting = ref(false)
  
  async function loadRfqSummary() {
    const id = editRequestId.value
    if (!id || !isRfqWorkMode.value) return
    try {
      const [itemsRes, quotRes] = await Promise.all([
        quotationApi.listQuotationRequestEditItems(id, { page: 1, per_page: 1 }),
        quotationApi.listAllQuotations({ page: 1, per_page: 1, quotation_request_id: id })
      ])
      rfqSummary.value.products = itemsRes.data?.pagination?.total ?? itemsRes.data?.items?.length ?? 0
      rfqSummary.value.suppliers = quotRes.data?.pagination?.total ?? quotRes.data?.items?.length ?? 0
      const quotList = await quotationApi.listAllQuotations({ page: 1, per_page: 200, quotation_request_id: id })
      let responded = 0
      let pending = 0
      let noQuote = 0
      let returned = 0
      for (const q of quotList.data?.items ?? []) {
        const qid = Number(q.id)
        if (!qid) continue
        const lines = await quotationApi.listQuotationItems(qid, { page: 1, per_page: 200 })
        for (const line of lines.data?.items ?? []) {
          const st = normalizeQuotationStatus(line.status)
          if (st === 'responded') responded++
          else if (st === 'no_quote') noQuote++
          else if (st === 'returned') returned++
          else if (st !== 'cancelled' && st !== 'completed') pending++
        }
      }
      rfqSummary.value = {
        products: rfqSummary.value.products,
        suppliers: rfqSummary.value.suppliers,
        responded,
        pending,
        noQuote,
        returned
      }
    } catch {

    }
  }
  
  async function sendRfqFromModal() {
    const id = editRequestId.value
    if (!id || sendingRfq.value || savingRequest.value || !canShowSendRfq.value) return
    sendingRfq.value = true
    try {
      const res = await quotationApi.sendQuotationRequest(id)
      toast.add({ title: res.message || t('quotation.sendQuotationRequestSuccess'), color: 'success', icon: 'i-lucide-send' })
      await openEditModal(id)
      editGridApi.value?.purgeInfiniteCache()
      handleRfqUpdated()
    } catch (err: unknown) {
      toast.add({
        title: getApiErrorDisplay(err),
        color: 'error',
        icon: 'i-lucide-circle-alert'
      })
    } finally {
      sendingRfq.value = false
    }
  }
  
  async function confirmCancelRfqFromModal() {
    const id = editRequestId.value
    const reason = cancelRfqReason.value.trim()
    if (!id || !reason || cancelRfqSubmitting.value) return
    cancelRfqSubmitting.value = true
    try {
      const res = await quotationApi.singleCancelQuotationRequest(id, reason) as { message?: string }
      toast.add({ title: res.message || t('quotation.cancelSuccess'), color: 'success', icon: 'i-lucide-circle-check' })
      cancelRfqModalOpen.value = false
      cancelRfqReason.value = ''
      await openEditModal(id)
      editGridApi.value?.purgeInfiniteCache()
      handleRfqUpdated()
    } catch (err: unknown) {
      toast.add({
        title: getApiErrorDisplay(err),
        color: 'error',
        icon: 'i-lucide-circle-alert'
      })
    } finally {
      cancelRfqSubmitting.value = false
    }
  }
  
  const canReturnQuotation = computed(() => false)

  const canCancelQuotation = computed(() => false)
  const markedReturnRowIds = ref(new Set<number>())
  const returnSubmitting = ref(false)
  const returnReasonInputRevision = ref(0)

  const hasMarkedReturnRows = computed(() => markedReturnRowIds.value.size > 0)

  function bumpReturnReasonInputRevision() {
    returnReasonInputRevision.value += 1
  }

  const canSubmitMarkedReturns = computed(() => {
    void returnReasonInputRevision.value
    const ids = markedReturnRowIds.value
    if (!canReturnQuotation.value || ids.size === 0) return false

    const api = quotationItemsGridApi.value
    if (!api || api.isDestroyed()) return false

    let complete = 0
    api.forEachNode((node) => {
      const row = node.data as QuotationItemForReply | undefined
      if (!row || !ids.has(Number(row.id))) return
      if (String(row.return_reason ?? '').trim()) complete += 1
    })
    return complete > 0 && complete === ids.size
  })

  function canReturnQuotationLine(row: QuotationItemForReply | undefined): boolean {
    if (!row || !canReturnQuotation.value) return false
    return quotationItemBuyerCanReturn(row.status)
  }

  function shouldShowQuotationItemRowActions(row: QuotationItemForReply | undefined): boolean {
    return canReturnQuotationLine(row)
  }

  function canEditReturnReason(data: QuotationItemForReply | undefined): boolean {
    if (!data || !canReturnQuotation.value) return false
    return markedReturnRowIds.value.has(Number(data.id))
  }

  type ItemsTextFieldKey =
    | 'return_reason'
    | 'no_quote_reason'
    | 'request_pakd_specifications'
    | 'request_pakd_remark'
    | 'specification'
    | 'invoice_item_name'
    | 'manufacturer'
    | 'remark'

  const returnReasonModalOpen = ref(false)
  const returnReasonModalField = ref<ItemsTextFieldKey | null>(null)
  const returnReasonModalRow = ref<QuotationItemForReply | null>(null)
  const returnReasonDraft = ref('')
  const returnReasonDraftBaseline = ref('')

  function itemsTextFieldTitle(field: ItemsTextFieldKey): string {
    switch (field) {
      case 'no_quote_reason':
      return t('quotation.columnNoQuoteReasonInternal')
      case 'return_reason':
    return t('quotation.columnReturnReason')
      case 'request_pakd_specifications':
        return colLabel('specifications')
      case 'request_pakd_remark':
      case 'remark':
        return colLabel('remark')
      case 'specification':
        return colLabel('specification')
      case 'invoice_item_name':
        return colLabel('invoice_item_name')
      case 'manufacturer':
        return colLabel('manufacturer')
      default:
        return colLabel(field)
    }
  }

  const returnReasonModalTitle = computed(() =>
    returnReasonModalField.value ? itemsTextFieldTitle(returnReasonModalField.value) : ''
  )

  const returnReasonModalEditable = computed(() =>
    returnReasonModalField.value === 'return_reason'
    && canEditReturnReason(returnReasonModalRow.value ?? undefined)
  )

  const returnReasonModalUseTextarea = computed(() =>
    returnReasonModalField.value === 'return_reason' && returnReasonModalEditable.value
  )

  const returnReasonModalShowSave = computed(() =>
    returnReasonModalUseTextarea.value
    && returnReasonDraft.value !== returnReasonDraftBaseline.value
  )

  function isReturnReasonClickable(row: QuotationItemForReply | undefined): boolean {
    if (!row) return false
    const text = String(row.return_reason ?? '').trim()
    if (canEditReturnReason(row)) return true
    return text !== ''
  }

  function isItemsTextFieldClickable(field: ItemsTextFieldKey, row?: QuotationItemForReply): boolean {
    if (field === 'specification' || field === 'remark') return false
    if (field === 'return_reason') return isReturnReasonClickable(row)
    return String(row?.[field] ?? '').trim() !== ''
  }

  function formatItemsTextCellValue(
    value: unknown,
    field: ItemsTextFieldKey,
    row?: QuotationItemForReply
  ): string {
    const text = String(value ?? '').trim()
    if (text) return formatQuotationViewTextCellValue(text)
    if (field === 'return_reason' && canEditReturnReason(row)) {
      return t('supplierPortal.textFieldClickToEdit')
    }
    return ''
  }

  function itemsTextFieldCellClass(field: ItemsTextFieldKey) {
    return (params: { data?: QuotationItemForReply, value?: unknown }) => {
      const classes = ['qr-return-reason-cell']
      if (isItemsTextFieldClickable(field, params.data)) {
        classes.push('qr-return-reason-cell--clickable')
      }
      if (String(params.value ?? '').trim()) {
        classes.push('qr-return-reason-cell--filled')
      } else if (field === 'return_reason' && canEditReturnReason(params.data)) {
        classes.push('qr-return-reason-cell--placeholder')
      }
      return classes
    }
  }

  function openItemsTextFieldModal(
    field: ItemsTextFieldKey,
    row: QuotationItemForReply,
    force = false
  ) {
    if (!force && !isItemsTextFieldClickable(field, row)) return
    returnReasonModalField.value = field
    returnReasonModalRow.value = row
    const initial = String(row[field] ?? '')
    returnReasonDraft.value = initial
    returnReasonDraftBaseline.value = initial
    returnReasonModalOpen.value = true
  }

  function openReturnReasonModal(row: QuotationItemForReply, force = false) {
    openItemsTextFieldModal('return_reason', row, force)
  }

  function closeReturnReasonModal() {
    returnReasonModalOpen.value = false
    onItemsTextModalClosed()
  }

  function onItemsTextModalClosed() {
    returnReasonModalField.value = null
    returnReasonModalRow.value = null
    returnReasonDraft.value = ''
    returnReasonDraftBaseline.value = ''
  }

  function saveReturnReasonModal() {
    const row = returnReasonModalRow.value
    if (
      !row
      || returnReasonModalField.value !== 'return_reason'
      || !returnReasonModalEditable.value
    ) {
      closeReturnReasonModal()
      return
    }

    const trimmed = returnReasonDraft.value.trim()
    row.return_reason = trimmed || ''
    bumpReturnReasonInputRevision()
    quotationItemsGridApi.value?.refreshCells({ force: true })
    closeReturnReasonModal()
  }

  function onQuotationItemsCellClicked(event: CellClickedEvent<QuotationItemForReply>) {
    const colId = String(event.colDef.colId ?? event.colDef.field ?? '')
    const row = event.data
    if (!row) return
    if (colId === 'cancel_reason') {
      openQuotationItemCancelReasonForIds([Number(row.id)])
      return
    }
    if (
      colId === 'return_reason'
      || colId === 'no_quote_reason'
      || colId === 'request_pakd_specifications'
      || colId === 'request_pakd_remark'
      || colId === 'invoice_item_name'
      || colId === 'manufacturer'
    ) {
      openItemsTextFieldModal(colId as ItemsTextFieldKey, row)
    }
  }

  function refreshQuotationItemActionsColumn() {
    const api = quotationItemsGridApi.value
    if (!api || api.isDestroyed()) return
    api.refreshCells({ columns: ['actions'], force: true })
  }

  function refreshEditItemsActionsColumn() {
    const api = editGridApi.value
    if (!api || api.isDestroyed()) return
    api.refreshCells({ columns: ['actions'], force: true })
  }

  function syncEditItemsGridContext() {
    const api = editGridApi.value
    if (!api || api.isDestroyed()) return
    api.setGridOption('context', mergeGridContextWithActions(
      editItemsGridContext.value,
      editItemsGridActions.value
    ))
    refreshEditItemsActionsColumn()
  }

  function markReturnForRow(row: QuotationItemForReply) {
    const next = new Set(markedReturnRowIds.value)
    next.add(Number(row.id))
    markedReturnRowIds.value = next
    if (!String(row.return_reason ?? '').trim()) {
      row.return_reason = ''
    }
    bumpReturnReasonInputRevision()
    quotationItemsGridApi.value?.refreshCells({ force: true })
    openReturnReasonModal(row, true)
  }

  function clearMarkedReturnRows() {
    markedReturnRowIds.value = new Set()
    bumpReturnReasonInputRevision()
  }

  const canCancelQuotationItemLine = computed(() => false)

  const markedQiCancelRowIds = ref(new Set<number>())
  const qiCancelLineSubmitting = ref(false)
  const qiCancelReasonInputRevision = ref(0)
  const qiCancelReasonModalOpen = ref(false)
  const qiCancelReasonModalTargetIds = ref<number[]>([])
  const qiCancelReasonModalRow = ref<QuotationItemForReply | null>(null)
  const qiCancelReasonDraft = ref('')

  function bumpQiCancelReasonInputRevision() {
    qiCancelReasonInputRevision.value += 1
  }

  function canCancelQuotationItemRow(row: QuotationItemForReply | undefined): boolean {
    if (!row || !canCancelQuotationItemLine.value) return false
    return quotationItemBuyerCanCancel(row.status)
  }

  function shouldShowQuotationItemCancelAction(row: QuotationItemForReply | undefined): boolean {
    return canCancelQuotationItemRow(row)
  }

  function resolveQuotationItemCancelReason(row: QuotationItemForReply | null | undefined): string {
    return String(row?.cancel_reason ?? '').trim()
  }

  function canEditQuotationItemCancelReason(data: QuotationItemForReply | undefined): boolean {
    if (!data) return false
    return markedQiCancelRowIds.value.has(Number(data.id))
  }

  const qiCancelReasonModalEditable = computed(() => qiCancelReasonModalTargetIds.value.length > 0)

  function isQuotationItemCancelReasonClickable(row: QuotationItemForReply | undefined): boolean {
    if (!row) return false
    if (canEditQuotationItemCancelReason(row)) return true
    return resolveQuotationItemCancelReason(row) !== ''
  }

  function formatQuotationItemCancelReasonCellValue(row?: QuotationItemForReply): string {
    const text = resolveQuotationItemCancelReason(row).trim()
    if (text) {
      return text.length > 48 ? `${text.slice(0, 48)}…` : text
    }
    if (canEditQuotationItemCancelReason(row)) {
      return t('supplierPortal.textFieldClickToEdit')
    }
    return ''
  }

  function quotationItemCancelReasonCellClass() {
    return (params: { data?: QuotationItemForReply }) => {
      const classes = ['qr-return-reason-cell']
      if (isQuotationItemCancelReasonClickable(params.data)) {
        classes.push('qr-return-reason-cell--clickable')
      }
      if (resolveQuotationItemCancelReason(params.data)) {
        classes.push('qr-return-reason-cell--filled')
      } else if (canEditQuotationItemCancelReason(params.data)) {
        classes.push('qr-return-reason-cell--placeholder')
      }
      return classes
    }
  }

  function collectQuotationItemRowsByIds(itemIds: number[]): Map<number, QuotationItemForReply> {
    const uniqueIds = Array.from(new Set(itemIds.filter(id => Number.isInteger(id) && id > 0)))
    const rowsById = new Map<number, QuotationItemForReply>()
    const api = quotationItemsGridApi.value
    if (!api || api.isDestroyed()) return rowsById
    api.forEachNode((node) => {
      const row = node.data as QuotationItemForReply | undefined
      const id = Number(row?.id ?? 0)
      if (row && uniqueIds.includes(id)) rowsById.set(id, row)
    })
    return rowsById
  }

  function openQuotationItemCancelReasonForIds(itemIds: number[], opts?: { force?: boolean }) {
    const uniqueIds = Array.from(new Set(itemIds.filter(id => Number.isInteger(id) && id > 0)))
    if (uniqueIds.length === 0) return

    const rowsById = collectQuotationItemRowsByIds(uniqueIds)

    if (uniqueIds.length === 1 && !opts?.force) {
      const row = rowsById.get(uniqueIds[0]!)
      if (!row) return
      if (canEditQuotationItemCancelReason(row)) {
        openQuotationItemCancelReasonForIds(uniqueIds, { force: true })
        return
      }
      const text = resolveQuotationItemCancelReason(row)
      if (!text) return
      qiCancelReasonModalTargetIds.value = []
      qiCancelReasonModalRow.value = row
      qiCancelReasonDraft.value = text
      qiCancelReasonModalOpen.value = true
      return
    }

    const next = new Set(markedQiCancelRowIds.value)
    for (const id of uniqueIds) next.add(id)
    markedQiCancelRowIds.value = next
    qiCancelReasonModalTargetIds.value = uniqueIds
    qiCancelReasonModalRow.value = rowsById.get(uniqueIds[0]!) ?? null
    qiCancelReasonDraft.value = ''
    qiCancelReasonModalOpen.value = true
    bumpQiCancelReasonInputRevision()
    quotationItemsGridApi.value?.refreshCells({ columns: ['cancel_reason', 'actions'], force: true })
    refreshQuotationItemActionsColumn()
  }

  function closeQuotationItemCancelReasonModal() {
    const targets = [...qiCancelReasonModalTargetIds.value]
    qiCancelReasonModalOpen.value = false
    qiCancelReasonModalRow.value = null
    qiCancelReasonDraft.value = ''
    qiCancelReasonModalTargetIds.value = []
    if (targets.length === 0) return

    const next = new Set(markedQiCancelRowIds.value)
    for (const id of targets) next.delete(id)
    markedQiCancelRowIds.value = next
    bumpQiCancelReasonInputRevision()
    quotationItemsGridApi.value?.refreshCells({ columns: ['cancel_reason', 'actions'], force: true })
    refreshQuotationItemActionsColumn()
  }

  async function saveQuotationItemCancelReasonModal() {
    const itemIds = qiCancelReasonModalTargetIds.value
    const reason = qiCancelReasonDraft.value.trim()
    if (itemIds.length === 0) {
      closeQuotationItemCancelReasonModal()
      return
    }
    if (!reason || qiCancelLineSubmitting.value) return

    const qid = focusQuotation.value?.id
    if (!qid) return

    qiCancelLineSubmitting.value = true
    try {
      const res = await quotationApi.cancelQuotationItems(qid, itemIds, reason)
      toast.add({
        title: res.message || t('quotation.cancelQuotationLineSuccess'),
        color: 'success',
        icon: 'i-lucide-circle-check'
      })
      markedQiCancelRowIds.value = new Set()
      qiCancelReasonModalOpen.value = false
      qiCancelReasonModalRow.value = null
      qiCancelReasonDraft.value = ''
      qiCancelReasonModalTargetIds.value = []
      bumpQiCancelReasonInputRevision()
      clearMarkedReturnRows()
      quotationItemsGridApi.value?.purgeInfiniteCache()
      await loadEditBaselineFromServer()
      void loadRfqSummary()
      handleRfqUpdated()
    } catch (err: unknown) {
      toast.add({
        title: getApiErrorDisplay(err),
        color: 'error',
        icon: 'i-lucide-circle-alert'
      })
    } finally {
      qiCancelLineSubmitting.value = false
    }
  }

  function markCancelQuotationItemForRow(row: QuotationItemForReply) {
    const id = Number(row.id)
    if (!Number.isInteger(id) || id < 1 || !canCancelQuotationItemRow(row)) return
    openQuotationItemCancelReasonForIds([id], { force: true })
  }

  function clearMarkedQuotationItemCancelRows() {
    markedQiCancelRowIds.value = new Set()
    bumpQiCancelReasonInputRevision()
    quotationItemsGridApi.value?.refreshCells({ columns: ['cancel_reason', 'actions'], force: true })
    refreshQuotationItemActionsColumn()
  }
  
  const cancelLineModalOpen = ref(false)
  const cancelLineReason = ref('')
  const cancelLineTarget = ref<QuotationRequestItemRow | null>(null)
  type EditTabValue = 'request_items' | 'evaluation'
  const isQuotationWorkMode = computed(() => true)
  const isRfqWorkMode = computed(() => false)
  const editTabs = computed<TabsItem[]>(() => {
    const fromQuotation = isQuotationWorkMode.value
    if (fromQuotation) {
      return [
        { label: t('quotation.tabQuotationItemsFocus'), value: 'evaluation', icon: rfqEditTabIcon('evaluation', { quotationWorkMode: true }) },
        { label: t('quotation.tabRequestItemsShort'), value: 'request_items', icon: rfqEditTabIcon('request_items', { quotationWorkMode: true }) }
      ]
    }
    return [
      { label: t('quotation.tabProductsAndSuppliers'), value: 'request_items', icon: rfqEditTabIcon('request_items') },
      { label: t('quotation.tabEvaluation'), value: 'evaluation', icon: rfqEditTabIcon('evaluation') }
    ]
  })
  
  const activeEditTab = ref<EditTabValue>('evaluation')
  
  const requestCodeDisplay = computed(() =>
    String(editForm.value.quotation_request_code ?? editForm.value.code ?? '').trim()
  )
  
  const tabContentRef = ref<HTMLElement | null>(null)
  let lastTabScrollTop = 0
  
  watch(activeEditTab, async (tab) => {
    const el = tabContentRef.value
    if (el) lastTabScrollTop = el.scrollTop
    await nextTick()
    if (el) el.scrollTop = lastTabScrollTop
    const rid = editRequestId.value
    if (tab === 'request_items') {
      syncEditItemsGridContext()
    }
    if (tab === 'evaluation' && rid && quotationsGridApi.value) {
      quotationsGridApi.value.setGridOption('datasource', createQuotationsDatasource(rid))
    }
  })
  
  const quotationsGridApi = shallowRef<GridApi | null>(null)
  const quotationsLoading = ref(false)
  const quotationsError = ref<string | null>(null)
  const selectedQuotation = ref<SupplierQuotationRow | null>(null)
  const focusQuotation = computed(() => selectedQuotation.value ?? null)
  const canEditQuotationItemProduct = computed(() => false)
  const itemPickerOpen = ref(false)
  const itemPickerSearch = ref('')
  const itemPickerRows = ref<ItemLookupItem[]>([])
  const itemPickerLoading = ref(false)
  const itemPickerEditingItemId = ref<number | null>(null)
  const itemPickerCurrentCode = ref('')
  const itemPickerPage = ref(1)
  const itemPickerLastPage = ref(1)
  const itemPickerPageSize = 50
  const itemPickerMountRef = ref<HTMLElement | null>(null)

  let itemPickerSearchTimer: ReturnType<typeof setTimeout> | null = null
  let itemPickerFetchSeq = 0
  let itemPickerScrollEl: HTMLElement | null = null

  function teardownItemPickerScroll() {
    if (itemPickerScrollEl) {
      itemPickerScrollEl.removeEventListener('scroll', onItemPickerViewportScroll)
      itemPickerScrollEl = null
    }
  }

  function canLoadMoreItemPicker() {
    return itemPickerOpen.value
      && !itemPickerLoading.value
      && itemPickerPage.value < itemPickerLastPage.value
  }

  function onItemPickerViewportScroll() {
    const el = itemPickerScrollEl
    if (!el || !canLoadMoreItemPicker()) return
    const nearBottom = el.scrollTop + el.clientHeight >= el.scrollHeight - 64
    if (nearBottom) void fetchItemsForPicker(itemPickerSearch.value.trim(), 'append')
  }

  function findItemPickerScrollEl() {
    const root = itemPickerMountRef.value
    if (!root) return null
    const listbox = root.querySelector('[role="listbox"]')
    if (listbox instanceof HTMLElement) {
      let el: HTMLElement | null = listbox
      while (el && el !== root) {
        if (isScrollable(el)) return el
        el = el.parentElement
      }
    }
    const candidates = Array.from(root.querySelectorAll<HTMLElement>('*'))
    return candidates.find(isScrollable) ?? null
  }

  async function setupItemPickerScroll() {
    teardownItemPickerScroll()
    await nextTick()
    await new Promise<void>((resolve) => {
      requestAnimationFrame(() => requestAnimationFrame(() => resolve()))
    })
    const scrollEl = findItemPickerScrollEl()
    if (!scrollEl || !itemPickerOpen.value) return
    itemPickerScrollEl = scrollEl
    itemPickerScrollEl.addEventListener('scroll', onItemPickerViewportScroll, { passive: true })
  }

  async function autoloadItemPickerUntilScrollableOrLastPage() {
    let guard = 0
    while (
      guard < 10
      && itemPickerOpen.value
      && !itemPickerLoading.value
      && itemPickerPage.value < itemPickerLastPage.value
    ) {
      await setupItemPickerScroll()
      const el = itemPickerScrollEl
      if (!el) return
      if (el.scrollHeight > el.clientHeight + 12) break
      guard++
      await fetchItemsForPicker(itemPickerSearch.value.trim(), 'append')
    }
    await setupItemPickerScroll()
  }

  async function fetchItemsForPicker(q: string, mode: 'reset' | 'append' = 'reset') {
    const seq = ++itemPickerFetchSeq
    itemPickerLoading.value = true
    try {
      const page = mode === 'append' ? itemPickerPage.value + 1 : 1
      const res = await lookupApi.getItems({ q: q || undefined, page, per_page: itemPickerPageSize })
      if (seq !== itemPickerFetchSeq) return

      const items = res.data?.items ?? []
      itemPickerLastPage.value = Math.max(1, Number(res.data?.pagination?.last_page ?? 1))

      if (mode === 'append') {
        const seen = new Set(itemPickerRows.value.map(r => r.code))
        const merged = [...itemPickerRows.value]
        for (const item of items) {
          if (seen.has(item.code)) continue
          seen.add(item.code)
          merged.push(item)
        }
        itemPickerRows.value = merged
        itemPickerPage.value = page
      } else {
        itemPickerRows.value = items
        itemPickerPage.value = 1
      }
    } finally {
      if (seq === itemPickerFetchSeq) {
        itemPickerLoading.value = false
        if (itemPickerOpen.value) {
          void nextTick().then(async () => {
            if (mode === 'reset') await autoloadItemPickerUntilScrollableOrLastPage()
            else await setupItemPickerScroll()
          })
        }
      }
    }
  }

  const itemPickerGroups = computed<CommandPaletteGroup[]>(() => {
    const q = itemPickerSearch.value.trim()
    return [{
      id: 'items',
      label: q ? t('quotation.itemPickerGroupSearch', { q }) : t('quotation.itemPickerGroup'),
      ignoreFilter: true,
      items: itemPickerRows.value.map(item => ({ label: item.code, value: item.code }))
    }]
  })

  function onItemPickerUpdateOpen(next: boolean) {
    itemPickerOpen.value = next
    if (!next) {
      itemPickerEditingItemId.value = null
      itemPickerCurrentCode.value = ''
      teardownItemPickerScroll()
      itemPickerSearch.value = ''
      itemPickerRows.value = []
      itemPickerPage.value = 1
      itemPickerLastPage.value = 1
    }
  }

  function applyItemPickerSelection(rawValue: unknown) {
    const code = String(rawValue ?? '').trim()
    const itemId = itemPickerEditingItemId.value
    const selected = itemPickerRows.value.find(item => item.code === code)
    onItemPickerUpdateOpen(false)
    if (!code || itemId == null || !selected) return

    const api = quotationItemsGridApi.value
    let row: QuotationItemForReply | undefined
    api?.forEachNode((node) => {
      if ((node.data as QuotationItemForReply | undefined)?.id === itemId) {
        row = node.data as QuotationItemForReply
      }
    })
    if (!row) return

    row.request_item_code = selected.code
    row.item_name = selected.name
    row.request_item_group_code = selected.item_group_code
    row.item_group_name = selected.item_group_name
    row.unit = selected.unit

    const nextPending = new Map(pendingQuotationItemProductChanges.value)
    nextPending.set(itemId, selected.code)
    pendingQuotationItemProductChanges.value = nextPending

    api?.refreshCells({
      columns: ['request_item_code', 'request_item_group_code', 'item_group_name', 'item_name', 'unit'],
      force: true
    })
  }

  watch(itemPickerSearch, (term) => {
    if (!itemPickerOpen.value) return
    if (itemPickerSearchTimer) clearTimeout(itemPickerSearchTimer)
    itemPickerSearchTimer = setTimeout(() => {
      void fetchItemsForPicker(term.trim(), 'reset')
    }, 300)
  })

  const quotationHeaderLookups = ref<QuotationHeaderLookups>({ ...EMPTY_QUOTATION_HEADER_LOOKUPS })
  let quotationHeaderLookupsLoaded = false

  async function ensureQuotationHeaderLookups() {
    if (quotationHeaderLookupsLoaded) return
    quotationHeaderLookupsLoaded = true
    try {
      quotationHeaderLookups.value = await fetchQuotationHeaderLookups(lookupApi)
    } catch {
      quotationHeaderLookups.value = { ...EMPTY_QUOTATION_HEADER_LOOKUPS }
    }
  }
  
  const focusCurrency = computed<CurrencyOption | null>(() => {
    const row = focusQuotation.value
    const code = String(row?.currency_code ?? '').trim().toUpperCase()
    if (!code) return null
    return {
      id: 0,
      name: String(row?.currency_name ?? ''),
      code,
      amount: row?.currency_rate ?? 1
    }
  })
  
  const focusQuotationRequestCode = computed(() =>
    String(
      focusQuotation.value?.quotation_request_code
      ?? editForm.value.quotation_request_code
      ?? editForm.value.code
      ?? ''
    ).trim() || ''
  )
  
  const focusSupplierLabel = computed(() => {
    const q = focusQuotation.value
    if (!q) return ''
    return String(q.supplier_name ?? '').trim() || ''
  })
  
  const focusCurrencyLabel = computed(() => {
    const q = focusQuotation.value
    if (!q?.currency_code) return ''
    const name = String(q.currency_name ?? q.currency_code ?? '').trim() || ''
    const amount = q.currency_rate
    if (amount == null || amount === '') return name
    return `${name} (${t('supplierPortal.currencyRateLabel')}: ${formatNumber(amount)})`
  })
  
  const focusQuoterLabel = computed(() => {
    const q = focusQuotation.value
    if (!q) return ''
    return String(q.responder_username ?? '').trim() || ''
  })
  
  const quotationItemsGridApi = shallowRef<GridApi | null>(null)
  const quotationItemsLoading = ref(false)
  const quotationItemsError = ref<string | null>(null)
  const pendingQuotationItemsBizDocId = ref<string | null>(null)

  function resolveSelectedQuotationBizDocId(): string | null {
    const bizDocId = String(selectedQuotation.value?.biz_doc_id_qr ?? '').trim()
    return bizDocId || null
  }

  function resetQuotationTabsState(options?: { preserveSelectedQuotation?: boolean }) {
    activeEditTab.value = isQuotationWorkMode.value ? 'evaluation' : 'request_items'
    quotationsError.value = null
    editEnabledQuotationItemIds.value = new Set()
    quotationItemProductSnapshots.value = new Map()
    pendingQuotationItemProductChanges.value = new Map()
    pendingQuotationItemDateChanges.value = new Map()
    if (!options?.preserveSelectedQuotation) {
    quotationItemsError.value = null
    selectedQuotation.value = null
    }
    quotationsGridApi.value = null
    quotationItemsGridApi.value = null
    if (!options?.preserveSelectedQuotation) {
      pendingQuotationItemsBizDocId.value = null
    } else {
      pendingQuotationItemsBizDocId.value = resolveSelectedQuotationBizDocId()
    }
    returnReasonModalOpen.value = false
    onItemsTextModalClosed()
    clearMarkedReturnRows()
    clearMarkedQuotationItemCancelRows()
    closeQuotationItemCancelReasonModal()
  }
  
  function applyWorkModeInitialState() {
    if (!isQuotationWorkMode.value) {
      return
    }
  
    activeEditTab.value = 'evaluation'
  
    if (!selectedQuotation.value && initialQuotationRow.value) {
      applyQuotationDetailRow(initialQuotationRow.value)
      return
    }

        syncQuotationExpiredBaseline()
    reloadQuotationItemsGrid()
  }
  
  function createQuotationsDatasource(requestId: number): IDatasource {
    return createServerSideDatasource<SupplierQuotationRow>(
      50,
      (payload: GridRequestPayload, request: IGetRowsParams) => {
        const filterModel = (request.filterModel ?? {}) as Record<string, unknown>
        return {
          ...payload,
          quotation_request_id: requestId,
          filters: Object.keys(filterModel).length > 0 ? filterModel : undefined
        }
      },
      (payload) => {
        quotationsError.value = null
        quotationsLoading.value = true
        return quotationApi.listAllQuotations(payload)
      },
      () => {
        quotationsLoading.value = false
      },
      (err) => {
        quotationsError.value = getApiErrorDisplay(err)
        quotationsLoading.value = false
      }
    )
  }
  
  function onQuotationsGridReady(params: GridReadyEvent) {
    quotationsGridApi.value = params.api
    if (editRequestId.value) {
      params.api.setGridOption('datasource', createQuotationsDatasource(editRequestId.value))
    }
  }
  
  function createQuotationItemsDatasource(bizDocId: string): IDatasource {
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
        quotationItemsError.value = null
        return quotationApi.listQuotationDocItems(bizDocId, payload)
      },
      undefined,
      (err) => {
        quotationItemsError.value = getApiErrorDisplay(err)
      }
    )
  }

  function bindQuotationItemsDatasource(bizDocId: string) {
    const api = quotationItemsGridApi.value
    if (!api) return false
    api.purgeInfiniteCache()
    api.setGridOption('datasource', createQuotationItemsDatasource(bizDocId))
    return true
  }
  
  function onQuotationItemsGridReady(params: GridReadyEvent) {
    quotationItemsGridApi.value = params.api
    params.api.addEventListener('cellClicked', onQuotationItemsCellClicked)
    const pendingBizDocId = pendingQuotationItemsBizDocId.value
    if (pendingBizDocId) {
      pendingQuotationItemsBizDocId.value = null
      bindQuotationItemsDatasource(pendingBizDocId)
      return
    }
    reloadQuotationItemsGrid()
  }
  
  function openQuotationItemsTab(row: SupplierQuotationRow) {
    applyQuotationDetailRow(row)
    activeEditTab.value = 'evaluation'
  }
  
  const quotationsColumnDefs = computed<ColDef<SupplierQuotationRow>[]>(() => [
    {
      field: 'quotation_code',
      headerName: colLabel('quotation_code'),
      headerTooltip: colLabel('quotation_code'),
      tooltipValueGetter: ({ value }) => String(value ?? '')
    },
    quotationStatusColDef<SupplierQuotationRow>('status', colLabel('status'), t),
    {
      field: 'expired_date',
      headerName: colLabel('expired_date'),
      headerTooltip: colLabel('expired_date'),
      valueFormatter: ({ value }) => formatDate(value),
      tooltipValueGetter: ({ value }) => formatDate(value)
    }
  ])
  
  const quotationsTabGridActions = computed<AgGridActionsConfig>(() => ({
    delete: { hide: true },
    edit: {
      show: row => editModalQuotationCanViewItems((row as SupplierQuotationRow).status),
      onClick: row => openQuotationItemsTab(row as SupplierQuotationRow)
    }
  }))
  
  const editEnabledQuotationItemIds = ref(new Set<number>())

  type QuotationItemProductSnapshot = {
    request_item_code: string | null | undefined
    item_name: string | null | undefined
    request_item_group_code: string | null | undefined
    item_group_name: string | null | undefined
    unit: string | null | undefined
    request_pakd_estimated_quotation_date: string | null | undefined
  }
  const quotationItemProductSnapshots = ref(new Map<number, QuotationItemProductSnapshot>())
  const pendingQuotationItemProductChanges = ref(new Map<number, string>())
  const pendingQuotationItemDateChanges = ref(new Map<number, string>())

  const hasQuotationItemProductChanges = computed(() => pendingQuotationItemProductChanges.value.size > 0)
  const hasQuotationItemDateChanges = computed(() => pendingQuotationItemDateChanges.value.size > 0)

  function enableQuotationItemProductEdit(row: QuotationItemForReply) {
    if (!row.id || editEnabledQuotationItemIds.value.has(row.id)) return
    const next = new Set(editEnabledQuotationItemIds.value)
    next.add(row.id)
    editEnabledQuotationItemIds.value = next

    const nextSnapshots = new Map(quotationItemProductSnapshots.value)
    nextSnapshots.set(row.id, {
      request_item_code: row.request_item_code,
      item_name: row.item_name,
      request_item_group_code: row.request_item_group_code,
      item_group_name: row.item_group_name,
      unit: row.unit,
      request_pakd_estimated_quotation_date: row.request_pakd_estimated_quotation_date
    })
    quotationItemProductSnapshots.value = nextSnapshots

    quotationItemsGridApi.value?.refreshCells({
      columns: ['request_item_code', 'request_pakd_estimated_quotation_date'],
      force: true
    })
  }

  function disableQuotationItemProductEdit(row: QuotationItemForReply) {
    if (!row.id || !editEnabledQuotationItemIds.value.has(row.id)) return

    const snapshot = quotationItemProductSnapshots.value.get(row.id)
    if (snapshot) {
      Object.assign(row, snapshot)
    }

    const nextEnabled = new Set(editEnabledQuotationItemIds.value)
    nextEnabled.delete(row.id)
    editEnabledQuotationItemIds.value = nextEnabled

    const nextSnapshots = new Map(quotationItemProductSnapshots.value)
    nextSnapshots.delete(row.id)
    quotationItemProductSnapshots.value = nextSnapshots

    if (pendingQuotationItemProductChanges.value.has(row.id)) {
      const nextPending = new Map(pendingQuotationItemProductChanges.value)
      nextPending.delete(row.id)
      pendingQuotationItemProductChanges.value = nextPending
    }
    if (pendingQuotationItemDateChanges.value.has(row.id)) {
      const nextPendingDates = new Map(pendingQuotationItemDateChanges.value)
      nextPendingDates.delete(row.id)
      pendingQuotationItemDateChanges.value = nextPendingDates
    }

    quotationItemsGridApi.value?.refreshCells({
      columns: [
        'request_item_code', 'request_item_group_code', 'item_group_name', 'item_name', 'unit',
        'request_pakd_estimated_quotation_date'
      ],
      force: true
    })
  }

  const quotationItemsGridActions = computed<AgGridActionsConfig>(() => {
    const extraActions: NonNullable<AgGridActionsConfig['extraActions']> = []
    if (canEditQuotationItemProduct.value) {
      extraActions.push({
        key: 'edit-product',
        icon: 'i-lucide-pencil',
        tooltip: t('quotation.editProductTooltip'),
        color: 'primary',
        show: row => !!(row as QuotationItemForReply).id && !editEnabledQuotationItemIds.value.has((row as QuotationItemForReply).id),
        onClick: row => enableQuotationItemProductEdit(row as QuotationItemForReply)
      })
      extraActions.push({
        key: 'cancel-edit-product',
        icon: 'i-lucide-x',
        tooltip: t('quotation.cancelEditProductTooltip'),
        color: 'warning',
        show: row => !!(row as QuotationItemForReply).id && editEnabledQuotationItemIds.value.has((row as QuotationItemForReply).id),
        onClick: row => disableQuotationItemProductEdit(row as QuotationItemForReply)
      })
    }
    if (canReturnQuotation.value) {
      extraActions.push({
            key: 'return-to-supplier',
            icon: 'i-lucide-undo-2',
            tooltip: t('quotation.returnRowTooltip'),
            show: row => shouldShowQuotationItemRowActions(row as QuotationItemForReply),
            onClick: row => markReturnForRow(row as QuotationItemForReply)
      })
    }
    if (canCancelQuotationItemLine.value) {
      extraActions.push({
        key: 'cancel-line',
        icon: 'i-lucide-ban',
        tooltip: t('quotation.cancelLineTooltip'),
        color: 'warning',
        message: t('quotation.cancelQuotationLineQuestion'),
        confirmLabel: t('quotation.cancelLineConfirm'),
        show: row => shouldShowQuotationItemCancelAction(row as QuotationItemForReply),
        onConfirm: row => markCancelQuotationItemForRow(row as QuotationItemForReply)
      })
    }

    const config: AgGridActionsConfig = {
      edit: { hide: true, size: 'lg' },
      delete: { hide: true },
      extraActions
    }
    if (!canEditQuotationItemProduct.value && !canReturnQuotation.value && !canCancelQuotationItemLine.value) {
      config.hide = true
    }
    return config
  })

  const quotationItemsColumnDefs = computed<ColDef<QuotationItemForReply>[]>(() => {
    void intlLocale.value
    const currency = focusCurrency.value
    const foreign = !isVndCurrency(currency)
    const displayCurrency = foreign ? (currency?.code ?? '') : 'VND'
    const amountLabel = (key: string) => t(`supplierPortal.${key}`, { currency: displayCurrency })

    const resolveLineSubtotal = (data: QuotationItemForReply | undefined): number | '' => {
      if (!data) return ''
      const foreignAmt = parseQuotationGridNumber(data.total_amount_foreign)
      if (foreign && foreignAmt > 0) return foreignAmt
      const stored = parseQuotationGridNumber(data.total_amount)
      if (!foreign && stored > 0) return stored
      const qty = parseQuotationGridNumber(data.moq)
      const before = parseQuotationGridNumber(data.unit_price_before_tax)
      return qty > 0 && before > 0 ? qty * before : ''
    }

    const resolveLineSubtotalVnd = (data: QuotationItemForReply | undefined): number | '' => {
      if (!data) return ''
      if (!foreign) return resolveLineSubtotal(data)
      const stored = parseQuotationGridNumber(data.total_amount)
      if (stored > 0) return stored
      const subtotal = resolveLineSubtotal(data)
      return subtotal === '' ? '' : quoteTotalInVnd(subtotal, currency)
    }

    const resolveTaxAmount = (data: QuotationItemForReply | undefined): number | '' => {
      if (!data) return ''
      const stored = parseQuotationGridNumber(data.tax_amount)
      return stored > 0 ? stored : ''
    }

    const resolveTaxAmountVnd = (data: QuotationItemForReply | undefined): number | '' => {
      if (!data) return ''
      if (!foreign) return resolveTaxAmount(data)
      const stored = parseQuotationGridNumber(data.tax_amount_vnd)
      if (stored > 0) return stored
      const tax = resolveTaxAmount(data)
      return tax === '' ? '' : quoteTotalInVnd(tax, currency)
    }

    const textCol = (
      field: keyof QuotationItemForReply,
      label?: string
    ): ColDef<QuotationItemForReply> => {
      const header = label ?? colLabel(field as string)
      return {
        field,
        headerName: header,
        headerTooltip: header,
        tooltipValueGetter: ({ value }) => String(value ?? ''),
        valueFormatter: ({ value }) => String(value ?? '').trim()
      }
    }

    const detailTextCol = (
      field: Extract<
        ItemsTextFieldKey,
        'request_pakd_specifications' | 'request_pakd_remark' | 'specification' | 'invoice_item_name' | 'remark'
      >,
      label?: string
    ): ColDef<QuotationItemForReply> => {
      const header = label ?? colLabel(field as string)
      return {
        field,
        headerName: header,
        headerTooltip: header,
        ...QUOTATION_GRID_NO_SERVER_OPS,
        cellClass: itemsTextFieldCellClass(field),
        valueFormatter: ({ value, data }) => formatItemsTextCellValue(value, field, data),
        tooltipValueGetter: ({ value }) => String(value ?? '')
      }
    }

    const numCol = (
      field: keyof QuotationItemForReply,
      label?: string
    ): ColDef<QuotationItemForReply> => {
      const header = label ?? colLabel(field as string)
      return {
        field,
        headerName: header,
        headerTooltip: header,
        valueFormatter: ({ value }) => formatNumber(value) || '',
        tooltipValueGetter: ({ value }) => formatNumber(value) || ''
      }
    }

    const columns: ColDef<QuotationItemForReply>[] = [
      textCol('request_project_code', colLabel('request_inquiry_code')),
      textCol('request_item_code', colLabel('item_code')),
      textCol('item_name'),
      {
        ...textCol('unit'),
        ...QUOTATION_GRID_NO_SERVER_OPS
      },
      {
        field: 'request_pakd_estimated_quotation_date',
        headerName: colLabel('estimated_quotation_date'),
        headerTooltip: colLabel('estimated_quotation_date'),
        ...QUOTATION_GRID_NO_SERVER_OPS,
        tooltipValueGetter: ({ value }) => formatDate(value as string | null | undefined) || '',
        valueFormatter: ({ value }) => formatDate(value as string | null | undefined) || ''
      },
      detailTextCol('invoice_item_name', colLabel('invoice_item_name')),
      detailTextCol('specification', colLabel('specification')),
      {
        ...numCol('moq', t('common.quantity')),
        ...QUOTATION_GRID_NO_SERVER_OPS
      },
      {
        ...numCol('unit_price_before_tax', amountLabel('columnUnitPrice')),
        ...QUOTATION_GRID_NO_SERVER_OPS
      },
      {
        colId: 'line_subtotal',
        headerName: amountLabel('columnLineAmount'),
        headerTooltip: amountLabel('columnLineAmount'),
        ...QUOTATION_GRID_NO_SERVER_OPS,
        valueGetter: ({ data }) => resolveLineSubtotal(data),
        valueFormatter: ({ value }) => formatNumber(value) || '',
        tooltipValueGetter: ({ value }) => formatNumber(value) || ''
      },
      ...(foreign
        ? [{
            colId: 'line_subtotal_vnd',
            headerName: t('supplierPortal.columnLineAmountVnd'),
            headerTooltip: t('supplierPortal.columnLineAmountVnd'),
            ...QUOTATION_GRID_NO_SERVER_OPS,
            valueGetter: ({ data }: { data?: QuotationItemForReply }) => resolveLineSubtotalVnd(data),
            valueFormatter: ({ value }: { value?: unknown }) => formatNumber(value as number | string) || '',
            tooltipValueGetter: ({ value }: { value?: unknown }) => formatNumber(value as number | string) || ''
          } as ColDef<QuotationItemForReply>]
        : []),
      {
        field: 'vat_rate',
        colId: 'vat_rate',
        headerName: t('supplierPortal.columnVatType'),
        headerTooltip: t('supplierPortal.columnVatType'),
        ...QUOTATION_GRID_NO_SERVER_OPS,
        valueFormatter: ({ data }) => formatQuotationVatType(data),
        // Several Bravo taxes share a rate, so the full name stays one hover away.
        tooltipValueGetter: ({ data }) => data?.tax_name || formatQuotationVatType(data)
      },
      {
        colId: 'tax_amount',
        headerName: amountLabel('columnTaxAmount'),
        headerTooltip: amountLabel('columnTaxAmount'),
        ...QUOTATION_GRID_NO_SERVER_OPS,
        valueGetter: ({ data }) => resolveTaxAmount(data),
        valueFormatter: ({ value }) => formatNumber(value) || '',
        tooltipValueGetter: ({ value }) => formatNumber(value) || ''
      },
      ...(foreign
        ? [{
            colId: 'tax_amount_vnd',
            headerName: t('supplierPortal.columnTaxAmountVnd'),
            headerTooltip: t('supplierPortal.columnTaxAmountVnd'),
            ...QUOTATION_GRID_NO_SERVER_OPS,
            valueGetter: ({ data }: { data?: QuotationItemForReply }) => resolveTaxAmountVnd(data),
            valueFormatter: ({ value }: { value?: unknown }) => formatNumber(value as number | string) || '',
            tooltipValueGetter: ({ value }: { value?: unknown }) => formatNumber(value as number | string) || ''
          } as ColDef<QuotationItemForReply>]
        : []),
      {
        field: 'quote_valid_until',
        headerName: colLabel('quote_valid_until'),
        headerTooltip: colLabel('quote_valid_until'),
        ...QUOTATION_GRID_NO_SERVER_OPS,
        valueFormatter: ({ value }) => formatDate(value as string | null | undefined) || '',
        tooltipValueGetter: ({ value }) => formatDate(value as string | null | undefined) || ''
      },
      detailTextCol('remark', colLabel('remark'))
    ]

    return columns
  })
  
  function normalizeSupplierTaxNoList(value: unknown): string[] {
    if (Array.isArray(value)) {
      return value
        .map((v) => {
          if (typeof v === 'string' || typeof v === 'number') return String(v).trim()
          if (v && typeof v === 'object') {
            const obj = v as Record<string, unknown>
            return String(obj.value ?? obj.id ?? obj.company_code ?? '').trim()
          }
          return ''
        })
        .filter(Boolean)
    }
    if (typeof value === 'string') {
      const trimmed = value.trim()
      if (!trimmed) return []
      if ((trimmed.startsWith('[') && trimmed.endsWith(']')) || (trimmed.startsWith('"') && trimmed.endsWith('"'))) {
        try {
          const decoded = JSON.parse(trimmed)
          if (Array.isArray(decoded)) {
            return decoded.map(v => String(v ?? '').trim()).filter(Boolean)
          }
          if (typeof decoded === 'string') {
            return decoded.split(',').map(v => v.trim()).filter(Boolean)
          }
        } catch {

        }
      }
      return trimmed.split(',').map(v => v.trim()).filter(Boolean)
    }
    return []
  }
  
  function formatSupplierTaxNos(value: unknown): string {
    const normalized = normalizeSupplierTaxNoList(value)
    if (normalized.length === 0) return ''
    return normalized
      .map(taxNo => supplierNameCache.value[taxNo] || '')
      .filter(Boolean)
      .join(', ')
  }
  
  async function ensureSupplierNames(taxNos: string[]) {
    const uniqueTaxNos = Array.from(new Set(taxNos.map(v => String(v ?? '').trim()).filter(Boolean)))
    const missingTaxNos = uniqueTaxNos.filter(taxNo => !supplierNameCache.value[taxNo] && !supplierNameLoadingMap.value[taxNo])
    if (missingTaxNos.length === 0) return
  
    for (const taxNo of missingTaxNos) supplierNameLoadingMap.value[taxNo] = true
    try {
      const responses = await Promise.allSettled(
        missingTaxNos.map(taxNo => lookupApi.getSupplierCompanies({ q: taxNo, page: 1, per_page: 50 }))
      )
      const nextCache = { ...supplierNameCache.value }
      responses.forEach((result, index) => {
        if (result.status !== 'fulfilled') return
        const taxNo = missingTaxNos[index]
        if (!taxNo) return
        const matched = matchSupplierCompanyLookupItem(result.value?.data?.items ?? [], taxNo)
        if (matched?.name) nextCache[taxNo] = matched.name
      })
      supplierNameCache.value = nextCache
    } finally {
      const nextLoading = { ...supplierNameLoadingMap.value }
      for (const taxNo of missingTaxNos) delete nextLoading[taxNo]
      supplierNameLoadingMap.value = nextLoading
    }
  }
  
  function teardownSupplierPickerScroll() {
    if (supplierPickerScrollEl) {
      supplierPickerScrollEl.removeEventListener('scroll', onSupplierPickerViewportScroll)
      supplierPickerScrollEl = null
    }
  }
  
  function canLoadMoreSupplierPicker() {
    return supplierPickerOpen.value
      && !supplierPickerLoading.value
      && supplierPickerPage.value < supplierPickerLastPage.value
  }
  
  function onSupplierPickerViewportScroll() {
    const el = supplierPickerScrollEl
    if (!el || !canLoadMoreSupplierPicker()) return
    const nearBottom = el.scrollTop + el.clientHeight >= el.scrollHeight - 64
    if (nearBottom) void fetchSuppliersForPicker(supplierPickerSearch.value.trim(), 'append')
  }
  
  function isScrollable(el: HTMLElement) {
    const style = getComputedStyle(el)
    return ['auto', 'scroll', 'overlay'].includes(style.overflowY)
      && el.scrollHeight > el.clientHeight + 2
  }
  
  function findSupplierPickerScrollEl() {
    const root = supplierPickerMountRef.value
    if (!root) return null
    const listbox = root.querySelector('[role="listbox"]')
    if (listbox instanceof HTMLElement) {
      let el: HTMLElement | null = listbox
      while (el && el !== root) {
        if (isScrollable(el)) return el
        el = el.parentElement
      }
    }
    const candidates = Array.from(root.querySelectorAll<HTMLElement>('*'))
    return candidates.find(isScrollable) ?? null
  }
  
  async function setupSupplierPickerScroll() {
    teardownSupplierPickerScroll()
    await nextTick()
    await new Promise<void>((resolve) => {
      requestAnimationFrame(() => requestAnimationFrame(() => resolve()))
    })
    const scrollEl = findSupplierPickerScrollEl()
    if (!scrollEl || !supplierPickerOpen.value) return
    supplierPickerScrollEl = scrollEl
    supplierPickerScrollEl.addEventListener('scroll', onSupplierPickerViewportScroll, { passive: true })
  }
  
  async function autoloadPickerUntilScrollableOrLastPage() {
    let guard = 0
    while (
      guard < 10
      && supplierPickerOpen.value
      && !supplierPickerLoading.value
      && supplierPickerPage.value < supplierPickerLastPage.value
    ) {
      await setupSupplierPickerScroll()
      const el = supplierPickerScrollEl
      if (!el) return
      if (el.scrollHeight > el.clientHeight + 12) break
      guard++
      await fetchSuppliersForPicker(supplierPickerSearch.value.trim(), 'append')
    }
    await setupSupplierPickerScroll()
  }
  
  async function fetchSuppliersForPicker(q: string, mode: 'reset' | 'append' = 'reset') {
    const seq = ++supplierPickerFetchSeq
    supplierPickerLoading.value = true
    try {
      const page = mode === 'append' ? supplierPickerPage.value + 1 : 1
      const res = await lookupApi.getSupplierCompanies({ q: q || undefined, page, per_page: supplierPickerPageSize })
      if (seq !== supplierPickerFetchSeq) return
  
      const items = res.data?.items ?? []
      supplierPickerLastPage.value = Math.max(1, Number(res.data?.pagination?.last_page ?? 1))
  
      const next = { ...supplierNameCache.value }
      for (const item of items) next[supplierCompanyPickerValue(item)] = item.name
      supplierNameCache.value = next
  
      if (mode === 'append') {
        const seen = new Set(supplierPickerRows.value.map(r => supplierCompanyPickerValue(r)))
        const merged = [...supplierPickerRows.value]
        for (const item of items) {
          const key = supplierCompanyPickerValue(item)
          if (seen.has(key)) continue
          seen.add(key)
          merged.push(item)
        }
        supplierPickerRows.value = merged
        supplierPickerPage.value = page
      } else {
        supplierPickerRows.value = items
        supplierPickerPage.value = 1
      }
    } finally {
      if (seq === supplierPickerFetchSeq) {
        supplierPickerLoading.value = false
        if (supplierPickerOpen.value) {
          void nextTick().then(async () => {
            if (mode === 'reset') await autoloadPickerUntilScrollableOrLastPage()
            else await setupSupplierPickerScroll()
          })
        }
      }
    }
  }
  
  const supplierPickerGroups = computed<CommandPaletteGroup[]>(() => {
    const rows = supplierPickerRows.value
    const seen = new Set(rows.map(r => supplierCompanyPickerValue(r)))
    const extras: SupplierCompanyLookupItem[] = []
    for (const taxNo of supplierPickerDraftTaxNos.value) {
      if (!seen.has(taxNo)) {
        extras.push({
          id: Number(taxNo) || 0,
          company_code: '',
          name: supplierNameCache.value[taxNo] || t('quotation.loading')
        })
      }
    }
    const merged = [...extras, ...rows]
    const q = supplierPickerSearch.value.trim()
    return [{
      id: 'suppliers',
      label: q ? t('quotation.supplierPaletteGroupSearch', { q }) : t('team.supplier'),
      ignoreFilter: true,
      items: merged.map(s => ({ label: s.name, value: supplierCompanyPickerValue(s) }))
    }]
  })
  
  function rememberLockedSuppliers(itemId: number, taxNos: string[]) {
    if (canRemoveSupplierAssignment.value) {
      return
    }
    if ((lockedSupplierTaxNosByItemId.value[itemId] ?? []).length === 0) {
      lockedSupplierTaxNosByItemId.value = {
        ...lockedSupplierTaxNosByItemId.value,
        [itemId]: [...taxNos]
      }
    }
  }
  
  function mergeSupplierPickerSelection(raw: unknown, itemId: number | null) {
    const picked = Array.isArray(raw) ? raw.map(x => String(x).trim()).filter(Boolean) : []
    if (itemId == null || canRemoveSupplierAssignment.value) {
      supplierPickerDraftTaxNos.value = picked
      return
    }
    const locked = lockedSupplierTaxNosByItemId.value[itemId] ?? []
    supplierPickerDraftTaxNos.value = [...new Set([...locked, ...picked])]
  }
  
  function openSupplierPickerForRow(row: QuotationRequestItemRow) {
    if (!canEditSuppliers.value) return
    const rawId = (row as any)?.id ?? (row as any)?.Id
    const itemId = Number(rawId)
    if (!Number.isInteger(itemId) || itemId <= 0) return
  
    supplierPickerEditingItemId.value = itemId
    const normalized = supplierTaxNosByItemId.value[itemId] ?? normalizeSupplierTaxNoList(row.arr_company_code)
    rememberLockedSuppliers(itemId, normalized)
    mergeSupplierPickerSelection(normalized, itemId)
    void ensureSupplierNames(normalized)
  
    supplierPickerSearch.value = ''
    supplierPickerPage.value = 1
    supplierPickerLastPage.value = 1
    supplierPickerRows.value = []
  
    supplierPickerOpen.value = true
    void fetchSuppliersForPicker('', 'reset')
  }
  
  function applySupplierPickerToRow() {
    const api = editGridApi.value
    const itemId = supplierPickerEditingItemId.value
    if (!api || itemId == null) return
    supplierTaxNosByItemId.value = {
      ...supplierTaxNosByItemId.value,
      [itemId]: [...supplierPickerDraftTaxNos.value]
    }
  
    let found: any = null
    api.forEachNode((node) => {
      const r = node.data as any
      const id = Number(r?.id ?? r?.Id ?? 0)
      if (id === itemId) found = node
    })
    found?.setDataValue('arr_company_code', [...supplierPickerDraftTaxNos.value])
  }
  
  function onSupplierPickerUpdateOpen(next: boolean) {
    supplierPickerOpen.value = next
    if (!next) {
      applySupplierPickerToRow()
      supplierPickerEditingItemId.value = null
      teardownSupplierPickerScroll()
      supplierPickerSearch.value = ''
      supplierPickerRows.value = []
      supplierPickerPage.value = 1
      supplierPickerLastPage.value = 1
    }
  }
  
  watch(supplierPickerSearch, (term) => {
    if (!supplierPickerOpen.value) return
    if (supplierPickerSearchTimer) clearTimeout(supplierPickerSearchTimer)
    supplierPickerSearchTimer = setTimeout(() => {
      void fetchSuppliersForPicker(term.trim(), 'reset')
    }, 300)
  })
  
  const QuotationItemSuppliersCellRenderer = defineComponent({
    props: {
      params: {
        type: Object,
        required: true
      }
    },
    setup(props: { params: Record<string, any> }) {
      const UInput = resolveComponent('UInput')
      const CommonModal = resolveComponent('CommonModal')
      const UCommandPalette = resolveComponent('UCommandPalette')
  
      const supplierModalOpen = ref(false)
      const paletteSearch = ref('')
      const supplierRows = ref<SupplierCompanyLookupItem[]>([])
      const paletteLoading = ref(false)
      const draftTaxNos = ref<string[]>([])
      const lockedTaxNos = ref<string[]>([])
      const palettePage = ref(1)
      const paletteLastPage = ref(1)
      const palettePageSize = 50
      const paletteMountRef = ref<HTMLElement | null>(null)
  
      let paletteSearchTimer: ReturnType<typeof setTimeout> | null = null
      let paletteFetchSeq = 0
      let paletteScrollEl: HTMLElement | null = null
  
      function teardownPaletteScroll() {
        if (paletteScrollEl) {
          paletteScrollEl.removeEventListener('scroll', onPaletteViewportScroll)
          paletteScrollEl = null
        }
      }
  
      function canLoadMoreSuppliers() {
        return supplierModalOpen.value
          && !paletteLoading.value
          && palettePage.value < paletteLastPage.value
      }
  
      function loadMoreSuppliers() {
        if (!canLoadMoreSuppliers()) return
        void fetchSuppliersForPalette(paletteSearch.value.trim(), 'append')
      }
  
      function onPaletteViewportScroll() {
        const el = paletteScrollEl
        if (!el || !canLoadMoreSuppliers()) return
  
        const nearBottom = el.scrollTop + el.clientHeight >= el.scrollHeight - 64
        if (nearBottom) loadMoreSuppliers()
      }
  
      function isScrollable(el: HTMLElement) {
        const style = getComputedStyle(el)
  
        return ['auto', 'scroll', 'overlay'].includes(style.overflowY)
          && el.scrollHeight > el.clientHeight + 2
      }
  
      function findPaletteScrollEl() {
        const root = paletteMountRef.value
        if (!root) return null
  
        const listbox = root.querySelector('[role="listbox"]')
  
        if (listbox instanceof HTMLElement) {
          let el: HTMLElement | null = listbox
  
          while (el && el !== root) {
            if (isScrollable(el)) return el
            el = el.parentElement
          }
        }
  
        const candidates = Array.from(root.querySelectorAll<HTMLElement>('*'))
        return candidates.find(isScrollable) ?? null
      }
  
      async function setupPaletteScroll() {
        teardownPaletteScroll()
  
        await nextTick()
  
        await new Promise<void>((resolve) => {
          requestAnimationFrame(() => {
            requestAnimationFrame(() => resolve())
          })
        })
  
        const scrollEl = findPaletteScrollEl()
  
        if (!scrollEl || !supplierModalOpen.value) return
  
        paletteScrollEl = scrollEl
        paletteScrollEl.addEventListener('scroll', onPaletteViewportScroll, { passive: true })
      }
  
      async function autoloadUntilScrollableOrLastPage() {
        let guard = 0
  
        while (
          guard < 10
          && supplierModalOpen.value
          && !paletteLoading.value
          && palettePage.value < paletteLastPage.value
        ) {
          await setupPaletteScroll()
  
          const el = paletteScrollEl
          if (!el) return
  
          if (el.scrollHeight > el.clientHeight + 12) break
  
          guard++
          await fetchSuppliersForPalette(paletteSearch.value.trim(), 'append')
        }
  
        await setupPaletteScroll()
      }
  
      const displayNamesText = computed(() => {
        const taxNos = normalizeSupplierTaxNoList(props.params?.value)
        return taxNos
          .map(taxNo => supplierNameCache.value[taxNo] || '')
          .filter(Boolean)
          .join(', ')
      })
  
      async function fetchSuppliersForPalette(q: string, mode: 'reset' | 'append' = 'reset') {
        const seq = ++paletteFetchSeq
        paletteLoading.value = true
  
        try {
          const page = mode === 'append' ? palettePage.value + 1 : 1
          const res = await lookupApi.getSupplierCompanies({
            q: q || undefined,
            page,
            per_page: palettePageSize
          })
  
          if (seq !== paletteFetchSeq) return
  
          const items = res.data?.items ?? []
          paletteLastPage.value = Math.max(1, Number(res.data?.pagination?.last_page ?? 1))
  
          const next = { ...supplierNameCache.value }
          for (const item of items) next[supplierCompanyPickerValue(item)] = item.name
          supplierNameCache.value = next
  
          if (mode === 'append') {
            const seen = new Set(supplierRows.value.map(r => supplierCompanyPickerValue(r)))
            const merged = [...supplierRows.value]
  
            for (const item of items) {
              const key = supplierCompanyPickerValue(item)
              if (seen.has(key)) continue
              seen.add(key)
              merged.push(item)
            }
  
            supplierRows.value = merged
            palettePage.value = page
          } else {
            supplierRows.value = items
            palettePage.value = 1
          }
        } finally {
          if (seq === paletteFetchSeq) {
            paletteLoading.value = false
  
            if (supplierModalOpen.value) {
              void nextTick().then(async () => {
                if (mode === 'reset') {
                  await autoloadUntilScrollableOrLastPage()
                } else {
                  await setupPaletteScroll()
                }
              })
            }
          }
        }
      }
  
      watch(paletteSearch, (term) => {
        if (!supplierModalOpen.value) return
  
        if (paletteSearchTimer) clearTimeout(paletteSearchTimer)
  
        paletteSearchTimer = setTimeout(() => {
          void fetchSuppliersForPalette(term.trim(), 'reset')
        }, 300)
      })
  
      const paletteGroups = computed<CommandPaletteGroup[]>(() => {
        const rows = supplierRows.value
        const seen = new Set(rows.map(r => supplierCompanyPickerValue(r)))
        const extras: SupplierCompanyLookupItem[] = []
  
        for (const taxNo of draftTaxNos.value) {
          if (!seen.has(taxNo)) {
            extras.push({
              id: Number(taxNo) || 0,
              company_code: '',
              name: supplierNameCache.value[taxNo] || t('quotation.loading')
            })
          }
        }
  
        const merged = [...extras, ...rows]
        const q = paletteSearch.value.trim()
  
        return [{
          id: 'suppliers',
          label: q ? t('quotation.supplierPaletteGroupSearch', { q }) : t('team.supplier'),
          ignoreFilter: true,
          items: merged.map(s => ({
            label: s.name,
            value: supplierCompanyPickerValue(s)
          }))
        }]
      })
  
      function onModalUpdateOpen(next: boolean) {
        if (next) {
          if (props.params?.context?.canEditSuppliers === false) {
            supplierModalOpen.value = false
            return
          }
  
          const wasOpen = supplierModalOpen.value
          supplierModalOpen.value = true
  
          if (!wasOpen) {
            const normalized = normalizeSupplierTaxNoList(props.params?.value)
            const canRemove = props.params?.context?.canRemoveSupplierAssignment === true
            lockedTaxNos.value = canRemove ? [] : [...normalized]
            draftTaxNos.value = [...normalized]
            void ensureSupplierNames(normalized)
  
            paletteSearch.value = ''
            palettePage.value = 1
            paletteLastPage.value = 1
  
            void fetchSuppliersForPalette('', 'reset')
          }
  
          return
        }
  
        const wasOpen = supplierModalOpen.value
        supplierModalOpen.value = false
  
        if (wasOpen) {
          teardownPaletteScroll()
  
          if (paletteSearchTimer) {
            clearTimeout(paletteSearchTimer)
            paletteSearchTimer = null
          }
  
          palettePage.value = 1
          paletteLastPage.value = 1
          props.params?.node?.setDataValue('arr_company_code', [...draftTaxNos.value])
          paletteSearch.value = ''
        }
      }
  
      watch(
        () => props.params?.value,
        (value) => {
          void ensureSupplierNames(normalizeSupplierTaxNoList(value))
        },
        { immediate: true }
      )
  
      return () =>
        h('div', {
          class: 'w-full',
          onClick: (e: MouseEvent) => e.stopPropagation(),
          onMousedown: (e: MouseEvent) => e.stopPropagation()
        }, [
          h(CommonModal as any, {
            'open': supplierModalOpen.value,
            'onUpdate:open': onModalUpdateOpen,
            'showClose': false,
            'dismissible': true,
            'size': 'md'
          }, {
            default: () =>
              h(UInput as any, {
                readonly: true,
                modelValue: displayNamesText.value,
                placeholder: t('common.selectSupplier'),
                disabled: props.params?.context?.canEditSuppliers === false,
                color: 'neutral',
                variant: 'subtle',
                class: 'w-full cursor-pointer'
              }),
            body: () =>
              h('div', {
                ref: (el: unknown) => {
                  paletteMountRef.value = (el as HTMLElement) ?? null
                },
                class: 'supplier-picker-shell'
              }, [
                h(UCommandPalette as any, {
                  'multiple': true,
                  'valueKey': 'value',
                  'labelKey': 'label',
                  'modelValue': draftTaxNos.value,
                  'onUpdate:modelValue': (v: unknown) => {
                    const picked = Array.isArray(v) ? v.map(x => String(x)) : []
                    const canRemove = props.params?.context?.canRemoveSupplierAssignment === true
                    draftTaxNos.value = canRemove
                      ? picked
                      : [...new Set([...lockedTaxNos.value, ...picked])]
                  },
                  'searchTerm': paletteSearch.value,
                  'onUpdate:searchTerm': (st: string) => {
                    paletteSearch.value = String(st ?? '')
                  },
                  'groups': paletteGroups.value,
                  'close': false,
                  'autofocus': true,
                  'placeholder': t('quotation.searchSupplierPlaceholder'),
                  'loading': paletteLoading.value,
                  'fuse': { resultLimit: 500 },
                  'class': 'h-80',
                  'ui': {
                    itemLabel: 'truncate space-x-1 text-default',
                    itemLabelBase: 'font-medium text-default'
                  }
                })
              ])
          })
        ])
    }
  })

  function stepTwoTextCell(value: unknown): string {
    return String(value ?? '').trim()
  }
  
  const editItemColumnDefs = computed<ColDef<QuotationRequestItemRow>[]>(() => {
    void intlLocale.value
    return [
      {
        field: 'project_code',
        headerName: t('quotation.fieldPakdNo'),
        headerTooltip: t('quotation.fieldPakdNo'),
        tooltipValueGetter: ({ value }) => String(value ?? '')
      },
      {
        field: 'specifications',
        headerName: t('quotation.fieldPakdSpecification'),
        headerTooltip: t('quotation.fieldPakdSpecification'),
        tooltipValueGetter: ({ value }) => String(value ?? ''),
        valueFormatter: ({ value }) => formatQuotationViewTextCellValue(value) || stepTwoTextCell(value)
      },
      {
        field: 'item_code',
        headerName: colLabel('item_code'),
        headerTooltip: colLabel('item_code'),
        tooltipValueGetter: ({ value }) => String(value ?? '')
      },
      {
        field: 'item_name',
        headerName: colLabel('item_name'),
        headerTooltip: colLabel('item_name'),
        tooltipValueGetter: ({ value }) => String(value ?? '')
      },
      {
        field: 'unit',
        headerName: colLabel('unit'),
        headerTooltip: colLabel('unit'),
        tooltipValueGetter: ({ value }) => String(value ?? '')
      },
      {
        field: 'quantity',
        headerName: t('quotation.fieldPakdQuantity'),
        headerTooltip: t('quotation.fieldPakdQuantity'),
        valueFormatter: ({ value }) => formatNumber(value) || '',
        tooltipValueGetter: ({ value }) => formatNumber(value) || ''
      },
      {
        field: 'original_amount',
        headerName: t('quotation.fieldPakdTotalAmount'),
        headerTooltip: t('quotation.fieldPakdTotalAmount'),
        valueFormatter: ({ value }) => formatNumber(value) || '',
        tooltipValueGetter: ({ value }) => formatNumber(value) || ''
      },
      {
        field: 'estimated_quotation_date',
        headerName: t('quotation.fieldPakdEstimatedQuotationDate'),
        headerTooltip: t('quotation.fieldPakdEstimatedQuotationDate'),
        valueFormatter: ({ value }) => formatDate(value as string | null | undefined) || '',
        tooltipValueGetter: ({ value }) => formatDate(value as string | null | undefined) || ''
      },
      {
        field: 'estimated_time_delivery',
        headerName: colLabel('estimated_time_delivery'),
        headerTooltip: colLabel('estimated_time_delivery'),
        valueFormatter: ({ value }) => formatDate(value as string | null | undefined) || '',
        tooltipValueGetter: ({ value }) => formatDate(value as string | null | undefined) || ''
      },
      {
        field: 'project_name',
        headerName: colLabel('project_name'),
        headerTooltip: colLabel('project_name'),
        tooltipValueGetter: ({ value }) => String(value ?? '')
      },
      {
        field: 'current_quantity',
        headerName: colLabel('current_quantity'),
        headerTooltip: colLabel('current_quantity'),
        valueFormatter: ({ value }) => formatNumber(value) || '',
        tooltipValueGetter: ({ value }) => formatNumber(value) || ''
      },
      {
        field: 'remark',
        headerName: colLabel('remark'),
        headerTooltip: colLabel('remark'),
        tooltipValueGetter: ({ value }) => String(value ?? '')
      },
      quotationStatusColDef<QuotationRequestItemRow>('status', colLabel('status'), t),
      {
        colId: 'cancel_reason',
        headerName: colLabel('cancel_reason'),
        headerTooltip: colLabel('cancel_reason'),
        ...QUOTATION_GRID_NO_SERVER_OPS,
        valueFormatter: ({ data }) => resolveEditItemCancelReason(data),
        tooltipValueGetter: ({ data }) => resolveEditItemCancelReason(data)
      },
      {
        field: 'created_at',
        headerName: colLabel('created_at'),
        headerTooltip: colLabel('created_at'),
        valueFormatter: ({ value }) => formatDateTime(value),
        tooltipValueGetter: ({ value }) => formatDateTime(value)
      },
      {
        field: 'updated_at',
        headerName: colLabel('updated_at'),
        headerTooltip: colLabel('updated_at'),
        valueFormatter: ({ value }) => formatDateTime(value),
        tooltipValueGetter: ({ value }) => formatDateTime(value)
      }
    ]
  })
  
  function resolveEditItemCancelReason(row: QuotationRequestItemRow | null | undefined): string {
    return String(row?.cancel_reason ?? '').trim()
  }
  
  type EditItemDetailField = { key: string, label: string, value: string, mono?: boolean, emphasis?: boolean, wide?: boolean }

  const EDIT_ITEM_FIELD_ICONS: Record<string, string> = {
    project_code: 'i-lucide-file-text',
    item_group_code: 'i-lucide-layers',
    item_group_name: 'i-lucide-folder-tree',
    unit: 'i-lucide-ruler',
    quantity: 'i-lucide-boxes',
    original_amount: 'i-lucide-circle-dollar-sign',
    created_at: 'i-lucide-clock-plus',
    updated_at: 'i-lucide-history',
    arr_company_code: 'i-lucide-building-2',
    specification: 'i-lucide-clipboard-list',
    moq: 'i-lucide-package-minus',
    unit_price_before_tax: 'i-lucide-tag',
    tax_rate: 'i-lucide-percent',
    tax_amount: 'i-lucide-receipt',
    unit_price_after_tax: 'i-lucide-tags',
    total_amount: 'i-lucide-wallet',
    total_amount_vnd: 'i-lucide-banknote',
    lead_time_days: 'i-lucide-truck',
    quote_valid_until: 'i-lucide-calendar-check',
    remark: 'i-lucide-message-square',
    no_quote_reason: 'i-lucide-circle-off',
    return_reason: 'i-lucide-undo-2'
  }

  function quotationItemDetailFieldIcon(key: string): string {
    return EDIT_ITEM_FIELD_ICONS[key] ?? rfqHeaderFieldIcon(key)
  }

  function statusField(status: unknown, label?: unknown): string {
    const normalized = normalizeQuotationStatus(status)
    if (!normalized) return '—'
    return resolveQuotationStatusDisplayLabel(normalized, label, t)
  }

  function strField(value: unknown): string {
    const s = String(value ?? '').trim()
    return s || '—'
  }

  function numField(value: unknown): string {
    if (value == null || value === '') return '—'
    return formatNumber(value as number | string)
  }

  function vatRateField(row: { vat_rate?: unknown, tax_code?: unknown, tax_name?: unknown }): string {
    const formatted = formatQuotationVatRateDisplay(row.vat_rate, {
      taxCode: row.tax_code,
      taxName: row.tax_name
    })
    return formatted || '—'
  }

  function buildEditItemDetailFields(row: QuotationRequestItemRow): EditItemDetailField[] {
    return [
      { key: 'item_group_code', label: colLabel('item_group_code'), value: strField(row.item_group_code), mono: true },
      { key: 'unit', label: colLabel('unit'), value: strField(row.unit) },
      { key: 'item_group_name', label: colLabel('item_group_name'), value: strField(row.item_group_name), emphasis: true, wide: true },
      { key: 'quantity', label: colLabel('quantity'), value: formatNumber(row.quantity) || '—' },
      { key: 'original_amount', label: colLabel('original_amount'), value: formatNumber(row.original_amount) || '—' },
      { key: 'created_at', label: colLabel('created_at'), value: formatDateTime(row.created_at) },
      { key: 'updated_at', label: colLabel('updated_at'), value: formatDateTime(row.updated_at) }
    ]
  }

  function editItemDocSubtitle(row: QuotationRequestItemRow): string {
    const code = strField(row.item_code)
    return code === '—' ? '' : code
  }

  function editItemStatusLabel(row: QuotationRequestItemRow): string {
    return formatQuotationStatus(row.status, t)
  }

  function editItemDetailFieldIcon(key: string): string {
    return EDIT_ITEM_FIELD_ICONS[key] ?? rfqHeaderFieldIcon(key)
  }

  function buildRequestItemDetailFields(row: QuotationItemForReply): EditItemDetailField[] {
    return [
      { key: 'project_code', label: t('quotation.fieldPakdNo'), value: strField(row.request_project_code), mono: true },
      { key: 'item_group_code', label: colLabel('item_group_code'), value: strField(row.request_item_group_code), mono: true },
      { key: 'unit', label: colLabel('unit'), value: strField(row.unit) },
      { key: 'item_group_name', label: colLabel('item_group_name'), value: strField(row.item_group_name), emphasis: true, wide: true },
      { key: 'quantity', label: colLabel('quantity'), value: numField(row.request_quantity) },
      { key: 'original_amount', label: colLabel('original_amount'), value: numField(row.request_original_amount) }
    ]
  }

  function buildSupplierQuoteDetailFieldRows(row: QuotationItemForReply): EditItemDetailField[][] {
    const currency = focusCurrency.value
    const foreign = !isVndCurrency(currency)
    const totalHeader = foreign
      ? t('supplierPortal.totalAmountForeign', { currency: currency?.code ?? '' })
      : colLabel('total_amount')

    const rows: EditItemDetailField[][] = [
      [{ key: 'invoice_item_name', label: colLabel('invoice_item_name'), value: strField(row.invoice_item_name), wide: true }],
      [{ key: 'specification', label: colLabel('specification'), value: strField(row.specification), wide: true }],
      [{ key: 'manufacturer', label: colLabel('manufacturer'), value: strField(row.manufacturer), wide: true }],
      [
        { key: 'moq', label: colLabel('moq'), value: numField(row.moq) },
        { key: 'unit_price_before_tax', label: colLabel('unit_price_before_tax'), value: numField(row.unit_price_before_tax) }
      ],
      [
        { key: 'tax_rate', label: colLabel('tax_rate'), value: vatRateField(row) },
        { key: 'tax_amount', label: colLabel('tax_amount'), value: numField(row.tax_amount) }
      ],
      [
        { key: 'unit_price_after_tax', label: colLabel('unit_price_after_tax'), value: numField(row.unit_price_after_tax) },
        { key: 'lead_time_days', label: colLabel('lead_time_days'), value: strField(row.lead_time_days) },
        { key: 'quote_valid_until', label: colLabel('quote_valid_until'), value: formatDate(row.quote_valid_until) || '—' }
      ],
      [
        { key: 'origin', label: colLabel('origin'), value: strField(normalizeOriginDisplayText(row.origin_name) || normalizeOriginDisplayText(row.origin)) }
      ]
    ]

    if (foreign && row.total_amount != null && row.total_amount !== '') {
      rows.push([
        {
          key: 'total_amount',
          label: totalHeader,
          value: numField(row.total_amount),
          emphasis: true
        },
        {
          key: 'total_amount_vnd',
          label: t('supplierPortal.totalAmountVnd'),
          value: numField(quoteTotalInVnd(row.total_amount, currency)),
          emphasis: true
        }
      ])
    } else {
      rows.push([{
        key: 'total_amount',
        label: totalHeader,
        value: numField(row.total_amount),
        emphasis: true,
        wide: true
      }])
    }

    rows.push([{ key: 'remark', label: colLabel('remark'), value: strField(row.remark), wide: true }])

    return rows
  }

  function quotationItemDocSubtitle(row: QuotationItemForReply): string {
    const code = strField(row.request_item_code)
    return code === '—' ? '' : code
  }

  function quotationItemStatusLabel(row: QuotationItemForReply): string {
    return statusField(row.status)
  }

  function buildSupplierQuoteDetailFields(row: QuotationItemForReply): EditItemDetailField[] {
    return buildSupplierQuoteDetailFieldRows(row).flat()
  }
  const expiredDateValueModel = computed({
    get: () => parseDateToCalendar(editForm.value.expired_date) as never,
    set: (value: never) => {
      if (value == null) {
        editForm.value.expired_date = ''
        return
      }
      const cal = value as AnyCalendarDate
      if (cal.year < 1000) return
      editForm.value.expired_date = calendarDateToIso(cal)
    }
  })
  
  const quotationExpiredDateValueModel = computed({
    get: () => parseDateToCalendar(quotationExpiredDateDraft.value) as never,
    set: (value: never) => {
      if (value == null) {
        quotationExpiredDateDraft.value = ''
        return
      }
      const cal = value as AnyCalendarDate
      if (cal.year < 1000) return
      quotationExpiredDateDraft.value = calendarDateToIso(cal)
    }
  })
  
  function syncQuotationExpiredBaseline() {
    const expired = normalizeDateForApi(focusQuotation.value?.expired_date ?? '')
    quotationExpiredDateDraft.value = expired
    editBaseline.value = {
      ...editBaseline.value,
      quotationExpiredDate: expired
    }
  }
  
  let editModalLoadSeq = 0
  
  watch(
    () => [editModalOpen.value, editRequestId.value] as const,
    ([isOpen, requestId]) => {
      if (!isOpen) {
        editModalLoadSeq += 1
        return
      }
      if (requestId == null || requestId <= 0) return
      const seq = ++editModalLoadSeq
      const isStale = () => seq !== editModalLoadSeq || !editModalOpen.value
      void (async () => {
        await openEditModal(requestId)
        if (isStale()) return
        applyWorkModeInitialState()
      })()
    }
  )

  watch(editLoading, (loading) => {
    if (!loading && editModalOpen.value && selectedQuotation.value?.id) {
      void nextTick(() => reloadQuotationItemsGrid())
    }
  })
  
  watch(() => editForm.value.expired_date, () => {
    delete editFieldErrors.value.expired_date
  })
  
  watch(quotationExpiredDateDraft, () => {
    delete editFieldErrors.value.quotation_expired_date
  })
  
  watch(selectedPersonInChargeId, () => {
    delete editFieldErrors.value.person_in_charge_user_id
  })
  
  const quotationExpiredMinDate = computed((): CalendarDate | undefined => {
    const iso = normalizeDateForApi(editForm.value.request_date)
    const m = iso.match(/^(\d{4})-(\d{2})-(\d{2})$/)
    if (!m) return undefined
    return new CalendarDate(Number(m[1]), Number(m[2]), Number(m[3]))
  })
  
  function mapApiFieldErrorToForm(name: string): string {
    if (name === 'expired_date' && isQuotationWorkMode.value) {
      return 'quotation_expired_date'
    }
    return name
  }
  
  function applyFieldErrors(errors: Array<{ name: string, message: string }>) {
    const next: Record<string, string> = {}
    for (const item of errors) {
      next[mapApiFieldErrorToForm(item.name)] = item.message
    }
    editFieldErrors.value = next
  }
  
  function normalizeFieldValue(value: unknown): string {
    if (value == null) return ''
    return String(value)
  }
  
  function normalizeDateForApi(value: unknown): string {
    const calendarValue = parseDateToCalendar(value)
    return calendarDateToIso(calendarValue)
  }
  
  function normalizePersonInChargeId(value: unknown): number | undefined {
    if (typeof value === 'number' && Number.isInteger(value) && value > 0) return value
    if (typeof value === 'string') {
      const parsed = Number(value)
      if (Number.isInteger(parsed) && parsed > 0) return parsed
      return undefined
    }
    if (value && typeof value === 'object' && 'id' in value) {
      const nested = Number((value as { id?: unknown }).id)
      if (Number.isInteger(nested) && nested > 0) return nested
    }
    return undefined
  }
  
  type QuotationItemPayload = { quotation_request_item_id: number }
  type QuotationPayload = {
    company_code: string
    items: QuotationItemPayload[]
  }
  
  function buildQuotationPayloadsFromAssignments(
    assignments: Record<number, string[]>
  ): QuotationPayload[] {
    const supplierItemMap = new Map<string, number[]>()
  
    for (const [itemIdStr, taxNos] of Object.entries(assignments)) {
      const itemId = Number(itemIdStr)
      if (!Number.isInteger(itemId) || itemId <= 0) continue
      for (const taxNo of normalizeSupplierTaxNoList(taxNos)) {
        if (!supplierItemMap.has(taxNo)) supplierItemMap.set(taxNo, [])
        supplierItemMap.get(taxNo)!.push(itemId)
      }
    }
  
    const quotations: QuotationPayload[] = []
    for (const [taxNo, itemIds] of supplierItemMap.entries()) {
      quotations.push({
        company_code: taxNo,
        items: [...new Set(itemIds)].map(id => ({ quotation_request_item_id: id }))
      })
    }
    return quotations
  }
  
  async function resolveAllItemSupplierAssignments(): Promise<Record<number, string[]>> {
    const requestId = editRequestId.value
    const merged: Record<number, string[]> = {}
  
    if (requestId) {
      const perPage = 200
      let page = 1
      let total = Number.POSITIVE_INFINITY
  
      while ((page - 1) * perPage < total) {
        const res = await quotationApi.listQuotationRequestEditItems(requestId, {
          page,
          per_page: perPage,
          sort: 'id',
          order: 'asc'
        })
        total = Number(res.data?.pagination?.total ?? 0)
        for (const item of res.data?.items ?? []) {
          const id = Number(item.id)
          if (!Number.isInteger(id) || id <= 0) continue
          merged[id] = normalizeSupplierTaxNoList(item.arr_company_code)
        }
        if ((res.data?.items ?? []).length === 0) break
        page++
      }
    }
  
    for (const [itemIdStr, taxNos] of Object.entries(supplierTaxNosByItemId.value)) {
      const id = Number(itemIdStr)
      if (Number.isInteger(id) && id > 0) {
        merged[id] = [...taxNos]
      }
    }
  
    return merged
  }
  
  async function collectQuotationPayloadsAsync(): Promise<QuotationPayload[]> {
    if (!canEditSuppliers.value) return []
    const assignments = await resolveAllItemSupplierAssignments()
    return buildQuotationPayloadsFromAssignments(assignments)
  }
  
  async function buildUpdatePayloadAsync(): Promise<Record<string, unknown> | null> {
    if (!editRequestId.value) return null
    const payload: Record<string, unknown> = { id: editRequestId.value }
  
    for (const [key, value] of Object.entries(editForm.value)) {
      if (hiddenEditFields.has(key) || readonlyEditFields.has(key)) continue
      if (key === 'expired_date') {
        if (isExpiredDateEditable.value) {
          payload[key] = normalizeDateForApi(value)
        }
        continue
      }
      payload[key] = normalizeFieldValue(value)
    }
  
    if (canSaveRequest.value) {
      if (isPersonInChargeEditable.value) {
        const currentPersonId = normalizePersonInChargeId(selectedPersonInChargeId.value)
        payload.person_in_charge_user_id = currentPersonId ?? null
      }
      if (canEditSuppliers.value) {
        payload.quotations = await collectQuotationPayloadsAsync()
      }
    }
    return payload
  }
  
  async function loadEditBaselineFromServer() {
    const personInChargeUserId = normalizePersonInChargeId(
      selectedPersonInChargeId.value ?? editForm.value.person_in_charge_user_id
    )
    const expiredDate = normalizeDateForApi(editForm.value.expired_date)
    const supplierAssignments = await resolveAllItemSupplierAssignments()
    const activeItemIds: number[] = []
    const requestId = editRequestId.value
  
    if (requestId) {
      const perPage = 200
      let page = 1
      let total = Number.POSITIVE_INFINITY
  
      while ((page - 1) * perPage < total) {
        const res = await quotationApi.listQuotationRequestEditItems(requestId, {
          page,
          per_page: perPage,
          sort: 'id',
          order: 'asc'
        })
        total = Number(res.data?.pagination?.total ?? 0)
        for (const item of res.data?.items ?? []) {
          const itemId = Number(item.id)
          if (!Number.isInteger(itemId) || itemId <= 0) continue
          if (normalizeQuotationStatus(item.status) === 'cancelled') continue
          activeItemIds.push(itemId)
        }
        if ((res.data?.items ?? []).length === 0) break
        page++
      }
    }
  
    editBaseline.value = {
      personInChargeUserId,
      expiredDate,
      quotationExpiredDate: normalizeDateForApi(focusQuotation.value?.expired_date ?? ''),
      supplierAssignments,
      activeItemIds
    }
  }
  
  async function loadEditEmployeeOptions() {
    if (editEmployeeOptions.value.length > 0) return
    editEmployeeLoading.value = true
    try {
      const res = await lookupApi.getInternalUsers()
      editEmployeeOptions.value = Array.isArray(res?.data) ? res.data : []
    } finally {
      editEmployeeLoading.value = false
    }
  }
  
  function onModalClosed() {
    if (editModalOpen.value) return
    editModalLoadSeq += 1
    resetEditModalState()
  }
  
  function resetEditModalState() {
    editLoading.value = false
    editError.value = null
    editForm.value = {}
    editFieldErrors.value = {}
    selectedPersonInChargeId.value = undefined
    editGridApi.value = null
    deletingItems.value = false
    editItemsLoading.value = false
    supplierTaxNosByItemId.value = {}
    lockedSupplierTaxNosByItemId.value = {}
    editBaseline.value = {
      personInChargeUserId: undefined,
      expiredDate: '',
      quotationExpiredDate: '',
      supplierAssignments: {},
      activeItemIds: []
    }
    quotationExpiredDateDraft.value = ''
    resetQuotationTabsState()
  }
  
  async function openEditModal(id: number) {
    editLoading.value = true
    editError.value = null
    editFieldErrors.value = {}
    resetQuotationTabsState({ preserveSelectedQuotation: isQuotationWorkMode.value })
  
    try {
      const res = await quotationApi.getQuotationRequestForEdit(id)
      const qr = res.data?.quotation_request ?? {}
      editForm.value = Object.fromEntries(
        Object.entries(qr).map(([k, v]) => {
          if (k === 'expired_date') return [k, normalizeDateForApi(v)]
          return [k, normalizeFieldValue(v)]
        })
      )
      selectedPersonInChargeId.value = Number(editForm.value.person_in_charge_user_id || 0) || undefined
      supplierTaxNosByItemId.value = {}
      lockedSupplierTaxNosByItemId.value = {}
      await loadEditEmployeeOptions()
      await loadEditBaselineFromServer()
      if (isRfqWorkMode.value) {
        void loadRfqSummary()
      }
    } catch (err: unknown) {
      editError.value = getApiErrorDisplay(err)
    } finally {
      editLoading.value = false
      await nextTick()
      syncEditItemsGridContext()
    }
  }
  
  function createEditItemsDatasource(requestId: number): IDatasource {
    return createServerSideDatasource<QuotationRequestItemRow>(
      50,
      (payload: GridRequestPayload, request: IGetRowsParams) => {
        const filterModel = (request.filterModel ?? {}) as Record<string, unknown>
        return {
          ...payload,
          filters: Object.keys(filterModel).length > 0 ? filterModel : undefined
        }
      },
      async (payload) => {
        editItemsLoading.value = true
        return quotationApi.listQuotationRequestEditItems(requestId, payload)
      },
      () => {
        editItemsLoading.value = false
      },
      (err: unknown) => {
        editItemsLoading.value = false
        editError.value = getApiErrorDisplay(err)
      }
    )
  }
  
  function onEditGridReady(params: GridReadyEvent) {
    editGridApi.value = params.api
    if (editRequestId.value) {
      params.api.setGridOption('datasource', createEditItemsDatasource(editRequestId.value))
    }
    void nextTick(() => syncEditItemsGridContext())
  }

  function refreshRequestItemsDrawerGrid() {
    void nextTick(() => {
      const requestId = editRequestId.value
      if (!requestId || !editGridApi.value || editGridApi.value.isDestroyed()) return
      editGridApi.value.purgeInfiniteCache()
      editGridApi.value.setGridOption('datasource', createEditItemsDatasource(requestId))
    })
  }
  
  async function deleteSingleEditRow(row: QuotationRequestItemRow) {
    const id = Number(row.id)
    if (!Number.isInteger(id) || deletingItems.value) return
    deletingItems.value = true
  
    try {
      const res = await quotationApi.deleteQuotationRequestItem(id)
      editGridApi.value?.purgeInfiniteCache()
      toast.add({
        title: res.message || t('quotation.deleteSuccess'),
        color: 'success',
        icon: 'i-lucide-circle-check'
      })
      await loadEditBaselineFromServer()
      handleRfqUpdated()
    } catch (err: unknown) {
      toast.add({
        title: getApiErrorDisplay(err),
        color: 'error',
        icon: 'i-lucide-circle-alert'
      })
    } finally {
      deletingItems.value = false
    }
  }
  
  function openCancelLineModal(row: QuotationRequestItemRow) {
    cancelLineTarget.value = row
    cancelLineReason.value = ''
    cancelLineModalOpen.value = true
  }
  
  async function confirmCancelLine() {
    const row = cancelLineTarget.value
    const id = Number(row?.id)
    const reason = cancelLineReason.value.trim()
    if (!Number.isInteger(id) || !reason || deletingItems.value) return
  
    deletingItems.value = true
    try {
      const res = await quotationApi.cancelQuotationRequestItem(id, reason)
      editGridApi.value?.purgeInfiniteCache()
      toast.add({
        title: res.message || t('quotation.cancelLineSuccess'),
        color: 'success',
        icon: 'i-lucide-circle-check'
      })
      await loadEditBaselineFromServer()
      handleRfqUpdated()
    } catch (err: unknown) {
      toast.add({
        title: getApiErrorDisplay(err),
        color: 'error',
        icon: 'i-lucide-circle-alert'
      })
    } finally {
      deletingItems.value = false
      cancelLineModalOpen.value = false
      cancelLineTarget.value = null
    }
  }
  
  type ReturnedQuotationItem = { id: number, return_reason: string }

  function applyReturnedItemsToGrid(returnedItems: ReturnedQuotationItem[]) {
    const returnedIds = new Set(returnedItems.map(item => item.id))
    const reasonById = new Map(returnedItems.map(item => [item.id, item.return_reason]))

    quotationItemsGridApi.value?.forEachNode((node) => {
      const row = node.data as QuotationItemForReply | undefined
      if (!row || !returnedIds.has(Number(row.id))) return
      row.status = 'returned'
      row.return_reason = reasonById.get(Number(row.id)) ?? row.return_reason
    })
  }

  function syncQuotationStatusAfterReturn(qid: number) {
    if (selectedQuotation.value?.id === qid) {
      selectedQuotation.value = {
        ...selectedQuotation.value,
        status: 'returned'
      }
    }
    if (initialQuotationRow.value?.id === qid) {
      initialQuotationRow.value = {
        ...initialQuotationRow.value,
        status: 'returned'
      }
    }
  }

  function reloadQuotationItemsGrid() {
    const bizDocId = resolveSelectedQuotationBizDocId()
    if (!bizDocId) return
    if (!quotationItemsGridApi.value) {
      pendingQuotationItemsBizDocId.value = bizDocId
      return
    }
    pendingQuotationItemsBizDocId.value = null
    bindQuotationItemsDatasource(bizDocId)
  }

  function onQuotationReturned(returnedItems: ReturnedQuotationItem[] = []) {
    const qid = resolveSelectedQuotationId()
    if (qid) {
      syncQuotationStatusAfterReturn(qid)
    }
    if (returnedItems.length > 0) {
      applyReturnedItemsToGrid(returnedItems)
    }
    clearMarkedReturnRows()
    quotationsGridApi.value?.purgeInfiniteCache()
    reloadQuotationItemsGrid()
    void nextTick(() => {
    refreshQuotationItemActionsColumn()
    })
    handleRfqUpdated()
  }
  
  function onQuotationCancelled() {
    clearMarkedReturnRows()
    quotationsGridApi.value?.purgeInfiniteCache()
    quotationItemsGridApi.value?.purgeInfiniteCache()
    void loadRfqSummary()
    refreshQuotationItemActionsColumn()
    handleRfqUpdated()
  }
  
  async function confirmCancelQuotationFromModal() {
    const qid = focusQuotation.value?.id
    const reason = cancelQuotationReason.value.trim()
    if (!qid || !reason || cancelQuotationSubmitting.value) return
    cancelQuotationSubmitting.value = true
    try {
      const res = await quotationApi.cancelQuotation(qid, reason)
      toast.add({
        title: res.message || t('quotation.cancelQuotationSuccess'),
        color: 'success',
        icon: 'i-lucide-circle-check'
      })
      cancelQuotationModalOpen.value = false
      cancelQuotationReason.value = ''
      if (selectedQuotation.value?.id === qid) {
        selectedQuotation.value = {
          ...selectedQuotation.value,
          status: 'cancelled',
          cancel_reason: reason
        }
      }
      onQuotationCancelled()
    } catch (err: unknown) {
      toast.add({
        title: getApiErrorDisplay(err),
        color: 'error',
        icon: 'i-lucide-circle-alert'
      })
    } finally {
      cancelQuotationSubmitting.value = false
    }
  }
  
  async function submitMarkedReturns() {
    const qid = selectedQuotation.value?.id
    if (!qid || returnSubmitting.value || markedReturnRowIds.value.size === 0) return
  
    const items: Array<{ id: number, return_reason: string }> = []
    quotationItemsGridApi.value?.forEachNode((node) => {
      const row = node.data as QuotationItemForReply | undefined
      if (!row || !markedReturnRowIds.value.has(Number(row.id))) return
      const reason = String(row.return_reason ?? '').trim()
      if (!reason) return
      items.push({ id: Number(row.id), return_reason: reason })
    })
  
    if (items.length !== markedReturnRowIds.value.size) {
      toast.add({
        title: t('quotation.returnReasonRequiredRow'),
        color: 'warning',
        icon: 'i-lucide-circle-alert'
      })
      return
    }
  
    returnSubmitting.value = true
    try {
      const res = await quotationApi.returnQuotation(qid, { items })
      toast.add({
        title: res.message || t('quotation.returnSuccess'),
        color: 'success',
        icon: 'i-lucide-circle-check'
      })
      onQuotationReturned(items)
    } catch (err: unknown) {
      toast.add({
        title: getApiErrorDisplay(err),
        color: 'error',
        icon: 'i-lucide-circle-alert'
      })
    } finally {
      returnSubmitting.value = false
    }
  }
  
  watch(selectedQuotation, () => {
    clearMarkedReturnRows()
    clearMarkedQuotationItemCancelRows()
  })

  watch(
    focusQuotation,
    (quotation) => {
      if (quotation) {
        void ensureQuotationHeaderLookups()
      }
    },
    { immediate: true }
  )

  watch(intlLocale, () => {
    quotationHeaderLookupsLoaded = false
    if (focusQuotation.value) {
      void ensureQuotationHeaderLookups()
    }
  })
  
  const editItemsGridActions = computed<AgGridActionsConfig>(() => {
    if (isQuotationWorkMode.value) {
      return {
        hide: true,
        edit: { hide: true },
        delete: { hide: true }
      }
    }
  
    const isDraft = normalizeQuotationStatus(requestStatus.value) === 'draft'
    return {
      hide: !showItemsActionsColumn.value,
      edit: {
        icon: 'i-lucide-plus',
        tooltip: t('quotation.addSupplierTooltip'),
        color: 'secondary',
        show: row => rfqItemCanAssignSupplier(requestStatus.value)
          && normalizeQuotationStatus((row as QuotationRequestItemRow).status) !== 'cancelled',
        onClick: row => openSupplierPickerForRow(row as QuotationRequestItemRow)
      },
      delete: isDraft
        ? {
            icon: 'i-lucide-trash-2',
            tooltip: t('quotation.rowDeleteTooltip'),
            message: t('quotation.rowDeleteQuestion'),
            show: row => rfqItemCanDelete(
              requestStatus.value,
              (row as QuotationRequestItemRow).status
            ),
            onConfirm: (row) => { void deleteSingleEditRow(row as QuotationRequestItemRow) }
          }
        : {
            icon: 'i-lucide-ban',
            tooltip: t('quotation.cancelLineTooltip'),
            color: 'warning',
            message: t('quotation.cancelLineQuestion'),
            show: row => rfqItemCanCancelLine(
              requestStatus.value,
              (row as QuotationRequestItemRow).status,
              rfqExpiredDate.value
            ),
            onConfirm: row => openCancelLineModal(row as QuotationRequestItemRow)
          }
    }
  })
  
  const editItemsGridContext = computed(() => ({
    canEditSuppliers: canEditSuppliers.value,
    canRemoveSupplierAssignment: canRemoveSupplierAssignment.value,
    rfqStatus: requestStatus.value
  }))
  
  watch(
    [requestStatus, canEditSuppliers, canRemoveSupplierAssignment, showItemsActionsColumn, editItemsGridActions],
    () => {
      syncEditItemsGridContext()
    },
    { deep: true }
  )
  
  const selectedPersonInChargeLabel = computed(() => {
    const selected = editEmployeeOptions.value.find(opt => Number(opt.id) === Number(selectedPersonInChargeId.value))
    return selected?.label || selected?.name || editForm.value.person_in_charge_username || ''
  })
  
  async function updateQuotationRequestInfo() {
    if (savingRequest.value || sendingRfq.value || !showUpdateButton.value) return
    savingRequest.value = true
    editFieldErrors.value = {}
  
    try {
      if (
        isQuotationWorkMode.value
        && (hasQuotationExpiredDateChanges.value || hasQuotationItemProductChanges.value || hasQuotationItemDateChanges.value)
      ) {
        const qid = focusQuotation.value?.id
        if (!qid) return
  
        if (hasQuotationItemProductChanges.value || hasQuotationItemDateChanges.value) {
          const itemIds = new Set([
            ...pendingQuotationItemProductChanges.value.keys(),
            ...pendingQuotationItemDateChanges.value.keys()
          ])

          for (const itemId of itemIds) {
            const payload: { item_code?: string, estimated_quotation_date?: string } = {}
            const itemCode = pendingQuotationItemProductChanges.value.get(itemId)
            if (itemCode !== undefined) payload.item_code = itemCode
            const estimatedQuotationDate = pendingQuotationItemDateChanges.value.get(itemId)
            if (estimatedQuotationDate !== undefined) payload.estimated_quotation_date = estimatedQuotationDate
            await quotationApi.updateQuotationItem(qid, itemId, payload)
          }

          const nextPending = new Map(pendingQuotationItemProductChanges.value)
          const nextPendingDates = new Map(pendingQuotationItemDateChanges.value)
          const nextEnabled = new Set(editEnabledQuotationItemIds.value)
          const nextSnapshots = new Map(quotationItemProductSnapshots.value)
          for (const itemId of itemIds) {
            nextPending.delete(itemId)
            nextPendingDates.delete(itemId)
            nextEnabled.delete(itemId)
            nextSnapshots.delete(itemId)
          }
          pendingQuotationItemProductChanges.value = nextPending
          pendingQuotationItemDateChanges.value = nextPendingDates
          editEnabledQuotationItemIds.value = nextEnabled
          quotationItemProductSnapshots.value = nextSnapshots
          quotationItemsGridApi.value?.refreshCells({ force: true })
        }

        if (hasQuotationExpiredDateChanges.value) {
        const expiredDate = normalizeDateForApi(quotationExpiredDateDraft.value)
        const res = await quotationApi.extendQuotation(qid, expiredDate)
        toast.add({
          title: res.message || t('quotation.updateSuccess'),
          color: 'success',
          icon: 'i-lucide-circle-check'
        })
  
        const nextExpired = expiredDate
        if (selectedQuotation.value?.id === qid) {
          selectedQuotation.value = { ...selectedQuotation.value, expired_date: nextExpired }
        }
        if (initialQuotationRow.value?.id === qid) {
          initialQuotationRow.value = { ...initialQuotationRow.value, expired_date: nextExpired }
        }
        syncQuotationExpiredBaseline()
        } else {
          toast.add({
            title: t('quotation.updateSuccess'),
            color: 'success',
            icon: 'i-lucide-circle-check'
          })
        }

        handleRfqUpdated()
        return
      }
  
      const payload = await buildUpdatePayloadAsync()
      if (!payload) return
  
      const res = await quotationApi.updateQuotationRequest(payload)
      toast.add({
        title: res.message || t('quotation.updateSuccess'),
        color: 'success',
        icon: 'i-lucide-circle-check'
      })
      const id = editRequestId.value
      if (id) {
        await openEditModal(id)
        editGridApi.value?.purgeInfiniteCache()
      }
      handleRfqUpdated()
    } catch (err: unknown) {
      const fieldErrors = getApiFieldErrors(err)
      if (fieldErrors.length > 0) {
        applyFieldErrors(fieldErrors)
        toast.add({
          title: getApiErrorDisplay(err),
          color: 'error',
          icon: 'i-lucide-circle-alert'
        })
        return
      }
      toast.add({
        title: getApiErrorDisplay(err),
        color: 'error',
        icon: 'i-lucide-circle-alert'
      })
    } finally {
      savingRequest.value = false
    }
  }

  type RfqHeaderFieldFormat = 'text' | 'date' | 'datetime'

  type RfqHeaderAccent = {
    icon: string
    iconBox: string
    card: string
    value?: string
  }

  const RFQ_HEADER_FIELD_ICONS: Record<string, string> = {
    code: 'i-lucide-hash',
    request_date: 'i-lucide-calendar-days',
    expired_date: 'i-lucide-calendar-clock',
    person_in_charge_username: 'i-lucide-user-cog',
    created_by_username: 'i-lucide-user-round',
    created_at: 'i-lucide-clock-plus',
    updated_at: 'i-lucide-history',
    cancel_reason: 'i-lucide-message-square-x',
    quotation_code: 'i-lucide-file-text',
    quote_date: 'i-lucide-calendar-check',
    company_name: 'i-lucide-building-2',
    currency_code: 'i-lucide-banknote',
    responder_username: 'i-lucide-user-check',
    ...QUOTATION_HEADER_FIELD_ICONS
  }

  const RFQ_HEADER_INFO_ACCENT: Record<string, RfqHeaderAccent> = {
    item_group_code: { icon: 'qr-accent-icon--sky', iconBox: 'qr-accent-icon-box--sky', card: 'qr-accent-card--sky' },
    item_group_name: { icon: 'qr-accent-icon--violet', iconBox: 'qr-accent-icon-box--violet', card: 'qr-accent-card--violet' },
    unit: { icon: 'qr-accent-icon--amber', iconBox: 'qr-accent-icon-box--amber', card: 'qr-accent-card--amber' },
    quantity: { icon: 'qr-accent-icon--sky', iconBox: 'qr-accent-icon-box--sky', card: 'qr-accent-card--amount-sky' },
    original_amount: { icon: 'qr-accent-icon--emerald', iconBox: 'qr-accent-icon-box--emerald', card: 'qr-accent-card--amount-emerald' },
    specification: { icon: 'qr-accent-icon--violet', iconBox: 'qr-accent-icon-box--violet', card: 'qr-accent-card--violet' },
    moq: { icon: 'qr-accent-icon--sky', iconBox: 'qr-accent-icon-box--sky', card: 'qr-accent-card--sky' },
    unit_price_before_tax: { icon: 'qr-accent-icon--amber', iconBox: 'qr-accent-icon-box--amber', card: 'qr-accent-card--amber' },
    tax_rate: { icon: 'qr-accent-icon--violet', iconBox: 'qr-accent-icon-box--violet', card: 'qr-accent-card--violet' },
    tax_amount: { icon: 'qr-accent-icon--amber', iconBox: 'qr-accent-icon-box--amber', card: 'qr-accent-card--amber' },
    unit_price_after_tax: { icon: 'qr-accent-icon--emerald', iconBox: 'qr-accent-icon-box--emerald', card: 'qr-accent-card--emerald' },
    total_amount: { icon: 'qr-accent-icon--primary', iconBox: 'qr-accent-icon-box--primary', card: 'qr-accent-card--primary' },
    total_amount_vnd: { icon: 'qr-accent-icon--sky', iconBox: 'qr-accent-icon-box--sky', card: 'qr-accent-card--amount-sky' },
    lead_time_days: { icon: 'qr-accent-icon--sky', iconBox: 'qr-accent-icon-box--sky', card: 'qr-accent-card--sky' },
    remark: { icon: 'qr-accent-icon--violet', iconBox: 'qr-accent-icon-box--violet', card: 'qr-accent-card--violet' },
    code: { icon: 'qr-accent-icon--sky', iconBox: 'qr-accent-icon-box--sky', card: 'qr-accent-card--sky' },
    request_date: { icon: 'qr-accent-icon--violet', iconBox: 'qr-accent-icon-box--violet', card: 'qr-accent-card--violet' },
    expired_date: { icon: 'qr-accent-icon--amber', iconBox: 'qr-accent-icon-box--amber', card: 'qr-accent-card--amber' },
    person_in_charge_username: { icon: 'qr-accent-icon--emerald', iconBox: 'qr-accent-icon-box--emerald', card: 'qr-accent-card--emerald' },
    created_by_username: { icon: 'qr-accent-icon--primary', iconBox: 'qr-accent-icon-box--primary', card: 'qr-accent-card--primary' },
    created_at: { icon: 'qr-accent-icon--sky', iconBox: 'qr-accent-icon-box--sky', card: 'qr-accent-card--sky' },
    updated_at: { icon: 'qr-accent-icon--violet', iconBox: 'qr-accent-icon-box--violet', card: 'qr-accent-card--violet' },
    cancel_reason: { icon: 'qr-accent-icon--rose', iconBox: 'qr-accent-icon-box--rose', card: 'qr-accent-card--rose' },
    quotation_code: { icon: 'qr-accent-icon--sky', iconBox: 'qr-accent-icon-box--sky', card: 'qr-accent-card--sky' },
    quote_date: { icon: 'qr-accent-icon--violet', iconBox: 'qr-accent-icon-box--violet', card: 'qr-accent-card--violet' },
    company_name: { icon: 'qr-accent-icon--emerald', iconBox: 'qr-accent-icon-box--emerald', card: 'qr-accent-card--emerald' },
    currency_code: { icon: 'qr-accent-icon--amber', iconBox: 'qr-accent-icon-box--amber', card: 'qr-accent-card--amber' },
    responder_username: { icon: 'qr-accent-icon--primary', iconBox: 'qr-accent-icon-box--primary', card: 'qr-accent-card--primary' },
    ...QUOTATION_HEADER_INFO_ACCENT
  }

  const DEFAULT_RFQ_HEADER_ACCENT: RfqHeaderAccent = {
    icon: 'qr-accent-icon--default',
    iconBox: 'qr-accent-icon-box--default',
    card: 'qr-accent-card--default'
  }

  type RfqHeaderFieldDef = {
    key: string
    format?: RfqHeaderFieldFormat
    mono?: boolean
    emphasis?: boolean
    editable?: 'expired_date' | 'person_in_charge'
    wide?: boolean
    cancelOnly?: boolean
  }

  const rfqHeaderInfoFields: RfqHeaderFieldDef[] = [
    { key: 'code', mono: true, emphasis: true },
    { key: 'request_date', format: 'date' },
    { key: 'expired_date', format: 'date', editable: 'expired_date' },
    { key: 'person_in_charge_username', editable: 'person_in_charge' },
    { key: 'created_by_username' },
    { key: 'created_at', format: 'datetime' },
    { key: 'updated_at', format: 'datetime' },
    { key: 'cancel_reason', wide: true, cancelOnly: true }
  ]

  const rfqDocSubtitle = computed(() => {
    const code = String(editForm.value.code ?? '').trim()
    return code || ''
  })

  const rfqStatusLabel = computed(() => {
    if (!requestStatus.value) return ''
    return formatQuotationStatus(requestStatus.value, t)
  })

  const rfqExpiredMinDate = computed((): CalendarDate | undefined => {
    const iso = normalizeDateForApi(editForm.value.request_date)
    const m = iso.match(/^(\d{4})-(\d{2})-(\d{2})$/)
    if (!m) return undefined
    return new CalendarDate(Number(m[1]), Number(m[2]), Number(m[3]))
  })

  function formatRfqHeaderFieldValue(key: string, format: RfqHeaderFieldFormat = 'text'): string {
    if (key === 'person_in_charge_username') {
      return selectedPersonInChargeLabel.value || '—'
    }

    const raw = editForm.value[key as keyof typeof editForm.value]
    if (format === 'date') {
      const formatted = formatDate(raw as string | null | undefined)
      return formatted || '—'
    }
    if (format === 'datetime') {
      return formatDateTime(raw as string | null | undefined, '—')
    }

    const text = raw == null || raw === '' ? '' : String(raw)
    return text || '—'
  }

  type QuotationHeaderFieldDef = {
    key: string
    label?: string
    labelKey?: string
    format?: RfqHeaderFieldFormat
    mono?: boolean
    emphasis?: boolean
    editable?: 'quotation_expired_date'
    wide?: boolean
    span2?: boolean
    multiline?: boolean
    cancelOnly?: boolean
    resolve?: 'quoter' | 'currency' | 'supplier' | 'payment_terms' | 'ship_via' | 'freight_terms' | 'fob_point'
  }

  const quotationHeaderFields: QuotationHeaderFieldDef[] = [
    { key: 'employee_name', labelKey: 'doc_creator' },
    { key: 'currency_code', resolve: 'currency', label: 'supplierPortal.currencyLabel' },
    { key: 'company_name', resolve: 'supplier', span2: true },
    { key: 'address', span2: true, multiline: true },
    { key: 'ship_via_code', label: 'supplierPortal.fieldShipVia', resolve: 'ship_via' },
    { key: 'payment_terms_code', label: 'supplierPortal.fieldPaymentTerms', resolve: 'payment_terms' },
    { key: 'freight_terms_code', label: 'supplierPortal.fieldFreightTerms', resolve: 'freight_terms' },
    { key: 'fob_point_code', label: 'supplierPortal.fieldFobPoint', resolve: 'fob_point' },
    { key: 'port_of_loading', label: 'supplierPortal.fieldPortOfLoading', span2: true, multiline: true },
    { key: 'description', label: 'common.content', span2: true, multiline: true },
    { key: 'created_at', format: 'datetime' },
    { key: 'updated_at', format: 'datetime' },
    { key: 'cancel_reason', wide: true, cancelOnly: true, multiline: true }
  ]

  const quotationDocSubtitle = computed(() => {
    const q = focusQuotation.value
    const code = String(q?.quotation_code ?? q?.code ?? '').trim()
    const quoteDate = formatDate(q?.quote_date as string | null | undefined)
    if (code && quoteDate) return `${code} · ${quoteDate}`
    return code || quoteDate || ''
  })

  const quotationStatusLabel = computed(() => {
    const q = focusQuotation.value
    // Page Quotation docs: status hiển thị từ Bravo (B00DocStatus name).
    return String(q?.status ?? '').trim()
  })

  const focusQuotationStatusSlug = computed(() => resolveQuotationDocRowStatus(focusQuotation.value))

  function rfqHeaderFieldIcon(key: string): string {
    return RFQ_HEADER_FIELD_ICONS[key] ?? 'i-lucide-circle-dot'
  }

  function rfqHeaderInfoAccent(key: string): RfqHeaderAccent {
    return RFQ_HEADER_INFO_ACCENT[key] ?? DEFAULT_RFQ_HEADER_ACCENT
  }

  function formatQuotationHeaderFieldValue(field: QuotationHeaderFieldDef): string {
    if (field.resolve === 'quoter') return focusQuoterLabel.value
    if (field.resolve === 'currency') return focusCurrencyLabel.value
    if (field.resolve === 'supplier') return focusSupplierLabel.value
    if (field.resolve === 'payment_terms' || field.resolve === 'ship_via' || field.resolve === 'freight_terms' || field.resolve === 'fob_point') {
      return formatQuotationHeaderLookupValue(
        field.resolve,
        focusQuotation.value,
        quotationHeaderLookups.value
      )
    }

    const q = focusQuotation.value
    if (!q) return '—'

    const raw = q[field.key as keyof typeof q]
    if (field.format === 'date') {
      return formatDate(raw as string | null | undefined) || '—'
    }
    if (field.format === 'datetime') {
      return formatDateTime(raw as string | null | undefined, '—')
    }

    const text = raw == null || raw === '' ? '' : String(raw)
    return text || '—'
  }

  function quotationHeaderFieldLabel(field: QuotationHeaderFieldDef): string {
    if (field.labelKey) return colLabel(field.labelKey)
    if (field.label) return t(field.label)
    return colLabel(field.key)
  }

  function formatQuotationDocumentTotalValue(value: unknown): string {
    if (value == null || value === '') return '—'
    return formatNumber(value) || '0'
  }

  const quotationDocumentTotalFields = computed(() => {
    const q = focusQuotation.value
    if (!q) return []

    const currency = String(q.currency_code ?? 'VND').trim().toUpperCase() || 'VND'
    const foreign = currency !== 'VND'
    const fmt = (value: unknown) => formatQuotationDocumentTotalValue(value)

    if (foreign) {
      return [
        { key: 'total_original_amount0', label: t('supplierPortal.totalSubtotalForeign', { currency }), value: fmt(q.total_original_amount0) },
        { key: 'total_amount0', label: t('supplierPortal.totalSubtotalVnd'), value: fmt(q.total_amount0) },
        { key: 'total_original_amount3', label: t('supplierPortal.totalVatForeign', { currency }), value: fmt(q.total_original_amount3) },
        { key: 'total_amount3', label: t('supplierPortal.totalVatVnd'), value: fmt(q.total_amount3) },
        { key: 'total_original_amount', label: t('supplierPortal.totalAmountForeign', { currency }), value: fmt(q.total_original_amount) },
        { key: 'total_amount', label: t('supplierPortal.totalAmountVnd'), value: fmt(q.total_amount) }
      ]
    }

    return [
      { key: 'total_amount0', label: t('supplierPortal.totalSubtotal'), value: fmt(q.total_amount0) },
      { key: 'total_amount3', label: t('supplierPortal.totalVat'), value: fmt(q.total_amount3) },
      { key: 'total_amount', label: t('supplierPortal.totalAmountVnd'), value: fmt(q.total_amount) }
    ]
  })

  return {
    t,
    formatNumber,
    formatDate,
    formatDateTime,
    intlLocale,
    formatQuotationStatus,
    RFQ_LIFECYCLE_STEPS,
    rfqCardUi,
    rfqHeaderInfoFields,
    rfqDocSubtitle,
    rfqStatusLabel,
    rfqExpiredMinDate,
    formatRfqHeaderFieldValue,
    quotationHeaderFields,
    quotationDocumentTotalFields,
    quotationDocSubtitle,
    quotationStatusLabel,
    focusQuotationStatusSlug,
    rfqHeaderFieldIcon,
    rfqHeaderInfoAccent,
    formatQuotationHeaderFieldValue,
    quotationHeaderFieldLabel,
    auth,
    quotationApi,
    lookupApi,
    colLabel,
    toast,
    isInternalQuotationManager,
    loading,
    initialized,
    createDatasource,
    listGrid,
    getRowId,
    columnDefs,
    quickView,
    quickViewColumnDefs,
    getQuotationRowStatus,
    editModalOpen,
    editRequestId,
    initialQuotationId,
    initialQuotationRow,
    getRfqIdFromRow,
    openRfqWorkModal,
    handleRfqUpdated,
    listCancelQuotationId,
    listCancelQuotationReason,
    listCancelModalOpen,
    listCancelSubmitting,
    openListCancelQuotationModal,
    confirmListCancelQuotation,
    gridActions,
    getListRowClass,
    statusBadgeColor,
    editGridApi,
    editLoading,
    editError,
    editForm,
    editFieldErrors,
    deletingItems,
    editEmployeeOptions,
    editEmployeeLoading,
    selectedPersonInChargeId,
    editItemsLoading,
    supplierNameCache,
    supplierNameLoadingMap,
    supplierPickerOpen,
    supplierPickerSearch,
    supplierPickerRows,
    supplierPickerLoading,
    supplierPickerDraftTaxNos,
    supplierPickerPage,
    supplierPickerLastPage,
    supplierPickerMountRef,
    supplierPickerEditingItemId,
    supplierTaxNosByItemId,
    lockedSupplierTaxNosByItemId,
    editBaseline,
    mergeSupplierAssignments,
    supplierAssignmentTaxNoKey,
    supplierAssignmentMapsEqual,
    editFieldKeys,
    editReadonlyFields,
    editWritableFields,
    fieldLabel,
    requestStatus,
    canEditProducts,
    canEditSuppliers,
    canRemoveSupplierAssignment,
    showItemsActionsColumn,
    canSaveRequest,
    isViewOnlyMode,
    rfqExpiredDate,
    isExpiredDateEditable,
    isPersonInChargeEditable,
    quotationExpiredDateDraft,
    isQuotationExpiredDateEditable,
    canCancelRequestLine,
    canSendRfq,
    canCancelRfq,
    lifecycleActiveIndex,
    isRfqCancelled,
    currentSupplierAssignments,
    hasPersonInChargeChanges,
    hasExpiredDateChanges,
    hasQuotationExpiredDateChanges,
    hasSupplierAssignmentChanges,
    hasUnsavedEditableChanges,
    showUpdateButton,
    rfqReadyToSend,
    canShowSendRfq,
    showEditModalFooter,
    rfqSummary,
    sendingRfq,
    savingRequest,
    cancelRfqModalOpen,
    cancelRfqReason,
    cancelRfqSubmitting,
    cancelQuotationModalOpen,
    cancelQuotationReason,
    cancelQuotationSubmitting,
    loadRfqSummary,
    sendRfqFromModal,
    confirmCancelRfqFromModal,
    canReturnQuotation,
    canCancelQuotation,
    markedReturnRowIds,
    returnSubmitting,
    hasMarkedReturnRows,
    canSubmitMarkedReturns,
    canReturnQuotationLine,
    shouldShowQuotationItemRowActions,
    canEditReturnReason,
    returnReasonModalOpen,
    returnReasonDraft,
    returnReasonModalTitle,
    returnReasonModalEditable,
    returnReasonModalUseTextarea,
    returnReasonModalShowSave,
    closeReturnReasonModal,
    onItemsTextModalClosed,
    saveReturnReasonModal,
    refreshQuotationItemActionsColumn,
    refreshEditItemsActionsColumn,
    syncEditItemsGridContext,
    markReturnForRow,
    clearMarkedReturnRows,
    canCancelQuotationItemLine,
    shouldShowQuotationItemCancelAction,
    qiCancelReasonModalOpen,
    qiCancelReasonDraft,
    qiCancelReasonModalEditable,
    qiCancelLineSubmitting,
    closeQuotationItemCancelReasonModal,
    saveQuotationItemCancelReasonModal,
    cancelLineModalOpen,
    cancelLineReason,
    cancelLineTarget,
    isQuotationWorkMode,
    isRfqWorkMode,
    editTabs,
    activeEditTab,
    requestCodeDisplay,
    tabContentRef,
    quotationsGridApi,
    quotationsLoading,
    quotationsError,
    selectedQuotation,
    focusQuotation,
    focusCurrency,
    focusQuotationRequestCode,
    focusSupplierLabel,
    focusCurrencyLabel,
    focusQuoterLabel,
    quotationItemsGridApi,
    quotationItemsLoading,
    quotationItemsError,
    resetQuotationTabsState,
    applyWorkModeInitialState,
    createQuotationsDatasource,
    onQuotationsGridReady,
    createQuotationItemsDatasource,
    onQuotationItemsGridReady,
    reloadQuotationItemsGrid,
    openQuotationItemsTab,
    quotationsColumnDefs,
    quotationsTabGridActions,
    quotationItemsGridActions,
    quotationItemsColumnDefs,
    normalizeSupplierTaxNoList,
    formatSupplierTaxNos,
    ensureSupplierNames,
    teardownSupplierPickerScroll,
    canLoadMoreSupplierPicker,
    onSupplierPickerViewportScroll,
    isScrollable,
    findSupplierPickerScrollEl,
    setupSupplierPickerScroll,
    autoloadPickerUntilScrollableOrLastPage,
    fetchSuppliersForPicker,
    supplierPickerGroups,
    rememberLockedSuppliers,
    mergeSupplierPickerSelection,
    openSupplierPickerForRow,
    applySupplierPickerToRow,
    onSupplierPickerUpdateOpen,
    QuotationItemSuppliersCellRenderer,
    itemPickerOpen,
    itemPickerGroups,
    itemPickerCurrentCode,
    itemPickerSearch,
    itemPickerLoading,
    itemPickerMountRef,
    onItemPickerUpdateOpen,
    applyItemPickerSelection,
    editItemColumnDefs,
    resolveEditItemCancelReason,
    buildEditItemDetailFields,
    editItemDocSubtitle,
    editItemStatusLabel,
    editItemDetailFieldIcon,
    statusField,
    strField,
    numField,
    buildRequestItemDetailFields,
    buildSupplierQuoteDetailFields,
    buildSupplierQuoteDetailFieldRows,
    quotationItemDocSubtitle,
    quotationItemStatusLabel,
    quotationItemDetailFieldIcon,
    expiredDateValueModel,
    quotationExpiredDateValueModel,
    syncQuotationExpiredBaseline,
    quotationExpiredMinDate,
    mapApiFieldErrorToForm,
    applyFieldErrors,
    normalizeFieldValue,
    normalizeDateForApi,
    normalizePersonInChargeId,
    buildQuotationPayloadsFromAssignments,
    resolveAllItemSupplierAssignments,
    collectQuotationPayloadsAsync,
    buildUpdatePayloadAsync,
    loadEditBaselineFromServer,
    loadEditEmployeeOptions,
    onModalClosed,
    resetEditModalState,
    openEditModal,
    createEditItemsDatasource,
    refreshRequestItemsDrawerGrid,
    onEditGridReady,
    deleteSingleEditRow,
    openCancelLineModal,
    confirmCancelLine,
    onQuotationReturned,
    onQuotationCancelled,
    confirmCancelQuotationFromModal,
    submitMarkedReturns,
    editItemsGridActions,
    editItemsGridContext,
    selectedPersonInChargeLabel,
    updateQuotationRequestInfo,
  }
}
