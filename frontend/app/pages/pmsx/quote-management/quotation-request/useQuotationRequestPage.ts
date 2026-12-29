import type { StepperItem, TabsItem, CommandPaletteGroup } from '@nuxt/ui'
import type {
  CellClickedEvent,
  ColDef,
  GridApi,
  GridReadyEvent,
  IDatasource,
  IGetRowsParams
} from 'ag-grid-community'
import type { AnyCalendarDate } from '@internationalized/date'
import { useTranslation } from 'i18next-vue'
import { computed, defineComponent, h, markRaw, nextTick, onMounted, reactive, ref, resolveComponent, shallowRef, watch } from 'vue'
import {
  createServerSideDatasource,
  mergeGridContextWithActions,
  type AgGridActionsConfig,
  type AgGridCreateConfig,
  type GridRequestPayload,
  useAgGridColumnLabel,
  useAgGridForm,
  useAgGridInfiniteList
} from '~/composables/useAgGrid'
import type { EmployeeOption, ItemLookupItem, LookupItem, SupplierCompanyLookupItem } from '~/composables/useLookup'
import { matchSupplierCompanyLookupItem, supplierCompanyPickerValue, useLookup } from '~/composables/useLookup'
import {
  toNumber,
  useQuotationManagement,
  type QuotationItemForReply,
  type QuotationRequestItemRow,
  type QuotationRequestListRow,
  type StepTwoRequestItemPayload,
  type StepTwoRequestPayload,
  type StepTwoRow,
  type StepTwoSourceRow,
  type SupplierSuggestion,
  type SupplierQuotationRow
} from '~/composables/useQuotationManagement'
import { useFormat } from '~/composables/useFormat'
import { calendarDateToIso, parseDateToCalendar } from '~/utils/dateInput'
import {
  buyerQuotationCanCancel,
  buyerQuotationCanExtendDeadline,
  buyerQuotationCanViewDetail,
  editModalCanReturnQuotation,
  formatQuotationStatus,
  getQuotationRowClass,
  rowHasQuotePermission,
  isVndCurrency,
  normalizeQuotationStatus,
  quotationDateTimeColDef,
  quotationItemBuyerCanReturn,
  quotationItemBuyerCanCancel,
  ITEM_QUOTES_COL_ID,
  itemQuotesColDef,
  QUOTATION_GRID_NO_SERVER_OPS,
  quotationStatusColDef,
  quotationStatusTextColDef,
  quoteTotalInVnd,
  parseQuotationGridNumber,
  formatQuotationVatRateDisplay,
  formatQuotationVatType,
  RFQ_LIFECYCLE_STEPS,
  formatQuotationViewTextCellValue,
  rfqCanCancel,
  rfqCanComplete,
  rfqCanCompleteFromEdit,
  rfqCanExtendDeadline,
  rfqCanOpenEditor,
  rfqCanRemoveSupplierAssignment,
  rfqCanSave,
  rfqCanSend,
  rfqCanShowSend,
  rfqEditTabIcon,
  rfqIsViewOnlyEditor,
  rfqItemCanAssignSupplier,
  rfqItemCanCancelLine,
  rfqItemCanDelete,
  rfqItemShowActionsColumn,
  rfqLifecycleActiveIndex,
  rfqShowCompleteBlockedHint,
  quotationStatusTabIcon,
  normalizeOriginDisplayText,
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
  port_of_loading: 'i-lucide-map-pin'
}

const QUOTATION_HEADER_INFO_ACCENT: Record<string, { icon: string, iconBox: string, card: string }> = {
  description: { icon: 'qr-accent-icon--violet', iconBox: 'qr-accent-icon-box--violet', card: 'qr-accent-card--violet' },
  payment_terms_code: { icon: 'qr-accent-icon--emerald', iconBox: 'qr-accent-icon-box--emerald', card: 'qr-accent-card--emerald' },
  ship_via_code: { icon: 'qr-accent-icon--sky', iconBox: 'qr-accent-icon-box--sky', card: 'qr-accent-card--sky' },
  freight_terms_code: { icon: 'qr-accent-icon--amber', iconBox: 'qr-accent-icon-box--amber', card: 'qr-accent-card--amber' },
  fob_point_code: { icon: 'qr-accent-icon--primary', iconBox: 'qr-accent-icon-box--primary', card: 'qr-accent-card--primary' },
  port_of_loading: { icon: 'qr-accent-icon--violet', iconBox: 'qr-accent-icon-box--violet', card: 'qr-accent-card--violet' }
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

export function useQuotationRequestPage() {
  type CreateStepValue = 'step-1' | 'step-2'
  type DateRangeValue = any
  type SelectedDateRange = { start: string, end: string }

  const { t } = useTranslation()
  const { formatNumber, formatDate, formatDateTime, intlLocale } = useFormat()
  const auth = useAuth()
  useHead(() => ({ title: t('quoteRequest.pageTitle') }))

  const quotationApi = useQuotationManagement()
  const lookupApi = useLookup()
  const toast = useToast()
  const colLabel = useAgGridColumnLabel()
  const isInternalQuotationManager = computed(() =>
    auth.isInternalUser.value && auth.hasModule('QUOTATION_REQUEST')
  )

  const listLoading = ref(true)
  const listInitialized = ref(false)
  const toolbarStatus = ref<string | null>(null)
  const editModalOpen = ref(false)
  const editRequestId = ref<number | null>(null)

  const listCancelModalOpen = ref(false)
  const listCancelRequestId = ref<number | null>(null)
  const listCancelReason = ref('')
  const listCancelSubmitting = ref(false)
  const listSendingRfqId = ref<number | null>(null)

  function createListDatasource(): IDatasource {
    return createServerSideDatasource<QuotationRequestListRow>(
      50,
      (payload: GridRequestPayload, request: IGetRowsParams) => {
        const filterModel = (request.filterModel ?? {}) as Record<string, unknown>
        return {
          ...payload,
          status: toolbarStatus.value ?? undefined,
          filters: Object.keys(filterModel).length > 0 ? filterModel : undefined
        }
      },
      (payload) => {
        listGrid.loadError.value = null
        if (!listInitialized.value) {
          listLoading.value = true
        }
        return quotationApi.listQuotationRequests(payload)
      },
      (_items) => {
        listInitialized.value = true
        listLoading.value = false
      },
      (err) => {
        listGrid.loadError.value = getApiErrorDisplay(err)
        listInitialized.value = true
        listLoading.value = false
      }
    )
  }

  const listGrid = useAgGridInfiniteList({
    createDatasource: createListDatasource,
    reloadDeps: [toolbarStatus]
  })

  function getListRowId(params: { data?: QuotationRequestListRow }): string {
    const row = params.data
    if (!row) return ''
    const rawId = row.id ?? row.Id
    return rawId == null ? '' : String(rawId)
  }

  function getRowId(row: QuotationRequestListRow): number | null {
    const raw = row.id ?? row.Id
    const id = Number(raw)
    return Number.isInteger(id) && id > 0 ? id : null
  }

  const statusTabItems = computed<TabsItem[]>(() => {
    const slugs = ['all', 'draft', 'pending_response', 'pending_evaluation', 'completed', 'cancelled'] as const
    const labels: Record<string, string> = {
      all: t('common.all'),
      draft: t('common.statusDraft'),
      pending_response: t('common.statusPendingResponse'),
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

  const activeStatusTab = computed<string>({
    get: () => toolbarStatus.value ?? 'all',
    set: (v) => {
      const next = v === 'all' ? null : v
      if (next === toolbarStatus.value) return
      toolbarStatus.value = next
    }
  })

  function getListRowClass(params: { data?: QuotationRequestListRow }) {
    return getQuotationRowClass(params.data as Record<string, unknown> | undefined)
  }

  function getRowStatus(row: QuotationRequestListRow): string {
    return normalizeQuotationStatus(row.status ?? row.Status)
  }

  const RFQ_SOURCE_LABEL_KEYS: Record<string, string> = {
    hh: 'requestInquiry.pageTitle',
    tt: 'purchaseRequest.pageTitle',
    nl: 'purchaseRequestException.pageTitle'
  }

  function rfqSourceLabel(value: unknown): string {
    if (!Array.isArray(value)) return ''
    return value.map(type => t(RFQ_SOURCE_LABEL_KEYS[String(type)] ?? String(type))).join(', ')
  }

  const listColumnDefs = computed<ColDef<QuotationRequestListRow>[]>(() => {
    void intlLocale.value
    return [
      quotationStatusTextColDef<QuotationRequestListRow>('status', colLabel('status'), t),
      {
        field: 'quotation_request_code',
        headerName: colLabel('quotation_request_code'),
        headerTooltip: colLabel('quotation_request_code'),
        tooltipValueGetter: ({ value }) => String(value ?? '')
      },
      // Both source columns are read from Bravo, so the server cannot sort them; it can only look a code up.
      {
        field: 'source_codes',
        headerName: t('quotation.columnSourceCode'),
        headerTooltip: t('quotation.columnSourceCode'),
        minWidth: 200,
        sortable: false,
        filterParams: { debounceMs: 400, filterOptions: ['contains'], maxNumConditions: 1 },
        valueFormatter: ({ value }) => Array.isArray(value) ? value.join(', ') : '',
        tooltipValueGetter: ({ value }) => Array.isArray(value) ? value.join('\n') : ''
      },
      {
        field: 'source_types',
        headerName: t('quotation.columnSource'),
        headerTooltip: t('quotation.columnSource'),
        ...QUOTATION_GRID_NO_SERVER_OPS,
        valueFormatter: ({ value }) => rfqSourceLabel(value),
        tooltipValueGetter: ({ value }) => rfqSourceLabel(value)
      },
      ...(isInternalQuotationManager.value
        ? [
            {
              field: 'created_by_username',
              headerName: colLabel('created_by_username'),
              headerTooltip: colLabel('created_by_username'),
              tooltipValueGetter: ({ value }: { value?: unknown }) => String(value ?? '')
            },
            {
              field: 'person_in_charge_username',
              headerName: colLabel('person_in_charge_username'),
              headerTooltip: colLabel('person_in_charge_username'),
              tooltipValueGetter: ({ value }: { value?: unknown }) => String(value ?? '')
            }
          ] as ColDef<QuotationRequestListRow>[]
        : []),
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
    ]
  })

  const QUICK_VIEW_FIELDS = ['project_code', 'specifications', 'item_code', 'item_name', 'unit', 'quantity', 'remark', 'status']
  const quickViewColumnDefs = computed(() =>
    editItemColumnDefs.value.filter(column => QUICK_VIEW_FIELDS.includes(String(column.field)) || column.colId === ITEM_QUOTES_COL_ID)
  )
  const quickView = useListQuickView<QuotationRequestListRow, QuotationRequestItemRow>({
    rowId: getRowId,
    load: async (row) => {
      const res = await quotationApi.listQuotationRequestEditItems(getRowId(row)!, { page: 1, per_page: 200 })
      const items = res.data?.items ?? []
      return { items, total: res.data?.pagination?.total ?? items.length }
    }
  })

  const gridActions = computed<AgGridActionsConfig>(() => ({
    extraActions: [
      {
        key: 'send-rfq',
        icon: 'i-lucide-send',
        variant: 'outline',
        tooltip: t('quotation.sendQuotationRequestTooltip'),
        show: row => rfqCanShowSend(
          getRowStatus(row as QuotationRequestListRow),
          (row as QuotationRequestListRow).can_send
        ) && rowHasQuotePermission(row as QuotationRequestListRow, 'can_send'),
        disabled: (row) => {
          const id = getRowId(row as QuotationRequestListRow)
          return id != null && listSendingRfqId.value === id
        },
        onClick: (row) => { void sendRfqFromList(row as QuotationRequestListRow) }
      },
      {
        key: 'complete-rfq',
        icon: 'i-lucide-circle-check',
        tooltip: t('quotation.completeRequest'),
        color: 'success',
        variant: 'soft',
        show: row => rfqCanComplete(
          getRowStatus(row as QuotationRequestListRow),
          (row as QuotationRequestListRow).expired_date
        ) && rowHasQuotePermission(row as QuotationRequestListRow, 'can_complete'),
        disabled: (row) => {
          const id = getRowId(row as QuotationRequestListRow)
          return id != null && completingRequest.value && completeTargetRequestId.value === id
        },
        onClick: row => completeQuotationRequestFromList(row as QuotationRequestListRow)
      }
    ],
    edit: {
      show: row => rfqCanOpenEditor(getRowStatus(row as QuotationRequestListRow))
        && rowHasQuotePermission(row as QuotationRequestListRow, 'can_edit'),
      onClick: row => onGridEdit(row as QuotationRequestListRow)
    },
    delete: {
      icon: 'i-lucide-ban',
      color: 'warning',
      tooltip: t('quotation.actionCancelRfq'),
      message: t('quotation.cancelRfqListPopoverHint'),
      show: row => rfqCanCancel(getRowStatus(row as QuotationRequestListRow))
        && rowHasQuotePermission(row as QuotationRequestListRow, 'can_cancel'),
      onConfirm: row => openListCancelRfqModal(row as QuotationRequestListRow)
    }
  }))

  function onGridEdit(row: QuotationRequestListRow) {
    const id = getRowId(row)
    if (id == null) return
    editRequestId.value = id
    editModalOpen.value = true
  }

  async function sendRfqFromList(row: QuotationRequestListRow) {
    const id = getRowId(row)
    if (id == null || !rfqCanShowSend(getRowStatus(row), row.can_send) || listSendingRfqId.value != null) return
    listSendingRfqId.value = id
    try {
      const res = await quotationApi.sendQuotationRequest(id) as { message?: string }
      toast.add({
        title: res.message || t('quotation.sendQuotationRequestSuccess'),
        color: 'success',
        icon: 'i-lucide-send'
      })
      handleQuotationChanged()
    } catch (err: unknown) {
      toast.add({
        title: getApiErrorDisplay(err),
        color: 'error',
        icon: 'i-lucide-circle-alert'
      })
    } finally {
      listSendingRfqId.value = null
    }
  }

  function openListCancelRfqModal(row: QuotationRequestListRow) {
    const id = getRowId(row)
    if (id == null || !rfqCanCancel(getRowStatus(row))) return
    listCancelRequestId.value = id
    listCancelReason.value = ''
    listCancelModalOpen.value = true
  }

  function completeQuotationRequestFromList(row: QuotationRequestListRow) {
    const id = getRowId(row)
    if (id == null || !rfqCanComplete(getRowStatus(row), row.expired_date) || completingRequest.value) return
    void executeCompleteQuotationRequest(id)
  }

  async function confirmListCancelRfq() {
    const id = listCancelRequestId.value
    const reason = listCancelReason.value.trim()
    if (!id || !reason || listCancelSubmitting.value) return
    listCancelSubmitting.value = true
    try {
      const res = await quotationApi.singleCancelQuotationRequest(id, reason) as { message?: string }
      toast.add({
        title: res.message || t('quotation.cancelSuccess'),
        color: 'success',
        icon: 'i-lucide-circle-check'
      })
      listCancelModalOpen.value = false
      listCancelRequestId.value = null
      listCancelReason.value = ''
      handleQuotationChanged()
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

  function handleQuotationChanged() {
    listGrid.reload()
    // The quick view keeps its row selected across the list reload, so refetch its lines too.
    quickView.reload()
  }

  const createActiveStep = ref<CreateStepValue>('step-1')
  const createStepItems = computed<StepperItem[]>(() => [
    { value: 'step-1', title: t('quotation.step1Title'), description: t('quotation.step1Desc'), icon: 'i-lucide-list-filter' },
    { value: 'step-2', title: t('quotation.step2Title'), description: t('quotation.assignButton'), icon: 'i-lucide-user-check' }
  ])

  const gridCreate = computed<AgGridCreateConfig>(() => ({
    hide: auth.user.value?.type !== 'internal' && auth.user.value?.type !== 'other',
    size: createActiveStep.value === 'step-2' ? 'fullscreen' : 'lg',
    label: t('quoteRequest.tabGroup'),
    icon: 'i-lucide-layers'
  }))

  const createFilters = reactive({
    dateRange: null as DateRangeValue,
    productGroup: [] as string[],
    manufacturer: [] as string[]
  })

  const productGroupOptions = ref<LookupItem[]>([])
  const manufacturerOptions = ref<LookupItem[]>([])
  const createEmployeeOptions = ref<EmployeeOption[]>([])
  const createLoadingLookups = ref(false)

  const createBuyerPIC = ref<number>()
  const createGroupGridApi = shallowRef<GridApi | null>(null)
  const createGroupLastError = ref<string | null>(null)
  const createGroupGridLoading = ref(false)
  const createGroupGridInitialized = ref(false)
  const createAssignedRowsCount = ref(0)
  const createSelectedRowsCount = ref(0)
  const createSubmitting = ref(false)
  const createShowAssigneeColumn = ref(false)
  const createAssignedRowsById = ref<Map<string, StepTwoRow>>(new Map())
  const createAssigneeSelectKey = ref(0)
  const createPreviousSelectedRowsCount = ref(0)
  const createSelectedItemGroupCodes = ref<string[]>([])
  const createSelectedManufacturerCodes = ref<string[]>([])
  const createSelectedDateRange = ref<SelectedDateRange | null>(null)
  const createValidatingStepOne = ref(false)
  const createStepOneFieldErrors = ref<{ dateRange?: string }>({})

  const createCanAssign = computed(() => !!createBuyerPIC.value)
  const createShowAssignControls = computed(() => createActiveStep.value === 'step-2' && createSelectedRowsCount.value > 0)
  const createShowStepTwoFooterActions = computed(() =>
    createActiveStep.value === 'step-2' && (createSelectedRowsCount.value > 0 || createAssignedRowsCount.value > 0)
  )
  const createSelectedBuyer = computed(() => createEmployeeOptions.value.find(item => item.id === createBuyerPIC.value) ?? null)
  const createSelectedBuyerName = computed(() => createSelectedBuyer.value?.name || createSelectedBuyer.value?.label || '')
  const createSelectedBuyerUserId = computed(() => createSelectedBuyer.value?.id ?? null)
  const createCanSubmit = computed(() => createAssignedRowsCount.value > 0 && !!auth.user.value?.id)
  const { formKey } = useAgGridForm({ reset: resetCreateModalState })

  function stepTwoTextCell(value: unknown): string {
    return value == null ? '' : String(value)
  }

  function stepTwoTextColDef(field: keyof StepTwoRow, header: string): ColDef<StepTwoRow> {
    return {
      field,
      headerName: header,
      headerTooltip: header,
        tooltipValueGetter: ({ value }) => String(value ?? ''),
        valueFormatter: ({ value }) => stepTwoTextCell(value)
    }
  }

  function stepTwoNumColDef(field: keyof StepTwoRow, header: string): ColDef<StepTwoRow> {
    return {
      field,
      headerName: header,
      headerTooltip: header,
        tooltipValueGetter: ({ value }) => formatNumber(value),
        valueFormatter: ({ value }) => formatNumber(value)
      }
  }

  function stepTwoDateColDef(field: keyof StepTwoRow, header: string): ColDef<StepTwoRow> {
    return {
      field,
      headerName: header,
      headerTooltip: header,
      tooltipValueGetter: ({ value }) => formatDate(value as string | null | undefined),
      valueFormatter: ({ value }) => formatDate(value as string | null | undefined)
    }
  }

  function buildBatchSourceColumnDefs(showAssignee: boolean): ColDef<StepTwoRow>[] {
    void intlLocale.value
    const baseColumns: ColDef<StepTwoRow>[] = [
      stepTwoTextColDef('project_code', colLabel('request_inquiry_code')),
      {
        field: 'specifications',
        headerName: colLabel('requested_specification'),
        headerTooltip: colLabel('requested_specification'),
        tooltipValueGetter: ({ value }) => String(value ?? ''),
        valueFormatter: ({ value }) => formatQuotationViewTextCellValue(value) || stepTwoTextCell(value)
      },
      stepTwoTextColDef('item_code', colLabel('item_code')),
      stepTwoTextColDef('item_name', colLabel('item_name')),
      stepTwoTextColDef('unit', colLabel('unit')),
      stepTwoNumColDef('quantity', colLabel('requested_quantity')),
      stepTwoDateColDef('estimated_quotation_date', colLabel('estimated_quotation_date')),
      stepTwoDateColDef('estimated_time_delivery', colLabel('estimated_time_delivery')),
      stepTwoTextColDef('project_name', colLabel('project_name')),
      stepTwoNumColDef('current_quantity', colLabel('current_quantity')),
      stepTwoTextColDef('remark', colLabel('remark'))
    ]
    if (showAssignee) {
      baseColumns.push({
        field: 'assignee_name',
        headerName: colLabel('assignee_name'),
        headerTooltip: colLabel('assignee_name'),
        ...QUOTATION_GRID_NO_SERVER_OPS,
        tooltipValueGetter: ({ value }) => String(value ?? ''),
        valueFormatter: ({ value }) => stepTwoTextCell(value)
      })
    }
    return baseColumns
  }

  const createGroupColumnDefs = computed<ColDef<StepTwoRow>[]>(() =>
    buildBatchSourceColumnDefs(createShowAssigneeColumn.value)
  )

  onMounted(async () => {
    await refreshCreateLookups()
  })

  async function refreshCreateLookups() {
    createLoadingLookups.value = true
    try {
      const [pgRes, mfRes, employeeRes] = await Promise.all([
        lookupApi.getProductGroups(),
        lookupApi.getManufacturers(),
        lookupApi.getInternalUsers()
      ])
      productGroupOptions.value = pgRes.data
      manufacturerOptions.value = mfRes.data
      createEmployeeOptions.value = employeeRes.data ?? []
    } finally {
      createLoadingLookups.value = false
    }
  }

  function resetCreateModalState() {
    createActiveStep.value = 'step-1'
    createGroupGridInitialized.value = false
    createGroupGridLoading.value = false
    createFilters.dateRange = null
    createFilters.productGroup = []
    createFilters.manufacturer = []
    createSelectedItemGroupCodes.value = []
    createSelectedManufacturerCodes.value = []
    createSelectedDateRange.value = null
    createBuyerPIC.value = undefined
    createAssignedRowsCount.value = 0
    createSelectedRowsCount.value = 0
    createPreviousSelectedRowsCount.value = 0
    createAssigneeSelectKey.value += 1
    createSubmitting.value = false
    createShowAssigneeColumn.value = false
    createAssignedRowsById.value = new Map()
    createGroupLastError.value = null
    const gridApi = createGroupGridApi.value
    if (gridApi && !gridApi.isDestroyed()) {
      gridApi.deselectAll()
      gridApi.setGridOption('datasource', undefined as unknown as IDatasource)
    }
    createGroupGridApi.value = null
    createStepOneFieldErrors.value = {}
  }

  watch(() => createFilters.dateRange, () => {
    createStepOneFieldErrors.value.dateRange = undefined
  })

  function getCreateStepTwoRowId(params: { data?: Record<string, unknown> }): string {
    return normalizeRowIdList(params.data?.arr_row_id_pr).join('|')
  }

  function getEditItemRowId(params: { data?: QuotationRequestItemRow }): string {
    const id = Number(params.data?.id ?? (params.data as { Id?: number } | undefined)?.Id)
    return Number.isInteger(id) && id > 0 ? String(id) : ''
  }

  function clearEditItemsSelection() {
    const api = editGridApi.value
    if (api && !api.isDestroyed()) {
      api.deselectAll()
    }
    editItemsSelectedCount.value = 0
    editItemsSelectedCancellableCount.value = 0
    editItemsSelectedDeletableCount.value = 0
  }

  function toLookupCodeList(values: unknown): string[] {
    if (values == null) return []
    const list = Array.isArray(values) ? values : [values]
    const out: string[] = []
    for (const v of list) {
      if (v === '' || v == null) continue
      if (typeof v === 'string' || typeof v === 'number') {
        const s = String(v).trim()
        if (s) out.push(s)
        continue
      }
      if (typeof v === 'object' && v !== null && 'code' in v) {
        const c = String((v as { code?: unknown }).code ?? '').trim()
        if (c) out.push(c)
      }
    }
    return out
  }

  function normalizeNullableText(value: unknown): string {
    if (value == null) return ''
    return String(value).trim()
  }

  function normalizeRowId(value: unknown): string {
    if (value == null) return ''
    return String(value).trim()
  }

  function normalizeRowIdList(value: unknown): string[] {
    if (Array.isArray(value)) {
      return value
        .map(v => normalizeRowId(v))
        .filter(v => v.length > 0)
    }

    if (typeof value === 'string') {
      const parsed = value.trim()
      if (!parsed) return []
      try {
        const decoded = JSON.parse(parsed)
        if (Array.isArray(decoded)) {
          return normalizeRowIdList(decoded)
        }
      } catch {

      }
      if (parsed.includes(',')) {
        return parsed
          .split(',')
          .map(v => normalizeRowId(v))
          .filter(v => v.length > 0)
      }
      return [parsed]
    }

    const single = normalizeRowId(value)
    return single ? [single] : []
  }

  function buildRowIdKey(value: unknown): string {
    return normalizeRowIdList(value).join('|')
  }

  function normalizeNullableNumber(value: unknown): number {
    if (value == null) return 0
    const parsed = Number(value)
    return Number.isFinite(parsed) ? parsed : 0
  }

  function normalizeStepTwoRow(row: StepTwoSourceRow | StepTwoRow): StepTwoRow {
    return {
      project_code: normalizeNullableText(row.project_code),
      specifications: normalizeNullableText(row.specifications),
      item_code: normalizeNullableText(row.item_code),
      item_name: normalizeNullableText(row.item_name),
      unit: normalizeNullableText(row.unit),
      original_amount: toNumber(row.original_amount),
      quantity: toNumber(row.quantity),
      estimated_quotation_date: normalizeNullableText(row.estimated_quotation_date),
      estimated_time_delivery: normalizeNullableText(row.estimated_time_delivery),
      project_name: normalizeNullableText(row.project_name),
      current_quantity: toNumber(row.current_quantity),
      remark: normalizeNullableText(row.remark),
      arr_row_id_pr: normalizeRowIdList(row.arr_row_id_pr),
      assignee_name: 'assignee_name' in row ? normalizeNullableText(row.assignee_name) : '',
      assignee_user_id: 'assignee_user_id' in row && row.assignee_user_id != null
        ? normalizeNullableNumber(row.assignee_user_id)
        : null
    }
  }

  function hasRequiredItemData(row: StepTwoRow): boolean {
    return normalizeRowIdList(row.arr_row_id_pr).length > 0
  }

  function createGroupDatasource(itemGroupCodes: string[], dateRange: SelectedDateRange, manufacturerCodes: string[]): IDatasource {
    return createServerSideDatasource<StepTwoSourceRow>(
      50,
      (payload: GridRequestPayload, request: IGetRowsParams) => {
        const filterModel = (request.filterModel ?? {}) as Record<string, unknown>
        const ig = toLookupCodeList(itemGroupCodes as unknown)
        const mf = toLookupCodeList(manufacturerCodes as unknown)
        return {
          ...payload,
          start_date: dateRange.start,
          end_date: dateRange.end,
          filters: Object.keys(filterModel).length > 0 ? filterModel : undefined,
          ...(ig.length ? { item_group_codes: ig } : {}),
          ...(mf.length ? { manufacturer_codes: mf } : {})
        }
      },
      (payload) => {
        createGroupLastError.value = null
        if (!createGroupGridInitialized.value) {
          createGroupGridLoading.value = true
        }
        return quotationApi.getStepOneSource(payload)
      },
      (items) => {
        items.forEach((row) => {
          const normalized = normalizeStepTwoRow(row)
          ;(row as StepTwoRow).project_code = normalized.project_code
          ;(row as StepTwoRow).specifications = normalized.specifications
          ;(row as StepTwoRow).item_code = normalized.item_code
          ;(row as StepTwoRow).item_name = normalized.item_name
          ;(row as StepTwoRow).unit = normalized.unit
          ;(row as StepTwoRow).original_amount = normalized.original_amount
          ;(row as StepTwoRow).quantity = normalized.quantity
          ;(row as StepTwoRow).estimated_quotation_date = normalized.estimated_quotation_date
          ;(row as StepTwoRow).estimated_time_delivery = normalized.estimated_time_delivery
          ;(row as StepTwoRow).project_name = normalized.project_name
          ;(row as StepTwoRow).current_quantity = normalized.current_quantity
          ;(row as StepTwoRow).remark = normalized.remark
          ;(row as StepTwoRow).arr_row_id_pr = normalized.arr_row_id_pr
        })

        if (createAssignedRowsById.value.size > 0) {
          items.forEach((row) => {
            const assigned = createAssignedRowsById.value.get(buildRowIdKey(row.arr_row_id_pr))
            if (!assigned) return
            ;(row as StepTwoRow).assignee_name = assigned.assignee_name
            ;(row as StepTwoRow).assignee_user_id = assigned.assignee_user_id
          })
        }
        createGroupGridInitialized.value = true
        createGroupGridLoading.value = false
      },
      (err) => {
        createGroupLastError.value = getApiErrorDisplay(err)
        createGroupGridInitialized.value = true
        createGroupGridLoading.value = false
      }
    )
  }

  function setCreateGroupDatasource() {
    if (!createSelectedDateRange.value) return
    const api = createGroupGridApi.value
    if (!api || api.isDestroyed()) return
    api.purgeInfiniteCache()
    api.setGridOption('datasource', createGroupDatasource(
      createSelectedItemGroupCodes.value,
      createSelectedDateRange.value,
      createSelectedManufacturerCodes.value
    ))
  }

  function onCreateGroupGridReady(params: GridReadyEvent) {
    createGroupGridApi.value = params.api
    createSelectedRowsCount.value = 0
    setCreateGroupDatasource()
  }

  function refreshCreateGroupGrid() {
    createGroupLastError.value = null
    setCreateGroupDatasource()
  }

  function applyCreateStepTwoStateFromFilters() {
    createGroupGridInitialized.value = false
    createGroupGridLoading.value = false
    createSelectedItemGroupCodes.value = toLookupCodeList(createFilters.productGroup)
    createSelectedManufacturerCodes.value = toLookupCodeList(createFilters.manufacturer)
    createSelectedDateRange.value = {
      start: String(createFilters.dateRange.start),
      end: String(createFilters.dateRange.end)
    }
    createShowAssigneeColumn.value = false
    createAssignedRowsCount.value = 0
    createSelectedRowsCount.value = 0
    createAssignedRowsById.value = new Map()
    createGroupLastError.value = null
    createBuyerPIC.value = undefined
    createAssigneeSelectKey.value += 1
    createActiveStep.value = 'step-2'
  }

  async function goToCreateStepTwo() {
    if (createValidatingStepOne.value) return
    createValidatingStepOne.value = true
    createStepOneFieldErrors.value = {}
    const start = createFilters.dateRange?.start ? String(createFilters.dateRange.start) : ''
    const end = createFilters.dateRange?.end ? String(createFilters.dateRange.end) : ''
    try {
      await quotationApi.getStepOneSource({
        page: 1,
        per_page: 1,
        start_date: start,
        end_date: end,
        item_group_codes: toLookupCodeList(createFilters.productGroup),
        manufacturer_codes: toLookupCodeList(createFilters.manufacturer)
      })
      applyCreateStepTwoStateFromFilters()
    } catch (err: unknown) {
      const fieldErrors = getApiFieldErrors(err)
      const startDateError = fieldErrors.find(e => e.name === 'start_date')?.message
      const endDateError = fieldErrors.find(e => e.name === 'end_date')?.message
      createStepOneFieldErrors.value.dateRange = startDateError || endDateError || getApiErrorDisplay(err)
    } finally {
      createValidatingStepOne.value = false
    }
  }

  function goToCreateStepOne() {
    createActiveStep.value = 'step-1'
    createGroupGridInitialized.value = false
    createGroupGridLoading.value = false
    createSelectedRowsCount.value = 0
    createBuyerPIC.value = undefined
    createAssigneeSelectKey.value += 1
  }

  function updateCreateAssignedRowsCount() {
    createAssignedRowsCount.value = createAssignedRowsById.value.size
  }

  function collectCreateSelectedStepTwoNodes(): Array<{ data: StepTwoRow, setData: (data: StepTwoRow) => void }> {
    const api = createGroupGridApi.value
    if (!api || api.isDestroyed()) return []

    const selectedNodes: Array<{ data: StepTwoRow, setData: (data: StepTwoRow) => void }> = []
    const selectedIds = new Set(
      (api.getSelectedRows() as StepTwoRow[]).map(row => getCreateStepTwoRowId({ data: row as Record<string, unknown> }))
    )
    if (selectedIds.size === 0) return []

    api.forEachNode((node) => {
      if (!node.data) return
      const rowId = getCreateStepTwoRowId({ data: node.data as Record<string, unknown> })
      if (!rowId || !selectedIds.has(rowId)) return
      selectedNodes.push({
        data: node.data as StepTwoRow,
        setData: (data: StepTwoRow) => node.setData(data)
      })
    })
    return selectedNodes
  }

  function assignCreateBuyerPIC() {
    if (!createCanAssign.value) return
    const selectedNodes = collectCreateSelectedStepTwoNodes()
    if (!selectedNodes.length) {
      toast.add({ title: t('quotation.noProductSelected'), description: t('quotation.assignHint'), color: 'warning', icon: 'i-lucide-triangle-alert' })
      return
    }
    const assigneeName = createSelectedBuyerName.value
    const assigneeUserId = createSelectedBuyerUserId.value
    if (!assigneeName || !assigneeUserId) {
      toast.add({ title: t('quotation.assigneeMapError'), description: t('quotation.assigneeMapErrorDesc'), color: 'warning', icon: 'i-lucide-triangle-alert' })
      return
    }
    if (!createShowAssigneeColumn.value) createShowAssigneeColumn.value = true
    selectedNodes.forEach((node) => {
      const updatedRow = normalizeStepTwoRow({
        ...node.data,
        assignee_name: assigneeName,
        assignee_user_id: assigneeUserId
      })
      node.setData(updatedRow)
      createAssignedRowsById.value.set(buildRowIdKey(updatedRow.arr_row_id_pr), updatedRow)
    })
    const api = createGroupGridApi.value
    if (api && !api.isDestroyed()) {
      api.refreshCells({ force: true })
      api.deselectAll()
    }
    updateCreateAssignedRowsCount()
    createShowAssigneeColumn.value = createAssignedRowsCount.value > 0
    createSelectedRowsCount.value = 0
    toast.add({
      title: t('quotation.assignSuccess'),
      description: t('quotation.assignSuccessDesc', { name: assigneeName, count: selectedNodes.length }),
      color: 'success',
      icon: 'i-lucide-circle-check'
    })
  }

  function onCreateGroupSelectionChanged(event: { api: GridApi }) {
    let count = 0
    for (const row of event.api.getSelectedRows() as StepTwoRow[]) {
      if (row) count++
    }
    createSelectedRowsCount.value = count

    if (createPreviousSelectedRowsCount.value === 0 && count > 0) {
      createBuyerPIC.value = undefined
      createAssigneeSelectKey.value += 1
    }
    createPreviousSelectedRowsCount.value = count
  }

  function buildStepTwoRequestItems(rows: StepTwoRow[]): StepTwoRequestItemPayload[] {
    return rows
      .map(row => normalizeStepTwoRow(row))
      .filter(row => hasRequiredItemData(row))
      .map(row => ({
        arr_row_id_pr: normalizeRowIdList(row.arr_row_id_pr)
      }))
  }

  function buildStepTwoRequests(groupedRows: Map<number, StepTwoRow[]>): StepTwoRequestPayload[] {
    return Array.from(groupedRows.entries())
      .map(([assigneeUserId, rows]) => ({
          person_in_charge_user_id: Number(assigneeUserId),
        items: buildStepTwoRequestItems(rows)
      }))
      .filter(request => request.items.length > 0)
  }

  /** @returns true when the requests were created (caller closes the wizard). */
  async function submitCreateQuotationRequests(): Promise<boolean> {
    if (!createCanSubmit.value || createSubmitting.value) return false
    if (!auth.user.value?.id) return false

    const grouped = new Map<number, StepTwoRow[]>()
    for (const row of createAssignedRowsById.value.values()) {
      const normalizedRow = normalizeStepTwoRow(row)
      if (!normalizedRow.assignee_user_id) continue
      const current = grouped.get(normalizedRow.assignee_user_id) ?? []
      current.push(normalizedRow)
      grouped.set(normalizedRow.assignee_user_id, current)
    }

    if (!grouped.size) {
      toast.add({ title: t('quotation.noAssignmentData'), description: t('quotation.createFirstHint'), color: 'warning', icon: 'i-lucide-triangle-alert' })
      return false
    }

    const requests = buildStepTwoRequests(grouped)

    if (!requests.length) {
      toast.add({ title: t('quotation.createMissingRequiredItemData'), color: 'error', icon: 'i-lucide-circle-alert' })
      return false
    }

    createSubmitting.value = true
    try {
      const res = await quotationApi.createStepTwoRequests(requests)
      toast.add({
        title: res.message || t('quotation.successGeneric'),
        description: t('quotation.createSuccessDesc', { count: requests.length }),
        color: 'success',
        icon: 'i-lucide-circle-check'
      })
      handleQuotationChanged()
      // Closing the modal resets the wizard via the grid's form reset.
      return true
    } catch (err: unknown) {
      toast.add({ title: getApiErrorDisplay(err), color: 'error', icon: 'i-lucide-circle-alert' })
      return false
    } finally {
      createSubmitting.value = false
    }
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
    return STATUS_BADGE_COLOR[normalizeQuotationStatus(status)] ?? 'neutral'
  }

  const completeTargetRequestId = ref<number | null>(null)
  const completingRequest = ref(false)
  const editGridApi = shallowRef<GridApi | null>(null)
  const editLoading = ref(false)
  const editError = ref<string | null>(null)
  const editForm = ref<Record<string, string>>({})
  const editFieldErrors = ref<Record<string, string>>({})
  const deletingItems = ref(false)
  const editEmployeeOptions = ref<EmployeeOption[]>([])
  const editEmployeeLoading = ref(false)
  const selectedPersonInChargeId = ref<number>()
  const supplierNameCache = ref<Record<string, string>>({})
  const supplierNameLoadingMap = ref<Record<string, boolean>>({})
  const supplierPickerOpen = ref(false)
  const supplierPickerSearch = ref('')
  const supplierPickerRows = ref<SupplierCompanyLookupItem[]>([])
  const supplierSuggestions = ref<SupplierSuggestion[]>([])
  const supplierPickerLoading = ref(false)
  const supplierPickerDraftTaxNos = ref<string[]>([])
  const supplierPickerPage = ref(1)
  const supplierPickerLastPage = ref(1)
  const supplierPickerPageSize = 50
  const supplierPickerMountRef = ref<HTMLElement | null>(null)
  const supplierPickerEditingItemIds = ref<number[]>([])
  const supplierPickerBulkMode = ref(false)
  const supplierPickerShowProductTooltips = ref(false)
  const supplierPickerInitialUnion = ref<string[]>([])
  const supplierPickerProductLabelById = ref<Record<number, string>>({})
  const supplierPickerTaxNoToProductLabels = ref<Record<string, string[]>>({})
  const editItemsSelectedCount = ref(0)
  const editItemsSelectedCancellableCount = ref(0)
  const editItemsSelectedDeletableCount = ref(0)
  const addItemsDrawerOpen = ref(false)
  const addItemsFilters = reactive({
    dateRange: null as DateRangeValue,
    productGroup: [] as string[],
    manufacturer: [] as string[]
  })
  const addItemsGridApi = shallowRef<GridApi | null>(null)
  const addItemsGridLoading = ref(false)
  const addItemsGridInitialized = ref(false)
  const addItemsSelectedCount = ref(0)
  const addItemsSubmitting = ref(false)
  const addItemsFieldErrors = ref<{
    dateRange?: string
    productGroup?: string
    manufacturer?: string
    items?: string
  }>({})
  const addItemsDateRange = ref<SelectedDateRange | null>(null)
  const addItemsItemGroupCodes = ref<string[]>([])
  const addItemsManufacturerCodes = ref<string[]>([])
  const addItemsRowSelection = computed(() => ({
    mode: 'multiRow' as const,
    isRowSelectable: (node: { data?: StepTwoSourceRow | StepTwoRow | null }) => {
      if (!node.data) return false
      return hasRequiredItemData(normalizeStepTwoRow(node.data))
    }
  }))

  function clearAddItemsSelection() {
    const api = addItemsGridApi.value
    if (api && !api.isDestroyed()) {
      api.deselectAll()
    }
    addItemsSelectedCount.value = 0
    syncAddItemsFieldErrors()
  }
  const supplierTaxNosByItemId = ref<Record<number, string[]>>({})
  const lockedSupplierTaxNosByItemId = ref<Record<number, string[]>>({})

  type EditBaseline = {
    personInChargeUserId?: number
    expiredDate: string
    supplierAssignments: Record<number, string[]>
    activeItemIds: number[]
  }

  const editBaseline = ref<EditBaseline>({
    personInChargeUserId: undefined,
    expiredDate: '',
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
  const canEditSuppliers = computed(() => rfqItemCanAssignSupplier(requestStatus.value))
  const canRemoveSupplierAssignment = computed(() => rfqCanRemoveSupplierAssignment(requestStatus.value))
  const showItemsActionsColumn = computed(() => rfqItemShowActionsColumn(requestStatus.value))

  const editItemsRowSelection = computed(() => {
    if (!canEditSuppliers.value) return undefined
    return {
      mode: 'multiRow' as const,
      isRowSelectable: (node: { data?: QuotationRequestItemRow | null }) => {
        const row = node.data
        if (!row) return false
        return normalizeQuotationStatus(row.status) !== 'cancelled'
      }
    }
  })
  const canSaveRequest = computed(() => rfqCanSave(requestStatus.value))
  const isViewOnlyMode = computed(() => rfqIsViewOnlyEditor(requestStatus.value))
  const rfqExpiredDate = computed(() => editForm.value.expired_date)
  const rfqSavedExpiredDate = computed(() => editBaseline.value.expiredDate)
  const isExpiredDateEditable = computed(() =>
    rfqCanExtendDeadline(requestStatus.value, rfqSavedExpiredDate.value)
  )
  const isPersonInChargeEditable = computed(() => requestStatus.value === 'draft')
  const canCompleteRequest = computed(() =>
    rfqCanCompleteFromEdit(requestStatus.value, editForm.value.can_complete, rfqSavedExpiredDate.value)
  )
  const showCompleteBlockedHint = computed(() =>
    rfqShowCompleteBlockedHint(requestStatus.value, editForm.value.can_complete)
  )
  const canSendRfq = computed(() => rfqCanSend(requestStatus.value))
  const canCancelRfq = computed(() => rfqCanCancel(requestStatus.value))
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

  const hasSupplierAssignmentChanges = computed(() => {
    if (!canEditSuppliers.value) return false
    return !supplierAssignmentMapsEqual(
      editBaseline.value.supplierAssignments,
      currentSupplierAssignments.value
    )
  })

  const hasUnsavedEditableChanges = computed(() =>
    hasPersonInChargeChanges.value
    || hasExpiredDateChanges.value
    || hasSupplierAssignmentChanges.value
  )

  const showUpdateButton = computed(() =>
    canSaveRequest.value && hasUnsavedEditableChanges.value
  )

  const rfqReadyToSend = computed(() => {
    if (!canSendRfq.value) return false
    const { activeItemIds, supplierAssignments } = editBaseline.value
    if (activeItemIds.length === 0) return false
    // Partial send: at least one line with a supplier; the rest can be assigned + sent later.
    return activeItemIds.some(itemId =>
      normalizeSupplierTaxNoList(supplierAssignments[itemId]).length > 0
    )
  })

  const sendRfqUnassignedCount = computed(() => {
    const { activeItemIds, supplierAssignments } = editBaseline.value
    return activeItemIds.filter(itemId =>
      normalizeSupplierTaxNoList(supplierAssignments[itemId]).length === 0
    ).length
  })

  const canShowSendRfq = computed(() =>
    canSendRfq.value && rfqReadyToSend.value && !hasUnsavedEditableChanges.value
  )

  const showEditModalFooter = computed(() =>
    canCancelRfq.value
    || canShowSendRfq.value
    || canCompleteRequest.value
    || showUpdateButton.value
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
    if (!id) return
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
      handleQuotationChanged()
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
      handleQuotationChanged()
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

  const quotationsTabGridRef = ref<{
    openFormModal: (mode: 'create' | 'edit', row?: unknown) => void
    closeFormModal: () => void
  } | null>(null)
  const quotationDetailFormOpen = ref(false)

  const canReturnQuotation = computed(() =>
    quotationDetailFormOpen.value
    && editModalCanReturnQuotation(requestStatus.value, selectedQuotation.value?.status, rfqSavedExpiredDate.value)
  )

  const canCancelQuotation = computed(() =>
    quotationDetailFormOpen.value
    && !!focusQuotation.value?.id
    && buyerQuotationCanCancel(focusQuotation.value?.status, rfqSavedExpiredDate.value)
  )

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

  type ItemsTextFieldKey
    = | 'return_reason'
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
      || colId === 'specification'
      || colId === 'invoice_item_name'
      || colId === 'manufacturer'
      || colId === 'remark'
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

  const canCancelQuotationItemLine = computed(() =>
    quotationDetailFormOpen.value
    && !!focusQuotation.value
    && buyerQuotationCanCancel(focusQuotation.value?.status, rfqSavedExpiredDate.value)
  )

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
      reloadQuotationItemsGrid()
      quotationsGridApi.value?.purgeInfiniteCache()
      await loadEditBaselineFromServer()
      void loadRfqSummary()
      handleQuotationChanged()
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

  const markedCancelRowIds = ref(new Set<number>())
  const cancelLineSubmitting = ref(false)
  const cancelReasonInputRevision = ref(0)

  function bumpCancelReasonInputRevision() {
    cancelReasonInputRevision.value += 1
  }

  function canCancelRequestLine(row: QuotationRequestItemRow | undefined): boolean {
    if (!row) return false
    return rfqItemCanCancelLine(requestStatus.value, row.status, rfqSavedExpiredDate.value)
  }

  function shouldShowEditItemCancelAction(row: QuotationRequestItemRow | undefined): boolean {
    return canCancelRequestLine(row)
  }

  function canEditCancelReason(data: QuotationRequestItemRow | undefined): boolean {
    if (!data) return false
    return markedCancelRowIds.value.has(Number(data.id))
  }

  const cancelReasonModalOpen = ref(false)
  const cancelReasonModalTargetIds = ref<number[]>([])
  const cancelReasonModalRow = ref<QuotationRequestItemRow | null>(null)
  const cancelReasonDraft = ref('')

  const cancelReasonModalEditable = computed(() => cancelReasonModalTargetIds.value.length > 0)

  function isCancelReasonClickable(row: QuotationRequestItemRow | undefined): boolean {
    if (!row) return false
    if (canEditCancelReason(row)) return true
    return resolveEditItemCancelReason(row) !== ''
  }

  function formatCancelReasonCellValue(row?: QuotationRequestItemRow): string {
    const text = resolveEditItemCancelReason(row).trim()
    if (text) {
      return text.length > 48 ? `${text.slice(0, 48)}…` : text
    }
    if (canEditCancelReason(row)) {
      return t('supplierPortal.textFieldClickToEdit')
    }
    return ''
  }

  function cancelReasonCellClass() {
    return (params: { data?: QuotationRequestItemRow }) => {
      const classes = ['qr-return-reason-cell']
      if (isCancelReasonClickable(params.data)) {
        classes.push('qr-return-reason-cell--clickable')
      }
      if (resolveEditItemCancelReason(params.data)) {
        classes.push('qr-return-reason-cell--filled')
      } else if (canEditCancelReason(params.data)) {
        classes.push('qr-return-reason-cell--placeholder')
      }
      return classes
    }
  }

  function openCancelReasonForIds(itemIds: number[], opts?: { force?: boolean }) {
    const uniqueIds = Array.from(new Set(itemIds.filter(id => Number.isInteger(id) && id > 0)))
    if (uniqueIds.length === 0) return

    const api = editGridApi.value
    if (!api || api.isDestroyed()) return

    const rowsById = new Map<number, QuotationRequestItemRow>()
    api.forEachNode((node) => {
      const row = node.data as QuotationRequestItemRow | undefined
      const id = Number(row?.id ?? 0)
      if (row && uniqueIds.includes(id)) rowsById.set(id, row)
    })

    if (uniqueIds.length === 1 && !opts?.force) {
      const row = rowsById.get(uniqueIds[0]!)
      if (!row) return
      if (canEditCancelReason(row)) {
        openCancelReasonForIds(uniqueIds, { force: true })
        return
      }
      const text = resolveEditItemCancelReason(row)
      if (!text) return
      cancelReasonModalTargetIds.value = []
      cancelReasonModalRow.value = row
      cancelReasonDraft.value = text
      cancelReasonModalOpen.value = true
      return
    }

    const next = new Set(markedCancelRowIds.value)
    for (const id of uniqueIds) next.add(id)
    markedCancelRowIds.value = next
    cancelReasonModalTargetIds.value = uniqueIds
    cancelReasonModalRow.value = rowsById.get(uniqueIds[0]!) ?? null
    cancelReasonDraft.value = ''
    cancelReasonModalOpen.value = true
    bumpCancelReasonInputRevision()
    api.refreshCells({ columns: ['cancel_reason', 'actions'], force: true })
    refreshEditItemsActionsColumn()
  }

  function closeCancelReasonModal() {
    const targets = [...cancelReasonModalTargetIds.value]
    cancelReasonModalOpen.value = false
    cancelReasonModalRow.value = null
    cancelReasonDraft.value = ''
    cancelReasonModalTargetIds.value = []
    if (targets.length === 0) return

    const next = new Set(markedCancelRowIds.value)
    for (const id of targets) next.delete(id)
    markedCancelRowIds.value = next
    bumpCancelReasonInputRevision()
    editGridApi.value?.refreshCells({ columns: ['cancel_reason', 'actions'], force: true })
    refreshEditItemsActionsColumn()
  }

  async function saveCancelReasonModal() {
    const ids = cancelReasonModalTargetIds.value
    const reason = cancelReasonDraft.value.trim()
    if (ids.length === 0) {
      closeCancelReasonModal()
      return
    }
    if (!reason || cancelLineSubmitting.value) return

    cancelLineSubmitting.value = true
    try {
      const res = await quotationApi.cancelQuotationRequestItems(ids, reason)
      toast.add({
        title: res.message || t('quotation.cancelLineSuccess'),
        color: 'success',
        icon: 'i-lucide-circle-check'
      })
      markedCancelRowIds.value = new Set()
      cancelReasonModalOpen.value = false
      cancelReasonModalRow.value = null
      cancelReasonDraft.value = ''
      cancelReasonModalTargetIds.value = []
      bumpCancelReasonInputRevision()
      clearEditItemsSelection()
      editGridApi.value?.purgeInfiniteCache()
      await loadEditBaselineFromServer()
      void loadRfqSummary()
      handleQuotationChanged()
    } catch (err: unknown) {
      toast.add({
        title: getApiErrorDisplay(err),
        color: 'error',
        icon: 'i-lucide-circle-alert'
      })
    } finally {
      cancelLineSubmitting.value = false
    }
  }

  function markCancelForRow(row: QuotationRequestItemRow) {
    const id = Number(row.id)
    if (!Number.isInteger(id) || id < 1 || !canCancelRequestLine(row)) return
    openCancelReasonForIds([id], { force: true })
  }

  function clearMarkedCancelRows() {
    markedCancelRowIds.value = new Set()
    bumpCancelReasonInputRevision()
    editGridApi.value?.refreshCells({ columns: ['cancel_reason', 'actions'], force: true })
    refreshEditItemsActionsColumn()
  }

  function onEditItemsCellClicked(event: CellClickedEvent<QuotationRequestItemRow>) {
    const colId = String(event.colDef.colId ?? event.colDef.field ?? '')
    const row = event.data
    if (!row) return
    if (openItemQuotesFromCell(event)) return
    if (colId !== 'cancel_reason') return
    openCancelReasonForIds([Number(row.id)])
  }

  const ITEM_QUOTES_CLICK_COLUMNS = new Set(['item_code', 'item_name', ITEM_QUOTES_COL_ID])
  const ITEM_QUOTES_CELL_CLASS = 'cursor-pointer text-primary hover:underline'
  const itemQuotesOpen = ref(false)
  const itemQuotesRow = ref<QuotationRequestItemRow | null>(null)
  const itemQuotesInfo = computed(() => {
    const row = itemQuotesRow.value
    const qty = row?.quantity != null && row.quantity !== '' ? `${t('itemSupplierQuotes.quantity')}: ${formatNumber(row.quantity as number | string)} ${row.unit ?? ''}`.trim() : ''
    return { code: String(row?.item_code ?? ''), name: String(row?.item_name || row?.specifications || ''), meta: qty }
  })

  /** Opens the supplier-quotes modal when an item code/name cell is clicked (edit grid + list quick view). */
  function openItemQuotesFromCell(event: CellClickedEvent<QuotationRequestItemRow>): boolean {
    const colId = String(event.colDef.colId ?? event.colDef.field ?? '')
    if (!event.data || !ITEM_QUOTES_CLICK_COLUMNS.has(colId)) return false
    itemQuotesRow.value = event.data
    itemQuotesOpen.value = true
    return true
  }
  function loadItemQuotes() {
    return quotationApi.getItemSupplierQuotes(Number(itemQuotesRow.value?.id)).then(res => res.data)
  }

  type EditTabValue = 'request_items' | 'evaluation'

  const editTabs = computed<TabsItem[]>(() => [
    { label: t('quotation.tabProductsAndSuppliers'), value: 'request_items', icon: rfqEditTabIcon('request_items') },
    { label: t('quotation.tabRelatedQuotations'), value: 'evaluation', icon: 'i-lucide-file-stack' }
  ])
  const activeEditTab = ref<EditTabValue>('request_items')
  const tabContentRef = ref<HTMLElement | null>(null)
  let lastTabScrollTop = 0

  watch(activeEditTab, async (tab) => {
    const el = tabContentRef.value
    if (el) lastTabScrollTop = el.scrollTop
    await nextTick()
    if (el) el.scrollTop = lastTabScrollTop
    if (tab === 'request_items') {
      syncEditItemsGridContext()
    }
  })

  const quotationsGridApi = shallowRef<GridApi | null>(null)
  const quotationsError = ref<string | null>(null)

  const selectedQuotation = ref<SupplierQuotationRow | null>(null)

  const focusQuotation = computed(() => selectedQuotation.value)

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

  const focusSupplierLabel = computed(() => {
    const q = focusQuotation.value
    if (!q) return '—'
    return String(q.supplier_name ?? '').trim() || '—'
  })

  const focusCurrencyLabel = computed(() => {
    const q = focusQuotation.value
    if (!q?.currency_code) return '—'
    const name = String(q.currency_name ?? q.currency_code ?? '').trim() || '—'
    const amount = q.currency_rate
    if (amount == null || amount === '') return name
    return `${name} (${t('supplierPortal.currencyRateLabel')}: ${formatNumber(amount)})`
  })

  const focusQuoterLabel = computed(() => {
    const q = focusQuotation.value
    if (!q) return '—'
    return String(q.responder_username ?? '').trim() || '—'
  })

  const quotationExpiredDateDraft = ref('')
  const quotationExpiredBaseline = ref('')

  const isQuotationExpiredDateEditable = computed(() =>
    quotationDetailFormOpen.value
    && !!focusQuotation.value
    && buyerQuotationCanExtendDeadline(focusQuotation.value.status, rfqSavedExpiredDate.value)
  )

  const hasQuotationExpiredDateChanges = computed(() => {
    if (!isQuotationExpiredDateEditable.value) return false
    return normalizeDateForApi(quotationExpiredDateDraft.value) !== quotationExpiredBaseline.value
  })

  /** Hạn cứng RFQ — ngày hiệu lực báo giá không được vượt quá. */
  const quotationExpiredMaxIso = computed(() =>
    coerceQuotationItemIsoDate(
      editForm.value.expired_date
      || focusQuotation.value?.quotation_request_expired_date
      || rfqSavedExpiredDate.value
    )
  )

  const showQuotationExpiredUpdateButton = computed(() =>
    hasQuotationExpiredDateChanges.value || hasQuotationItemProductChanges.value || hasQuotationItemDateChanges.value
  )

  const quotationItemsGridApi = shallowRef<GridApi | null>(null)
  const quotationItemsError = ref<string | null>(null)

  /** Nháp: sửa mã hàng + ngày. Sau gửi (pending_response/returned/pending_evaluation, RFQ chưa hết hạn): chỉ sửa ngày. */
  const canEditQuotationItemEstimatedDate = computed(() => {
    const status = focusQuotation.value?.status
    if (normalizeQuotationStatus(status) === 'draft') return true
    return buyerQuotationCanExtendDeadline(status, rfqSavedExpiredDate.value)
  })

  const canEditQuotationItemCodeField = computed(() =>
    normalizeQuotationStatus(focusQuotation.value?.status) === 'draft'
  )

  /** Hiện nút chỉnh sửa dòng khi được phép sửa ngày cần báo giá. */
  const canEditQuotationItemProduct = computed(() => canEditQuotationItemEstimatedDate.value)

  /**
   * Estimated quotation date bounds:
   * - draft quotation: quotation_requests.request_date .. quotation_requests.expired_date
   * - otherwise: quotation_requests.request_date .. quotations.expired_date
   */
  const quotationItemEstimatedDateBounds = computed(() => {
    const q = focusQuotation.value
    const isDraft = normalizeQuotationStatus(q?.status) === 'draft'
    const min = coerceQuotationItemIsoDate(q?.request_date ?? editForm.value.request_date)
    const max = isDraft
      ? coerceQuotationItemIsoDate(
          editForm.value.expired_date || q?.quotation_request_expired_date
        )
      : coerceQuotationItemIsoDate(
          quotationExpiredDateDraft.value || q?.expired_date
        )
    return {
      min: min || undefined,
      max: max || undefined
    }
  })

  function coerceQuotationItemIsoDate(value: unknown): string {
    if (value == null || value === '') return ''

    if (value instanceof Date && !Number.isNaN(value.getTime())) {
      const y = value.getFullYear()
      const m = String(value.getMonth() + 1).padStart(2, '0')
      const d = String(value.getDate()).padStart(2, '0')
      return `${y}-${m}-${d}`
    }

    const input = String(value).trim()
    const isoPrefix = input.match(/^(\d{4})-(\d{2})-(\d{2})/)
    if (isoPrefix) {
      return `${isoPrefix[1]}-${isoPrefix[2]}-${isoPrefix[3]}`
    }

    // vi display often uses dd/mm/yyyy
    const dmy = input.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/)
    if (dmy) {
      const day = dmy[1].padStart(2, '0')
      const month = dmy[2].padStart(2, '0')
      return `${dmy[3]}-${month}-${day}`
    }

    return normalizeDateForApi(value)
  }

  function isQuotationItemEstimatedDateInBounds(date: string): boolean {
    const next = coerceQuotationItemIsoDate(date)
    if (!next) return false
    const { min, max } = quotationItemEstimatedDateBounds.value
    if (min && next < min) return false
    if (max && next > max) return false
    return true
  }

  function estimatedQuotationDateOutOfRangeMessage(): string {
    const { min, max } = quotationItemEstimatedDateBounds.value
    return t('quotation.estimatedQuotationDateOutOfRange', {
      min: formatDate(min) || min || '—',
      max: formatDate(max) || max || '—'
    })
  }

  /** Mã hàng chỉ sửa khi báo giá nháp và dòng đang bật chế độ chỉnh sửa. */
  function canEditQuotationItemCode(row: QuotationItemForReply | null | undefined): boolean {
    const id = Number(row?.id)
    return id > 0
      && canEditQuotationItemCodeField.value
      && editEnabledQuotationItemIds.value.has(id)
  }

  function canEditQuotationItemDateCell(row: QuotationItemForReply | null | undefined): boolean {
    const id = Number(row?.id)
    return id > 0
      && canEditQuotationItemEstimatedDate.value
      && editEnabledQuotationItemIds.value.has(id)
  }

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
    const rowId = Number(row.id)
    if (!(rowId > 0) || editEnabledQuotationItemIds.value.has(rowId)) return
    const next = new Set(editEnabledQuotationItemIds.value)
    next.add(rowId)
    editEnabledQuotationItemIds.value = next

    const nextSnapshots = new Map(quotationItemProductSnapshots.value)
    nextSnapshots.set(rowId, {
      request_item_code: row.request_item_code,
      item_name: row.item_name,
      request_item_group_code: row.request_item_group_code,
      item_group_name: row.item_group_name,
      unit: row.unit,
      request_pakd_estimated_quotation_date: row.request_pakd_estimated_quotation_date
    })
    quotationItemProductSnapshots.value = nextSnapshots

    quotationItemsGridApi.value?.refreshCells({
      columns: ['request_item_code', 'request_pakd_estimated_quotation_date', 'actions'],
      force: true
    })
  }

  function disableQuotationItemProductEdit(row: QuotationItemForReply) {
    const rowId = Number(row.id)
    if (!(rowId > 0) || !editEnabledQuotationItemIds.value.has(rowId)) return

    const snapshot = quotationItemProductSnapshots.value.get(rowId)
    if (snapshot) {
      Object.assign(row, snapshot)
    }

    const nextEnabled = new Set(editEnabledQuotationItemIds.value)
    nextEnabled.delete(rowId)
    editEnabledQuotationItemIds.value = nextEnabled

    const nextSnapshots = new Map(quotationItemProductSnapshots.value)
    nextSnapshots.delete(rowId)
    quotationItemProductSnapshots.value = nextSnapshots

    if (pendingQuotationItemProductChanges.value.has(rowId)) {
      const nextPending = new Map(pendingQuotationItemProductChanges.value)
      nextPending.delete(rowId)
      pendingQuotationItemProductChanges.value = nextPending
    }
    if (pendingQuotationItemDateChanges.value.has(rowId)) {
      const nextPendingDates = new Map(pendingQuotationItemDateChanges.value)
      nextPendingDates.delete(rowId)
      pendingQuotationItemDateChanges.value = nextPendingDates
    }

    quotationItemsGridApi.value?.refreshCells({
      columns: [
        'request_item_code', 'request_item_group_code', 'item_group_name', 'item_name', 'unit',
        'request_pakd_estimated_quotation_date', 'actions'
      ],
      force: true
    })
  }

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

  function openItemPickerForRow(row: QuotationItemForReply) {
    if (!canEditQuotationItemCode(row)) return
    itemPickerEditingItemId.value = row.id
    itemPickerCurrentCode.value = String(row.request_item_code ?? '').trim()

    itemPickerSearch.value = ''
    itemPickerPage.value = 1
    itemPickerLastPage.value = 1
    itemPickerRows.value = []

    itemPickerOpen.value = true
    void fetchItemsForPicker('', 'reset')
  }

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

  function resetQuotationTabsState() {
    activeEditTab.value = 'request_items'
    quotationsError.value = null
    quotationItemsError.value = null
    quotationDetailFormOpen.value = false
    quotationsTabGridRef.value?.closeFormModal()
    selectedQuotation.value = null
    quotationExpiredDateDraft.value = ''
    quotationExpiredBaseline.value = ''
    quotationsGridApi.value = null
    quotationItemsGridApi.value = null
    editEnabledQuotationItemIds.value = new Set()
    quotationItemProductSnapshots.value = new Map()
    pendingQuotationItemProductChanges.value = new Map()
    pendingQuotationItemDateChanges.value = new Map()
    clearMarkedReturnRows()
    clearMarkedCancelRows()
    clearMarkedQuotationItemCancelRows()
    closeQuotationItemCancelReasonModal()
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
        return quotationApi.listAllQuotations(payload)
      },
      undefined,
      (err) => {
        quotationsError.value = getApiErrorDisplay(err)
      }
    )
  }

  function onQuotationsGridReady(params: GridReadyEvent) {
    quotationsGridApi.value = params.api
    if (editRequestId.value) {
      params.api.setGridOption('datasource', createQuotationsDatasource(editRequestId.value))
    }
  }

  function createQuotationItemsDatasource(quotationId: number): IDatasource {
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
        return quotationApi.listQuotationItems(quotationId, payload)
      },
      undefined,
      (err) => {
        quotationItemsError.value = getApiErrorDisplay(err)
      }
    )
  }

  function onQuotationItemsGridReady(params: GridReadyEvent) {
    quotationItemsGridApi.value = params.api
    params.api.addEventListener('cellClicked', onQuotationItemsCellClicked)
    reloadQuotationItemsGrid()
  }

  function reloadQuotationItemsGrid() {
    const qid = selectedQuotation.value?.id
    if (!qid || !quotationItemsGridApi.value) return
    quotationItemsGridApi.value.purgeInfiniteCache()
    quotationItemsGridApi.value.setGridOption('datasource', createQuotationItemsDatasource(qid))
  }

  function applyQuotationDetailRow(row: SupplierQuotationRow) {
    selectedQuotation.value = row
    quotationDetailFormOpen.value = true
    clearMarkedReturnRows()
    clearMarkedQuotationItemCancelRows()
    syncQuotationExpiredBaseline()
    void nextTick(() => reloadQuotationItemsGrid())
  }

  function onQuotationDetailFormClosed() {
    quotationDetailFormOpen.value = false
    returnReasonModalOpen.value = false
    onItemsTextModalClosed()
    clearMarkedReturnRows()
    clearMarkedQuotationItemCancelRows()
    closeQuotationItemCancelReasonModal()
    selectedQuotation.value = null
    quotationExpiredDateDraft.value = ''
    quotationExpiredBaseline.value = ''
    delete editFieldErrors.value.quotation_expired_date
    quotationItemsError.value = null
  }

  function getQuotationRowStatus(row: SupplierQuotationRow): string {
    return normalizeQuotationStatus(row.status)
  }

  function openEvaluationTabCancelQuotationModal(row: SupplierQuotationRow) {
    const id = row.id
    if (!id || !buyerQuotationCanCancel(getQuotationRowStatus(row))) return
    selectedQuotation.value = row
    cancelQuotationReason.value = ''
    cancelQuotationModalOpen.value = true
  }

  function getRelatedQuotationRowId(params: { data?: SupplierQuotationRow }): string {
    return params.data?.id != null ? String(params.data.id) : ''
  }

  function getQuotationItemRowId(params: { data?: QuotationItemForReply }): string {
    return params.data?.id != null ? String(params.data.id) : ''
  }

  const quotationsColumnDefs = computed<ColDef<SupplierQuotationRow>[]>(() => {
    void intlLocale.value
    return [
      {
        field: 'quotation_code',
        headerName: colLabel('quotation_code'),
        headerTooltip: colLabel('quotation_code'),
        tooltipValueGetter: ({ value }) => String(value ?? '')
      },
      quotationStatusColDef<SupplierQuotationRow>('status', colLabel('status'), t),
      {
        field: 'supplier_name',
        headerName: colLabel('company_name'),
        headerTooltip: colLabel('company_name'),
        valueGetter: ({ data }) => String(data?.supplier_name ?? '').trim() || '',
        tooltipValueGetter: ({ data }) => String(data?.supplier_name ?? '').trim() || ''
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
    ]
  })

  const quotationsTabGridActions = computed<AgGridActionsConfig>(() => ({
    edit: {
      tooltip: t('common.viewDetail'),
      show: row => buyerQuotationCanViewDetail(getQuotationRowStatus(row as SupplierQuotationRow)),
      size: 'fullscreen',
      onClick: row => applyQuotationDetailRow(row as SupplierQuotationRow)
    },
    delete: {
      icon: 'i-lucide-ban',
      tooltip: t('quotation.actionCancelQuotation'),
      color: 'warning',
      message: t('quotation.cancelQuotationListPopoverHint'),
      show: row => buyerQuotationCanCancel(getQuotationRowStatus(row as SupplierQuotationRow), rfqSavedExpiredDate.value),
      onConfirm: row => openEvaluationTabCancelQuotationModal(row as SupplierQuotationRow)
    },
    extraActions: [{
      key: 'download-template-vi',
      icon: 'i-lucide-file-down',
      tooltip: t('quotation.downloadTemplateViTooltip'),
      // Only while the supplier can still answer: the template holds just the lines open for a reply.
      show: row => ['pending_response', 'returned'].includes(getQuotationRowStatus(row as SupplierQuotationRow)),
      onClick: row => void downloadQuotationTemplate(row as SupplierQuotationRow, 'vi')
    }, {
      key: 'download-template-en',
      icon: 'i-lucide-languages',
      tooltip: t('quotation.downloadTemplateEnTooltip'),
      show: row => ['pending_response', 'returned'].includes(getQuotationRowStatus(row as SupplierQuotationRow)),
      onClick: row => void downloadQuotationTemplate(row as SupplierQuotationRow, 'en')
    }]
  }))

  async function downloadQuotationTemplate(row: SupplierQuotationRow, lang: 'vi' | 'en') {
    try {
      saveQuotationTemplate(await quotationApi.downloadQuotationTemplate(row.id, lang), row.quotation_request_code || editForm.value.code, lang)
    } catch (err: unknown) {
      toast.add({ title: getApiErrorDisplay(err) || t('quotation.downloadTemplateFailed'), color: 'error', icon: 'i-lucide-circle-alert' })
    }
  }

  const quotationItemsGridActions = computed<AgGridActionsConfig>(() => {
    const extraActions: NonNullable<AgGridActionsConfig['extraActions']> = []
    if (canEditQuotationItemProduct.value) {
      extraActions.push({
        key: 'edit-product',
        icon: 'i-lucide-pencil',
        tooltip: t('quotation.editProductTooltip'),
        color: 'primary',
        show: row => {
          const id = Number((row as QuotationItemForReply).id)
          return id > 0 && !editEnabledQuotationItemIds.value.has(id)
        },
        onClick: row => enableQuotationItemProductEdit(row as QuotationItemForReply)
      })
      extraActions.push({
        key: 'cancel-edit-product',
        icon: 'i-lucide-x',
        tooltip: t('quotation.cancelEditProductTooltip'),
        color: 'warning',
        show: row => {
          const id = Number((row as QuotationItemForReply).id)
          return id > 0 && editEnabledQuotationItemIds.value.has(id)
        },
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
        variant: 'soft',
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
    void quotationItemEstimatedDateBounds.value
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
        'request_pakd_specifications' | 'request_pakd_remark' | 'specification' | 'invoice_item_name' | 'manufacturer' | 'remark'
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
      {
        field: 'request_item_code',
        headerName: colLabel('item_code'),
        headerTooltip: colLabel('item_code'),
        ...QUOTATION_GRID_NO_SERVER_OPS,
        cellClass: (params) => (canEditQuotationItemCode(params.data) ? 'qi-editable-cell' : ''),
        onCellClicked: (params: CellClickedEvent<QuotationItemForReply>) => {
          if (params.data) openItemPickerForRow(params.data)
        },
        valueFormatter: ({ value }) => String(value ?? ''),
        tooltipValueGetter: ({ value }) => String(value ?? '')
      },
      textCol('item_name'),
      textCol('unit'),
      {
        field: 'request_pakd_estimated_quotation_date',
        headerName: colLabel('estimated_quotation_date'),
        headerTooltip: colLabel('estimated_quotation_date'),
        ...QUOTATION_GRID_NO_SERVER_OPS,
        editable: params => canEditQuotationItemDateCell(params.data),
        singleClickEdit: true,
        cellEditor: 'agDateStringCellEditor',
        // Prefer pending edits so a grid refresh cannot flash the old server date.
        valueGetter: ({ data }) => {
          const id = Number(data?.id)
          if (id > 0) {
            const pending = pendingQuotationItemDateChanges.value.get(id)
            if (pending !== undefined) return pending
          }
          return coerceQuotationItemIsoDate(data?.request_pakd_estimated_quotation_date) || null
        },
        valueFormatter: ({ value }) => formatDate(coerceQuotationItemIsoDate(value)) || '',
        cellEditorParams: (editorParams: { data?: QuotationItemForReply }) => {
          const { min, max } = quotationItemEstimatedDateBounds.value
          const minLabel = formatDate(min) || min || '—'
          const maxLabel = formatDate(max) || max || '—'
          const itemId = Number(editorParams.data?.id)
          const sourceIso = (itemId > 0
            ? pendingQuotationItemDateChanges.value.get(itemId)
            : undefined)
            ?? coerceQuotationItemIsoDate(editorParams.data?.request_pakd_estimated_quotation_date)
          return {
            // Do not set native min/max: browsers clear/reject out-of-range values and
            // surface a generic "required" message instead of our range error.
            getValidationErrors: (params: { value?: string | Date | null }) => {
              const next = coerceQuotationItemIsoDate(params.value)

              // Empty is common while the native date picker is open — never treat it as
              // invalid here or AG Grid refuses to commit and blocks other rows.
              if (!next || next === sourceIso) {
                return null
              }
              if (!isQuotationItemEstimatedDateInBounds(next)) {
                return [t('quotation.estimatedQuotationDateOutOfRange', { min: minLabel, max: maxLabel })]
              }
              return null
            }
          }
        },
        cellClass: (params) => (canEditQuotationItemDateCell(params.data) ? 'qi-editable-cell' : ''),
        tooltipValueGetter: ({ value, data }) => {
          const iso = coerceQuotationItemIsoDate(value ?? data?.request_pakd_estimated_quotation_date)
          const formatted = formatDate(iso) || ''
          if (canEditQuotationItemDateCell(data)) {
            const { min, max } = quotationItemEstimatedDateBounds.value
            if (min || max) {
              if (iso && !isQuotationItemEstimatedDateInBounds(iso)) {
                return estimatedQuotationDateOutOfRangeMessage()
              }
              const hint = t('quotation.estimatedQuotationDateRangeHint', {
                min: formatDate(min) || min || '—',
                max: formatDate(max) || max || '—'
              })
              return formatted ? `${formatted}\n${hint}` : hint
            }
          }
          return formatted
        },
        valueSetter: (params) => {
          const itemId = Number(params.data?.id)
          if (!params.data || !(itemId > 0)) return false
          const next = coerceQuotationItemIsoDate(params.newValue)
          if (!next) return false
          if (!isQuotationItemEstimatedDateInBounds(next)) return false

          params.data.request_pakd_estimated_quotation_date = next

          const nextPending = new Map(pendingQuotationItemDateChanges.value)
          nextPending.set(itemId, next)
          pendingQuotationItemDateChanges.value = nextPending

          return true
        }
      },
      quotationStatusColDef<QuotationItemForReply>('status', colLabel('status'), t),
      detailTextCol('invoice_item_name', colLabel('invoice_item_name')),
      detailTextCol('specification', colLabel('specification')),
      detailTextCol('manufacturer', colLabel('manufacturer')),
      {
        colId: 'origin_name',
        headerName: colLabel('origin'),
        headerTooltip: colLabel('origin'),
        ...QUOTATION_GRID_NO_SERVER_OPS,
        valueGetter: ({ data }) => normalizeOriginDisplayText(data?.origin_name) || normalizeOriginDisplayText(data?.origin),
        valueFormatter: ({ value }) => normalizeOriginDisplayText(value),
        tooltipValueGetter: ({ value }) => normalizeOriginDisplayText(value)
      },
      numCol('moq', t('common.quantity')),
      numCol('unit_price_before_tax', amountLabel('columnUnitPrice')),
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
      textCol('lead_time_days'),
      {
        field: 'quote_valid_until',
        headerName: colLabel('quote_valid_until'),
        headerTooltip: colLabel('quote_valid_until'),
        ...QUOTATION_GRID_NO_SERVER_OPS,
        valueFormatter: ({ value }) => formatDate(value as string | null | undefined) || '',
        tooltipValueGetter: ({ value }) => formatDate(value as string | null | undefined) || ''
      },
      detailTextCol('remark', colLabel('remark')),
      {
        colId: 'cancel_reason',
        headerName: colLabel('cancel_reason'),
        headerTooltip: colLabel('cancel_reason'),
        ...QUOTATION_GRID_NO_SERVER_OPS,
        cellClass: quotationItemCancelReasonCellClass(),
        valueFormatter: ({ data }) => formatQuotationItemCancelReasonCellValue(data),
        tooltipValueGetter: ({ data }) => resolveQuotationItemCancelReason(data)
      },
      {
        field: 'no_quote_reason',
        headerName: t('quotation.columnNoQuoteReasonInternal'),
        headerTooltip: t('quotation.columnNoQuoteReasonInternal'),
        ...QUOTATION_GRID_NO_SERVER_OPS,
        cellClass: itemsTextFieldCellClass('no_quote_reason'),
        valueFormatter: ({ value, data }) => formatItemsTextCellValue(value, 'no_quote_reason', data),
        tooltipValueGetter: ({ value }) => String(value ?? '')
      },
      {
        field: 'return_reason',
        headerName: t('quotation.columnReturnReason'),
        headerTooltip: t('quotation.columnReturnReason'),
        ...QUOTATION_GRID_NO_SERVER_OPS,
        cellClass: itemsTextFieldCellClass('return_reason'),
        valueFormatter: ({ value, data }) => formatItemsTextCellValue(value, 'return_reason', data),
        tooltipValueGetter: ({ value }) => String(value ?? '')
      }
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

  watch(supplierNameCache, () => {
    const api = editGridApi.value
    if (api && !api.isDestroyed()) api.refreshCells({ columns: ['assigned_suppliers'], force: true })
  })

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
        const items = result.value?.data?.items ?? []
        const matched = matchSupplierCompanyLookupItem(items, taxNo)
        if (matched?.name) nextCache[taxNo] = matched.name
      })
      supplierNameCache.value = nextCache
    } finally {
      const nextLoading = { ...supplierNameLoadingMap.value }
      for (const taxNo of missingTaxNos) delete nextLoading[taxNo]
      supplierNameLoadingMap.value = nextLoading
    }
  }

  async function preloadEditModalSupplierNames() {
    const allTaxNos = Object.values(editBaseline.value.supplierAssignments)
      .flatMap(taxNos => normalizeSupplierTaxNoList(taxNos))
    await ensureSupplierNames(Array.from(new Set(allTaxNos)))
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

  function isOverflowYScrollable(el: HTMLElement) {
    const style = getComputedStyle(el)
    return ['auto', 'scroll', 'overlay'].includes(style.overflowY)
  }

  function isScrollable(el: HTMLElement) {
    return isOverflowYScrollable(el) && el.scrollHeight > el.clientHeight + 2
  }

  function findSupplierPickerScrollEl() {
    const root = supplierPickerMountRef.value
    if (!root) return null

    const viewport = root.querySelector('[data-slot="viewport"]')
    if (viewport instanceof HTMLElement && isScrollable(viewport)) {
      return viewport
    }

    let el: HTMLElement | null = root
    while (el) {
      if (isScrollable(el)) return el
      el = el.parentElement
    }

    const listbox = root.querySelector('[role="listbox"]')
    if (listbox instanceof HTMLElement) {
      el = listbox
      while (el && el !== root) {
        if (isScrollable(el)) return el
        el = el.parentElement
      }
    }

    const candidates = Array.from(root.querySelectorAll<HTMLElement>('*'))
    return candidates.find(isScrollable) ?? null
  }

  async function setupSupplierPickerScroll() {
    await nextTick()
    await new Promise<void>((resolve) => {
      requestAnimationFrame(() => requestAnimationFrame(() => resolve()))
    })
    const scrollEl = findSupplierPickerScrollEl()
    if (!scrollEl || !supplierPickerOpen.value) {
      teardownSupplierPickerScroll()
      return
    }
    if (supplierPickerScrollEl === scrollEl) return
    teardownSupplierPickerScroll()
    supplierPickerScrollEl = scrollEl
    supplierPickerScrollEl.addEventListener('scroll', onSupplierPickerViewportScroll, { passive: true })
  }

  async function fetchSuppliersForPicker(q: string, mode: 'reset' | 'append' = 'reset') {
    const seq = ++supplierPickerFetchSeq
    const page = mode === 'append' ? supplierPickerPage.value + 1 : 1
    supplierPickerLoading.value = true
    try {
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
          void nextTick().then(() => setupSupplierPickerScroll())
        }
      }
    }
  }

  let supplierSuggestionSeq = 0

  async function loadSupplierSuggestions(itemIds: number[]) {
    const seq = ++supplierSuggestionSeq
    supplierSuggestions.value = []
    const requestId = editRequestId.value
    if (!requestId) return
    try {
      const res = await quotationApi.getSupplierSuggestions(requestId, itemIds)
      if (seq !== supplierSuggestionSeq) return
      supplierSuggestions.value = res.data ?? []
      supplierNameCache.value = {
        ...supplierNameCache.value,
        ...Object.fromEntries(supplierSuggestions.value.map(s => [supplierCompanyPickerValue(s), s.name]))
      }
    } catch {
      // Suggestions are optional: manual search still works.
    }
  }

  const supplierPickerGroups = computed<CommandPaletteGroup[]>(() => {
    const suggestions = supplierPickerSearch.value.trim() ? [] : supplierSuggestions.value
    const suggested = new Set(suggestions.map(s => supplierCompanyPickerValue(s)))
    const rows = supplierPickerRows.value.filter(r => !suggested.has(supplierCompanyPickerValue(r)))
    const seen = new Set([...suggested, ...rows.map(r => supplierCompanyPickerValue(r))])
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
    const suggestionGroup: CommandPaletteGroup[] = suggestions.length === 0
      ? []
      : [{
          id: 'suggestions',
          label: t('quotation.supplierSuggestions'),
          ignoreFilter: true,
          items: suggestions.map(s => ({
            label: s.name,
            value: supplierCompanyPickerValue(s),
            suffix: [
              ...(s.total > 1 ? [t('quotation.supplierSuggestionLines', { lines: s.lines, total: s.total })] : []),
              t(`quotation.supplierSuggestion_${s.match}`),
              ...(s.bought > 0 ? [t('quotation.supplierSuggestionBought', { count: s.bought })] : []),
              ...(s.count > 0 ? [t('quotation.supplierSuggestionAsked', { count: s.count })] : []),
              t('quotation.supplierSuggestionLast', { date: formatDate(s.last_date) })
            ].join(' · ')
          }))
        }]
    return [...suggestionGroup, {
      id: 'suppliers',
      label: suggestions.length > 0 ? t('quotation.supplierAll') : undefined,
      ignoreFilter: true,
      items: merged.map(s => ({ label: s.name, value: supplierCompanyPickerValue(s) }))
    }]
  })

  function formatSupplierPickerProductLabel(row: QuotationRequestItemRow, itemId: number): string {
    const code = String(row.item_code ?? '').trim()
    const name = String(row.item_name ?? '').trim()
    if (code && name) return `${code} — ${name}`
    return name || code || `#${itemId}`
  }

  function findEditItemRowById(itemId: number): QuotationRequestItemRow | undefined {
    const api = editGridApi.value
    if (!api || api.isDestroyed()) return undefined
    let found: QuotationRequestItemRow | undefined
    api.forEachNode((node) => {
      const r = node.data as QuotationRequestItemRow | undefined
      const id = Number(r?.id ?? (r as { Id?: number } | undefined)?.Id ?? 0)
      if (id === itemId) found = r
    })
    return found
  }

  function captureBulkMultiProductContext(itemIds: number[]): string[] {
    const labelsById: Record<number, string> = {}
    const taxToProducts: Record<string, string[]> = {}
    const union: string[] = []
    const seenTax = new Set<string>()

    for (const itemId of itemIds) {
      const row = findEditItemRowById(itemId)
      const label = row
        ? formatSupplierPickerProductLabel(row, itemId)
        : `#${itemId}`
      labelsById[itemId] = label
      const taxNos = resolveItemExistingTaxNos(itemId, row)
      for (const taxNo of taxNos) {
        if (!seenTax.has(taxNo)) {
          seenTax.add(taxNo)
          union.push(taxNo)
        }
        const list = taxToProducts[taxNo] ?? (taxToProducts[taxNo] = [])
        if (!list.includes(label)) list.push(label)
      }
    }

    supplierPickerProductLabelById.value = labelsById
    supplierPickerTaxNoToProductLabels.value = taxToProducts
    supplierPickerInitialUnion.value = union
    return union
  }

  function clearBulkMultiProductContext() {
    supplierPickerShowProductTooltips.value = false
    supplierPickerInitialUnion.value = []
    supplierPickerProductLabelById.value = {}
    supplierPickerTaxNoToProductLabels.value = {}
  }

  function supplierPickerTooltipForItem(item: { value?: string | number | null, label?: string | null } | string | null | undefined): string {
    if (!supplierPickerShowProductTooltips.value) return ''
    const taxNo = typeof item === 'string'
      ? item.trim()
      : String(item?.value ?? '').trim()
    if (!taxNo) return ''
    if (!supplierPickerDraftTaxNos.value.includes(taxNo)) return ''

    const initialUnion = new Set(supplierPickerInitialUnion.value)
    if (!initialUnion.has(taxNo)) {
      const allLabels = supplierPickerEditingItemIds.value.map(
        id => supplierPickerProductLabelById.value[id] ?? `#${id}`
      )
      if (allLabels.length === 0) return ''
      return t('quotation.supplierAssignProductsTooltip', { products: allLabels.join('\n') })
    }

    const products = supplierPickerTaxNoToProductLabels.value[taxNo] ?? []
    if (products.length === 0) return ''
    return t('quotation.supplierAssignProductsTooltip', { products: products.join('\n') })
  }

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

  function resolveItemExistingTaxNos(itemId: number, row?: QuotationRequestItemRow | null): string[] {
    if (Object.prototype.hasOwnProperty.call(supplierTaxNosByItemId.value, itemId)) {
      return normalizeSupplierTaxNoList(supplierTaxNosByItemId.value[itemId])
    }
    if (row) return normalizeSupplierTaxNoList(row.arr_company_code)
    const api = editGridApi.value
    if (api && !api.isDestroyed()) {
      let foundRow: QuotationRequestItemRow | undefined
      api.forEachNode((node) => {
        const r = node.data as QuotationRequestItemRow | undefined
        const id = Number(r?.id ?? (r as { Id?: number } | undefined)?.Id ?? 0)
        if (id === itemId) foundRow = r
      })
      if (foundRow) return normalizeSupplierTaxNoList(foundRow.arr_company_code)
    }
    return []
  }

  function taxNosSignature(taxNos: string[]): string {
    return [...taxNos].map(s => s.trim()).filter(Boolean).sort().join('\0')
  }

  function commonSupplierTaxNos(itemIds: number[]): string[] | null {
    if (itemIds.length === 0) return null
    const first = resolveItemExistingTaxNos(itemIds[0]!)
    const key = taxNosSignature(first)
    for (let i = 1; i < itemIds.length; i++) {
      if (taxNosSignature(resolveItemExistingTaxNos(itemIds[i]!)) !== key) return null
    }
    return first
  }

  function openSupplierPickerSession(itemIds: number[], opts: {
    bulk: boolean
    seedTaxNos?: string[]
    showProductTooltips?: boolean
  }) {
    if (!canEditSuppliers.value || itemIds.length === 0) return

    closeCancelReasonModal()
    clearMarkedCancelRows()

    supplierPickerEditingItemIds.value = itemIds
    supplierPickerBulkMode.value = opts.bulk
    if (opts.showProductTooltips != null) {
      supplierPickerShowProductTooltips.value = opts.showProductTooltips
    }

    for (const itemId of itemIds) {
      rememberLockedSuppliers(itemId, resolveItemExistingTaxNos(itemId))
    }

    const seed = opts.seedTaxNos ?? (
      opts.bulk
        ? (commonSupplierTaxNos(itemIds) ?? [])
        : resolveItemExistingTaxNos(itemIds[0]!)
    )

    const lockUiItemId = itemIds.length === 1 ? (itemIds[0] ?? null) : null
    mergeSupplierPickerSelection(seed, lockUiItemId)
    void ensureSupplierNames(seed)

    supplierPickerSearch.value = ''
    supplierPickerPage.value = 1
    supplierPickerLastPage.value = 1
    supplierPickerRows.value = []

    supplierPickerOpen.value = true
    void fetchSuppliersForPicker('', 'reset')
    void loadSupplierSuggestions(itemIds)
  }

  function openSupplierPickerForRow(row: QuotationRequestItemRow) {
    if (!canEditSuppliers.value) return
    const rawId = (row as { id?: number, Id?: number })?.id ?? (row as { Id?: number })?.Id
    const itemId = Number(rawId)
    if (!Number.isInteger(itemId) || itemId <= 0) return

    clearBulkMultiProductContext()
    const normalized = resolveItemExistingTaxNos(itemId, row)
    openSupplierPickerSession([itemId], { bulk: false, seedTaxNos: normalized, showProductTooltips: false })
  }

  function collectEditSelectedItemIds(): number[] {
    const api = editGridApi.value
    if (!api || api.isDestroyed()) return []
    const ids: number[] = []
    for (const row of api.getSelectedRows() as QuotationRequestItemRow[]) {
      if (!row) continue
      if (normalizeQuotationStatus(row.status) === 'cancelled') continue
      const id = Number(row.id ?? (row as { Id?: number }).Id)
      if (Number.isInteger(id) && id > 0) ids.push(id)
    }
    return ids
  }

  function onEditItemsSelectionChanged(event: { api: GridApi }) {
    let count = 0
    let cancellable = 0
    let deletable = 0
    for (const row of event.api.getSelectedRows() as QuotationRequestItemRow[]) {
      if (!row) continue
      if (normalizeQuotationStatus(row.status) === 'cancelled') continue
      count++
      if (canCancelRequestLine(row)) cancellable++
      if (rfqItemCanDelete(requestStatus.value, row.status)) deletable++
    }
    editItemsSelectedCount.value = count
    editItemsSelectedCancellableCount.value = cancellable
    editItemsSelectedDeletableCount.value = deletable
  }

  const canBulkDeleteSelectedItems = computed(() =>
    normalizeQuotationStatus(requestStatus.value) === 'draft'
    && showItemsActionsColumn.value
    && editItemsSelectedDeletableCount.value > 0
  )

  const canBulkCancelSelectedItems = computed(() =>
    normalizeQuotationStatus(requestStatus.value) !== 'draft'
    && showItemsActionsColumn.value
    && editItemsSelectedCancellableCount.value > 0
  )

  function collectEditSelectedDeletableItemIds(): number[] {
    const api = editGridApi.value
    if (!api || api.isDestroyed()) return []
    const ids: number[] = []
    for (const row of api.getSelectedRows() as QuotationRequestItemRow[]) {
      if (!row) continue
      if (!rfqItemCanDelete(requestStatus.value, row.status)) continue
      const id = Number(row.id ?? (row as { Id?: number }).Id)
      if (Number.isInteger(id) && id > 0) ids.push(id)
    }
    return ids
  }

  async function confirmDeleteSelectedItems() {
    const itemIds = collectEditSelectedDeletableItemIds()
    if (itemIds.length === 0 || deletingItems.value) {
      return
    }

    deletingItems.value = true
    try {
      const res = await quotationApi.deleteQuotationRequestItems(itemIds)
      clearEditItemsSelection()
      editGridApi.value?.purgeInfiniteCache()
      toast.add({
        title: res.message || t('quotation.deleteSuccess'),
        color: 'success',
        icon: 'i-lucide-circle-check'
      })
      await loadEditBaselineFromServer()
      void loadRfqSummary()
      handleQuotationChanged()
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

  const addItemsColumnDefs = computed<ColDef<StepTwoRow>[]>(() => buildBatchSourceColumnDefs(false))

  function clearAddItemsFieldError(field: keyof typeof addItemsFieldErrors.value) {
    if (!addItemsFieldErrors.value[field]) return
    const next = { ...addItemsFieldErrors.value }
    delete next[field]
    addItemsFieldErrors.value = next
  }

  function applyAddItemsApiFieldErrors(err: unknown) {
    const fieldErrors = getApiFieldErrors(err)
    const next: typeof addItemsFieldErrors.value = {}

    for (const item of fieldErrors) {
      const name = item.name
      if (name === 'start_date' || name === 'end_date') {
        next.dateRange = next.dateRange || item.message
      } else if (name === 'item_group_codes' || name.startsWith('item_group_codes.')) {
        next.productGroup = item.message
      } else if (name === 'manufacturer_codes' || name.startsWith('manufacturer_codes.')) {
        next.manufacturer = item.message
      } else if (name === 'items' || name.startsWith('items.')) {
        next.items = item.message
      }
    }

    if (Object.keys(next).length === 0) {
      const message = getApiErrorDisplay(err)
      if (message) next.dateRange = message
    }

    addItemsFieldErrors.value = next
  }

  function isAddItemsDateRangeComplete(): boolean {
    const start = addItemsFilters.dateRange?.start ? String(addItemsFilters.dateRange.start) : ''
    const end = addItemsFilters.dateRange?.end ? String(addItemsFilters.dateRange.end) : ''
    return Boolean(start && end)
  }

  function syncAddItemsFieldErrors() {
    const next = { ...addItemsFieldErrors.value }
    let changed = false

    if (next.dateRange && isAddItemsDateRangeComplete()) {
      delete next.dateRange
      changed = true
    }
    if (next.items && addItemsSelectedCount.value > 0) {
      delete next.items
      changed = true
    }

    if (changed) addItemsFieldErrors.value = next
  }

  function clearAddItemsFilterFieldErrors() {
    clearAddItemsFieldError('dateRange')
    clearAddItemsFieldError('productGroup')
    clearAddItemsFieldError('manufacturer')
  }

  function addItemsDatasource(): IDatasource {
    const dateRange = addItemsDateRange.value
    if (!dateRange) {
      return { getRows: (params) => { params.successCallback([], 0) } } as IDatasource
    }
    const ig = toLookupCodeList(addItemsItemGroupCodes.value)
    const mf = toLookupCodeList(addItemsManufacturerCodes.value)
    return createServerSideDatasource<StepTwoSourceRow>(
      50,
      (payload: GridRequestPayload, request: IGetRowsParams) => {
        const filterModel = (request.filterModel ?? {}) as Record<string, unknown>
        return {
          ...payload,
          start_date: dateRange.start,
          end_date: dateRange.end,
          filters: Object.keys(filterModel).length > 0 ? filterModel : undefined,
          ...(ig.length ? { item_group_codes: ig } : {}),
          ...(mf.length ? { manufacturer_codes: mf } : {})
        }
      },
      (payload) => {
        clearAddItemsFieldError('dateRange')
        clearAddItemsFieldError('productGroup')
        clearAddItemsFieldError('manufacturer')
        if (!addItemsGridInitialized.value) {
          addItemsGridLoading.value = true
        }
        return quotationApi.getStepOneSource(payload)
      },
      (items) => {
        items.forEach((row) => {
          const normalized = normalizeStepTwoRow(row)
          ;(row as StepTwoRow).project_code = normalized.project_code
          ;(row as StepTwoRow).specifications = normalized.specifications
          ;(row as StepTwoRow).item_code = normalized.item_code
          ;(row as StepTwoRow).item_name = normalized.item_name
          ;(row as StepTwoRow).unit = normalized.unit
          ;(row as StepTwoRow).original_amount = normalized.original_amount
          ;(row as StepTwoRow).quantity = normalized.quantity
          ;(row as StepTwoRow).estimated_quotation_date = normalized.estimated_quotation_date
          ;(row as StepTwoRow).estimated_time_delivery = normalized.estimated_time_delivery
          ;(row as StepTwoRow).project_name = normalized.project_name
          ;(row as StepTwoRow).current_quantity = normalized.current_quantity
          ;(row as StepTwoRow).remark = normalized.remark
          ;(row as StepTwoRow).arr_row_id_pr = normalized.arr_row_id_pr
        })
        addItemsGridInitialized.value = true
        addItemsGridLoading.value = false
        clearAddItemsFilterFieldErrors()
        syncAddItemsFieldErrors()
      },
      (err) => {
        applyAddItemsApiFieldErrors(err)
        addItemsGridInitialized.value = true
        addItemsGridLoading.value = false
      }
    )
  }

  function addItemsRefreshDatasource(): IDatasource {
    const start = addItemsFilters.dateRange?.start ? String(addItemsFilters.dateRange.start) : ''
    const end = addItemsFilters.dateRange?.end ? String(addItemsFilters.dateRange.end) : ''
    addItemsItemGroupCodes.value = toLookupCodeList(addItemsFilters.productGroup)
    addItemsManufacturerCodes.value = toLookupCodeList(addItemsFilters.manufacturer)
    syncAddItemsFieldErrors()

    if (!start || !end) {
      addItemsDateRange.value = null
      addItemsGridInitialized.value = false
      addItemsGridLoading.value = false
      return { getRows: (params) => { params.successCallback([], 0) } } as IDatasource
    }

    addItemsDateRange.value = { start, end }
    addItemsGridInitialized.value = false
    addItemsGridLoading.value = true
    return addItemsDatasource()
  }

  const editItemsGridCreateConfig = computed<boolean | AgGridCreateConfig>(() => {
    if (normalizeQuotationStatus(requestStatus.value) !== 'draft') return false
    return {
      label: t('quotation.addItems'),
      icon: 'i-lucide-plus',
      onPrepare: openAddItemsDrawer
    }
  })

  const addItemsGridCreateConfig = computed<boolean | AgGridCreateConfig>(() => {
    if (addItemsSelectedCount.value <= 0) return false
    return {
      label: t('quotation.addItemsSubmit'),
      icon: 'i-lucide-plus',
      disabled: addItemsSubmitting.value
    }
  })

  function onAddItemsGridReady(params: GridReadyEvent) {
    addItemsGridApi.value = params.api
    addItemsSelectedCount.value = 0
    reloadAddItemsGridFromFilters()
  }

  function onAddItemsSelectionChanged(event: { api: GridApi }) {
    let count = 0
    for (const row of event.api.getSelectedRows() as StepTwoRow[]) {
      if (!row) continue
      if (!hasRequiredItemData(normalizeStepTwoRow(row))) continue
      count++
    }
    addItemsSelectedCount.value = count
    syncAddItemsFieldErrors()
  }

  function reloadAddItemsGridFromFilters() {
    if (!addItemsDrawerOpen.value) return

    const start = addItemsFilters.dateRange?.start ? String(addItemsFilters.dateRange.start) : ''
    const end = addItemsFilters.dateRange?.end ? String(addItemsFilters.dateRange.end) : ''
    addItemsItemGroupCodes.value = toLookupCodeList(addItemsFilters.productGroup)
    addItemsManufacturerCodes.value = toLookupCodeList(addItemsFilters.manufacturer)

    const api = addItemsGridApi.value
    if (!api || api.isDestroyed()) return

    clearAddItemsSelection()

    if (!start || !end) {
      addItemsDateRange.value = null
      addItemsGridInitialized.value = false
      addItemsGridLoading.value = false
      api.purgeInfiniteCache()
      api.setGridOption('datasource', {
        getRows: (params) => { params.successCallback([], 0) }
      } as IDatasource)
      return
    }

    addItemsDateRange.value = { start, end }
    addItemsGridInitialized.value = false
    addItemsGridLoading.value = true
    api.purgeInfiniteCache()
    api.setGridOption('datasource', addItemsDatasource())
  }

  watch(
    () => ({
      open: addItemsDrawerOpen.value,
      dateRange: addItemsFilters.dateRange,
      productGroup: addItemsFilters.productGroup,
      manufacturer: addItemsFilters.manufacturer
    }),
    () => {
      if (!addItemsDrawerOpen.value) return
      syncAddItemsFieldErrors()
      reloadAddItemsGridFromFilters()
    },
    { deep: true }
  )

  function openAddItemsDrawer() {
    addItemsFilters.dateRange = null
    addItemsFilters.productGroup = []
    addItemsFilters.manufacturer = []
    addItemsFieldErrors.value = {}
    addItemsSelectedCount.value = 0
    addItemsGridInitialized.value = false
    addItemsGridLoading.value = false
    addItemsDateRange.value = null
    addItemsItemGroupCodes.value = []
    addItemsManufacturerCodes.value = []
    addItemsDrawerOpen.value = true
    nextTick(() => reloadAddItemsGridFromFilters())
  }

  watch(
    () => addItemsFilters.dateRange,
    () => { syncAddItemsFieldErrors() },
    { deep: true }
  )
  watch(
    () => addItemsFilters.productGroup,
    () => { clearAddItemsFieldError('productGroup') }
  )
  watch(
    () => addItemsFilters.manufacturer,
    () => { clearAddItemsFieldError('manufacturer') }
  )

  function collectAddItemsSelectedRows(): StepTwoRow[] {
    const api = addItemsGridApi.value
    if (!api || api.isDestroyed()) return []
    const rows: StepTwoRow[] = []
    for (const raw of api.getSelectedRows() as StepTwoSourceRow[]) {
      if (!raw) continue
      const row = normalizeStepTwoRow(raw)
      if (!hasRequiredItemData(row)) continue
      rows.push(row)
    }
    return rows
  }

  async function submitAddItems() {
    const requestId = editRequestId.value
    if (!requestId || addItemsSubmitting.value) return

    syncAddItemsFieldErrors()

    const rows = collectAddItemsSelectedRows()
    if (rows.length === 0) {
      addItemsFieldErrors.value = {
        ...addItemsFieldErrors.value,
        items: t('quotation.noProductSelected')
      }
      return
    }

    const items = buildStepTwoRequestItems(rows)

    if (items.length === 0) {
      addItemsFieldErrors.value = {
        ...addItemsFieldErrors.value,
        items: t('quotation.createMissingRequiredItemData')
      }
      return
    }

    addItemsSubmitting.value = true
    try {
      const res = await quotationApi.addItemsToRequest(requestId, items)
      if (res.message) {
        toast.add({
          title: res.message,
          color: 'success',
          icon: 'i-lucide-circle-check'
        })
      }
      clearAddItemsSelection()
      addItemsDrawerOpen.value = false
      editGridApi.value?.purgeInfiniteCache()
      await loadEditBaselineFromServer()
      void loadRfqSummary()
      handleQuotationChanged()
    } catch (err: unknown) {
      applyAddItemsApiFieldErrors(err)
      syncAddItemsFieldErrors()
    } finally {
      addItemsSubmitting.value = false
    }
  }

  function collectEditSelectedCancellableItemIds(): number[] {
    const api = editGridApi.value
    if (!api || api.isDestroyed()) return []
    const ids: number[] = []
    for (const row of api.getSelectedRows() as QuotationRequestItemRow[]) {
      if (!row) continue
      if (!canCancelRequestLine(row)) continue
      const id = Number(row.id ?? (row as { Id?: number }).Id)
      if (Number.isInteger(id) && id > 0) ids.push(id)
    }
    return ids
  }

  function openCancelForSelectedItems() {
    const itemIds = collectEditSelectedCancellableItemIds()
    if (itemIds.length === 0) return
    openCancelReasonForIds(itemIds, { force: true })
  }

  function openSupplierPickerForSelectedItems() {
    const itemIds = collectEditSelectedItemIds()
    if (itemIds.length === 0) return

    if (itemIds.length === 1) {
      clearBulkMultiProductContext()
      openSupplierPickerSession(itemIds, {
        bulk: true,
        seedTaxNos: resolveItemExistingTaxNos(itemIds[0]!),
        showProductTooltips: false
      })
      return
    }

    const union = captureBulkMultiProductContext(itemIds)
    openSupplierPickerSession(itemIds, {
      bulk: true,
      seedTaxNos: union,
      showProductTooltips: true
    })
  }

  function applySupplierPickerToRow() {
    const api = editGridApi.value
    const itemIds = supplierPickerEditingItemIds.value
    if (!api || itemIds.length === 0) return

    const draft = [...supplierPickerDraftTaxNos.value]
    const bulk = supplierPickerBulkMode.value
    const multiDifferential = supplierPickerShowProductTooltips.value && itemIds.length > 1
    const nextMap = { ...supplierTaxNosByItemId.value }
    const nodesById = new Map<number, { setDataValue: (col: string, value: unknown) => void }>()

    api.forEachNode((node) => {
      const r = node.data as QuotationRequestItemRow | undefined
      const id = Number(r?.id ?? (r as { Id?: number } | undefined)?.Id ?? 0)
      if (id > 0) nodesById.set(id, node)
    })

    const initialUnion = new Set(supplierPickerInitialUnion.value)
    const draftSet = new Set(draft)
    const removed = multiDifferential
      ? [...initialUnion].filter(taxNo => !draftSet.has(taxNo))
      : []
    const added = multiDifferential
      ? draft.filter(taxNo => !initialUnion.has(taxNo))
      : []

    for (const itemId of itemIds) {
      const node = nodesById.get(itemId)
      const existing = nextMap[itemId] ?? resolveItemExistingTaxNos(itemId)
      rememberLockedSuppliers(itemId, existing)

      let next: string[]
      if (multiDifferential) {
        next = existing.filter(taxNo => !removed.includes(taxNo))
        next = [...new Set([...next, ...added])]
      } else if (canRemoveSupplierAssignment.value) {
        next = draft
      } else {
        next = [...new Set([...(lockedSupplierTaxNosByItemId.value[itemId] ?? []), ...draft])]
      }

      if (!canRemoveSupplierAssignment.value) {
        const locked = lockedSupplierTaxNosByItemId.value[itemId] ?? []
        next = [...new Set([...locked, ...next])]
      }

      nextMap[itemId] = next
      node?.setDataValue('arr_company_code', next)
    }

    supplierTaxNosByItemId.value = nextMap
    if (!api.isDestroyed()) {
      if (api.getFilterModel().send_status) api.purgeInfiniteCache()
      else api.refreshCells({ columns: ['send_status', 'assigned_suppliers'], force: true })
    }
    void ensureSupplierNames(
      Array.from(new Set(itemIds.flatMap(id => nextMap[id] ?? [])))
    )

    if (bulk && !api.isDestroyed()) {
      clearEditItemsSelection()
    }
  }

  // Closing (X / Hủy / click outside) discards the draft; only Xác nhận applies it.
  function confirmSupplierPicker() {
    const count = supplierPickerEditingItemIds.value.length
    applySupplierPickerToRow()
    onSupplierPickerUpdateOpen(false)
    if (count > 0) {
      toast.add({
        title: t('quotation.supplierAssignApplied', { count }),
        description: t('quotation.supplierAssignSaveHint'),
        color: 'success',
        icon: 'i-lucide-circle-check'
      })
    }
  }

  function onSupplierPickerUpdateOpen(next: boolean) {
    supplierPickerOpen.value = next
    if (!next) {
      supplierPickerEditingItemIds.value = []
      supplierPickerBulkMode.value = false
      clearBulkMultiProductContext()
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

  const editItemColumnDefs = computed<ColDef<QuotationRequestItemRow>[]>(() => {
    void intlLocale.value
    void cancelReasonInputRevision.value
    return [
      {
        colId: 'send_status',
        headerName: t('quotation.itemSendStatus'),
        headerTooltip: t('quotation.itemSendStatus'),
        minWidth: 170,
        sortable: false,
        filter: 'agTextColumnFilter',
        filterParams: {
          maxNumConditions: 1,
          // Filtering runs on the server; AG Grid only requires the predicate to exist.
          filterOptions: ['empty', ...(['unassigned', 'assigned', 'sent'] as const).map(status => ({
            displayKey: status,
            displayName: t(`quotation.itemSend_${status}`),
            numberOfInputs: 0 as const,
            predicate: () => true
          }))]
        },
        valueGetter: ({ data }) => editItemSendStatus(data),
        valueFormatter: ({ value }) => value ? t(`quotation.itemSend_${value}`) : '',
        tooltipValueGetter: ({ value }) => value ? t(`quotation.itemSend_${value}`) : '',
        cellClassRules: {
          'text-muted': ({ value }) => value === 'unassigned',
          'font-medium text-warning': ({ value }) => value === 'assigned',
          'font-medium text-success': ({ value }) => value === 'sent'
        }
      },
      {
        colId: 'assigned_suppliers',
        headerName: t('quotation.assignedSuppliers'),
        headerTooltip: t('quotation.assignedSuppliers'),
        minWidth: 220,
        ...QUOTATION_GRID_NO_SERVER_OPS,
        // Tax code until the name lookup returns, so a just-assigned supplier never shows blank.
        valueGetter: ({ data }) => data ? getEditItemSupplierTaxNos(data).map(taxNo => supplierNameCache.value[taxNo]?.trim() || taxNo) : [],
        valueFormatter: ({ value }) => (value as string[]).join(', '),
        tooltipValueGetter: ({ value }) => (value as string[]).join('\n')
      },
      {
        field: 'project_code',
        headerName: colLabel('request_inquiry_code'),
        headerTooltip: colLabel('request_inquiry_code'),
        tooltipValueGetter: ({ value }) => String(value ?? '')
      },
      {
        field: 'specifications',
        headerName: colLabel('requested_specification'),
        headerTooltip: colLabel('requested_specification'),
        tooltipValueGetter: ({ value }) => String(value ?? ''),
        valueFormatter: ({ value }) => formatQuotationViewTextCellValue(value) || stepTwoTextCell(value)
      },
      {
        field: 'item_code',
        headerName: colLabel('item_code'),
        headerTooltip: t('itemSupplierQuotes.clickHint'),
        cellClass: ITEM_QUOTES_CELL_CLASS,
        tooltipValueGetter: ({ value }) => String(value ?? '')
      },
      {
        field: 'item_name',
        headerName: colLabel('item_name'),
        headerTooltip: t('itemSupplierQuotes.clickHint'),
        cellClass: ITEM_QUOTES_CELL_CLASS,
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
        headerName: colLabel('requested_quantity'),
        headerTooltip: colLabel('requested_quantity'),
        valueFormatter: ({ value }) => formatNumber(value) || '',
        tooltipValueGetter: ({ value }) => formatNumber(value) || ''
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
        cellClass: cancelReasonCellClass(),
        valueFormatter: ({ data }) => formatCancelReasonCellValue(data),
        tooltipValueGetter: ({ data }) => resolveEditItemCancelReason(data)
      },
      {
        field: 'updated_at',
        headerName: colLabel('updated_at'),
        headerTooltip: colLabel('updated_at'),
        valueFormatter: ({ value }) => formatDateTime(value),
        tooltipValueGetter: ({ value }) => formatDateTime(value)
      },
      itemQuotesColDef<QuotationRequestItemRow>(t)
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

  function statusField(status: unknown): string {
    const normalized = normalizeQuotationStatus(status)
    if (!normalized) return '—'
    return formatQuotationStatus(normalized, t)
  }

  function strField(value: unknown): string {
    const s = String(value ?? '').trim()
    return s || '—'
  }

  function getEditItemSupplierTaxNos(row: QuotationRequestItemRow): string[] {
    const itemId = Number(row.id ?? 0)
    return itemId > 0
      ? (supplierTaxNosByItemId.value[itemId] ?? normalizeSupplierTaxNoList(row.arr_company_code))
      : normalizeSupplierTaxNoList(row.arr_company_code)
  }

  function editItemSendStatus(row: QuotationRequestItemRow | undefined): '' | 'unassigned' | 'assigned' | 'sent' {
    const status = normalizeQuotationStatus(row?.status)
    if (!row || status === 'cancelled') return ''
    if (getEditItemSupplierTaxNos(row).length === 0) return 'unassigned'
    // A line leaves draft only once its request has gone out to a supplier.
    return status === 'draft' ? 'assigned' : 'sent'
  }

  function resolveEditItemSupplierNames(row: QuotationRequestItemRow): string[] {
    return getEditItemSupplierTaxNos(row)
      .map(taxNo => supplierNameCache.value[taxNo]?.trim())
      .filter((name): name is string => Boolean(name))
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

  function buildRequestItemDetailFields(row: QuotationItemForReply): EditItemDetailField[] {
    return [
      { key: 'item_code', label: colLabel('item_code'), value: strField(row.request_item_code), mono: true },
      { key: 'item_group_code', label: colLabel('item_group_code'), value: strField(row.request_item_group_code), mono: true },
      { key: 'item_group_name', label: colLabel('item_group_name'), value: strField(row.item_group_name), emphasis: true, wide: true },
      { key: 'unit', label: colLabel('unit'), value: strField(row.unit) },
      {
        key: 'estimated_quotation_date',
        label: colLabel('estimated_quotation_date'),
        value: formatDate(row.request_pakd_estimated_quotation_date) || '—'
      },
      {
        key: 'specifications',
        label: colLabel('specifications'),
        value: strField(row.request_pakd_specifications),
        wide: true
      },
      { key: 'quantity', label: colLabel('requested_quantity'), value: numField(row.request_quantity) },
      { key: 'remark', label: colLabel('remark'), value: strField(row.request_pakd_remark), wide: true }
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

  type QuotationItemReasonAlert = {
    key: string
    label: string
    value: string
    tone: 'error' | 'warning'
  }

  function quotationItemDocSubtitle(row: QuotationItemForReply): string {
    const code = strField(row.request_item_code)
    return code === '—' ? '' : code
  }

  function quotationItemStatusLabel(row: QuotationItemForReply): string {
    return statusField(row.status)
  }

  function resolveQuotationItemReasonAlerts(row: QuotationItemForReply): QuotationItemReasonAlert[] {
    const alerts: QuotationItemReasonAlert[] = []
    const noQuoteReason = String(row.no_quote_reason ?? '').trim()
    if (noQuoteReason) {
      alerts.push({
        key: 'no_quote_reason',
        label: t('quotation.columnNoQuoteReasonInternal'),
        value: noQuoteReason,
        tone: 'warning'
      })
    }
    const returnReason = String(row.return_reason ?? '').trim()
    if (returnReason) {
      alerts.push({
        key: 'return_reason',
        label: t('quotation.columnReturnReason'),
        value: returnReason,
        tone: 'warning'
      })
    }
    const cancelReason = String(row.cancel_reason ?? '').trim()
    if (cancelReason) {
      alerts.push({
        key: 'cancel_reason',
        label: colLabel('cancel_reason'),
        value: cancelReason,
        tone: 'error'
      })
    }
    return alerts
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
    quotationExpiredBaseline.value = expired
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
      })()
    }
  )

  watch(() => editForm.value.expired_date, () => {
    delete editFieldErrors.value.expired_date
  })

  watch(selectedPersonInChargeId, () => {
    delete editFieldErrors.value.person_in_charge_user_id
  })

  watch(quotationExpiredDateDraft, () => {
    delete editFieldErrors.value.quotation_expired_date
  })

  function mapApiFieldErrorToForm(name: string, quotationExtendContext = false): string {
    if (name === 'expired_date' && quotationExtendContext) {
      return 'quotation_expired_date'
    }
    return name
  }

  function applyFieldErrors(
    errors: Array<{ name: string, message: string }>,
    quotationExtendContext = false
  ) {
    const next: Record<string, string> = {}
    for (const item of errors) {
      next[mapApiFieldErrorToForm(item.name, quotationExtendContext)] = item.message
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

  /** One row per source request (PR doc) of this RFQ; shown above the item grid instead of repeating per line. */
  type RfqSourceDoc = {
    code: string
    projectName: string
    customerName: string
    description: string
    quoteBy: string
    deliverBy: string
  }
  const editSourceDocs = ref<RfqSourceDoc[]>([])
  /** Source request the item grid is filtered by; read back from the grid so clearing the column filter resets it. */
  const activeSourceDocCode = ref('')

  function syncActiveSourceDocCode() {
    const model = editGridApi.value?.getFilterModel().project_code as { type?: string, filter?: string } | undefined
    activeSourceDocCode.value = model?.type === 'equals' ? String(model.filter ?? '') : ''
  }

  async function toggleSourceDocFilter(code: string) {
    const api = editGridApi.value
    if (!api || api.isDestroyed()) return
    await api.setColumnFilterModel('project_code', activeSourceDocCode.value === code ? null : { filterType: 'text', type: 'equals', filter: code })
    if (!api.isDestroyed()) api.onFilterChanged()
  }

  function collectRfqSourceDocs(items: QuotationRequestItemRow[]): RfqSourceDoc[] {
    const docs = new Map<string, RfqSourceDoc>()
    const text = (value: unknown) => String(value ?? '').trim()
    for (const item of items) {
      const code = text(item.project_code)
      const doc = docs.get(code) ?? { code, projectName: '', customerName: '', description: '', quoteBy: '', deliverBy: '' }
      doc.projectName ||= text(item.project_name)
      doc.customerName ||= text(item.customer_name)
      doc.description ||= text(item.request_description)
      // Earliest quote deadline and latest delivery: the strictest dates across the doc's lines.
      const quoteBy = text(item.estimated_quotation_date).slice(0, 10)
      const deliverBy = text(item.estimated_time_delivery).slice(0, 10)
      if (quoteBy && (!doc.quoteBy || quoteBy < doc.quoteBy)) doc.quoteBy = quoteBy
      if (deliverBy && deliverBy > doc.deliverBy) doc.deliverBy = deliverBy
      docs.set(code, doc)
    }
    return [...docs.values()]
  }

  async function loadEditBaselineFromServer() {
    const personInChargeUserId = normalizePersonInChargeId(
      selectedPersonInChargeId.value ?? editForm.value.person_in_charge_user_id
    )
    const expiredDate = normalizeDateForApi(editForm.value.expired_date)
    const supplierAssignments = await resolveAllItemSupplierAssignments()
    const activeItemIds: number[] = []
    const activeItems: QuotationRequestItemRow[] = []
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
          activeItems.push(item)
        }
        if ((res.data?.items ?? []).length === 0) break
        page++
      }
    }

    editBaseline.value = {
      personInChargeUserId,
      expiredDate,
      supplierAssignments,
      activeItemIds
    }
    editSourceDocs.value = collectRfqSourceDocs(activeItems)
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
    supplierTaxNosByItemId.value = {}
    lockedSupplierTaxNosByItemId.value = {}
    editSourceDocs.value = []
    activeSourceDocCode.value = ''
    supplierPickerEditingItemIds.value = []
    supplierPickerBulkMode.value = false
    clearBulkMultiProductContext()
    editItemsSelectedCount.value = 0
    editItemsSelectedCancellableCount.value = 0
    editItemsSelectedDeletableCount.value = 0
    editBaseline.value = {
      personInChargeUserId: undefined,
      expiredDate: '',
      supplierAssignments: {},
      activeItemIds: []
    }
    closeCancelReasonModal()
    clearMarkedCancelRows()
    resetQuotationTabsState()
  }

  async function openEditModal(id: number) {
    editLoading.value = true
    editError.value = null
    editFieldErrors.value = {}
    resetQuotationTabsState()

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
      editItemsSelectedCount.value = 0
      editItemsSelectedCancellableCount.value = 0
      editItemsSelectedDeletableCount.value = 0
      supplierPickerEditingItemIds.value = []
      supplierPickerBulkMode.value = false
      clearBulkMultiProductContext()
      await loadEditEmployeeOptions()
      await loadEditBaselineFromServer()
      await preloadEditModalSupplierNames()
      void loadRfqSummary()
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
          filters: Object.keys(filterModel).length > 0 ? filterModel : undefined,
          // include unsaved assignments so the filter matches what the user sees
          assigned_item_ids: filterModel.send_status ? editItemsAssignedIdsCsv() : undefined
        }
      },
      async (payload) => {
        return quotationApi.listQuotationRequestEditItems(requestId, payload)
      },
      undefined,
      (err: unknown) => {
        editError.value = getApiErrorDisplay(err)
      }
    )
  }

  function editItemsAssignedIdsCsv(): string {
    return Object.entries(currentSupplierAssignments.value)
      .filter(([, taxNos]) => normalizeSupplierTaxNoList(taxNos).length > 0)
      .map(([itemId]) => itemId)
      .join(',')
  }

  function onEditGridReady(params: GridReadyEvent) {
    editGridApi.value = params.api
    params.api.addEventListener('cellClicked', onEditItemsCellClicked)
    params.api.addEventListener('filterChanged', syncActiveSourceDocCode)
    syncActiveSourceDocCode()
    if (editRequestId.value) {
      params.api.setGridOption('datasource', createEditItemsDatasource(editRequestId.value))
    }
    void nextTick(() => syncEditItemsGridContext())
  }

  async function deleteSingleEditRow(row: QuotationRequestItemRow) {
    const id = Number(row.id)
    if (!Number.isInteger(id) || deletingItems.value) return
    deletingItems.value = true

    try {
      const res = await quotationApi.deleteQuotationRequestItems([id])
      clearEditItemsSelection()
      editGridApi.value?.purgeInfiniteCache()
      toast.add({
        title: res.message || t('quotation.deleteSuccess'),
        color: 'success',
        icon: 'i-lucide-circle-check'
      })
      await loadEditBaselineFromServer()
      void loadRfqSummary()
      handleQuotationChanged()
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

  function syncSelectedQuotationStatusAfterReturn(qid: number) {
    if (selectedQuotation.value?.id !== qid) return
    selectedQuotation.value = {
      ...selectedQuotation.value,
      status: 'returned'
    }
  }

  function onQuotationReturned(returnedItems: ReturnedQuotationItem[] = []) {
    const qid = selectedQuotation.value?.id
    if (qid) {
      syncSelectedQuotationStatusAfterReturn(qid)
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
    handleQuotationChanged()
  }

  function onQuotationCancelled() {
    clearMarkedReturnRows()
    quotationsGridApi.value?.purgeInfiniteCache()
    quotationItemsGridApi.value?.purgeInfiniteCache()
    void loadRfqSummary()
    refreshQuotationItemActionsColumn()
    handleQuotationChanged()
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
      quotationDetailFormOpen.value = false
      quotationsTabGridRef.value?.closeFormModal()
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

  async function executeCompleteQuotationRequest(requestId: number) {
    if (!requestId || completingRequest.value) return
    completingRequest.value = true
    completeTargetRequestId.value = requestId

    try {
      const res = await quotationApi.completeQuotationRequest(requestId)
      toast.add({
        title: res.message || t('quotation.completeSuccess'),
        color: 'success',
        icon: 'i-lucide-circle-check'
      })
      if (editModalOpen.value && editRequestId.value === requestId) {
        await openEditModal(requestId)
        editGridApi.value?.purgeInfiniteCache()
        quotationsGridApi.value?.purgeInfiniteCache()
      }
      handleQuotationChanged()
    } catch (err: unknown) {
      toast.add({
        title: getApiErrorDisplay(err),
        color: 'error',
        icon: 'i-lucide-circle-alert'
      })
    } finally {
      completingRequest.value = false
      completeTargetRequestId.value = null
    }
  }

  async function completeQuotationRequestFromModal() {
    const id = editRequestId.value
    if (!id) return
    await executeCompleteQuotationRequest(id)
  }

  const editItemsGridActions = computed<AgGridActionsConfig>(() => {
    const isDraft = normalizeQuotationStatus(requestStatus.value) === 'draft'
    const extraActions: AgGridActionsConfig['extraActions'] = [
        {
          key: 'add-supplier',
          icon: 'i-lucide-plus',
        color: 'primary',
          tooltip: t('quotation.addSupplierTooltip'),
          show: row => showItemsActionsColumn.value
            && rfqItemCanAssignSupplier(requestStatus.value)
            && normalizeQuotationStatus((row as QuotationRequestItemRow).status) !== 'cancelled',
          onClick: row => openSupplierPickerForRow(row as QuotationRequestItemRow)
        }
    ]

    if (!isDraft) {
      extraActions.push({
        key: 'cancel-line',
        icon: 'i-lucide-ban',
        tooltip: t('quotation.cancelLineTooltip'),
        color: 'warning',
        message: t('quotation.cancelLineQuestion'),
        confirmLabel: t('quotation.cancelLineConfirm'),
        show: row => showItemsActionsColumn.value
          && shouldShowEditItemCancelAction(row as QuotationRequestItemRow),
        onConfirm: row => markCancelForRow(row as QuotationRequestItemRow)
      })
    }

    return {
      hide: !showItemsActionsColumn.value,
      edit: { hide: true },
      extraActions,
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
        : { hide: true }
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
    return selected?.label || selected?.name || editForm.value.person_in_charge_username || '—'
  })

  async function saveQuotationExpiredDate() {
    if (savingRequest.value || !showQuotationExpiredUpdateButton.value) return
    const qid = focusQuotation.value?.id
    if (!qid) return

    savingRequest.value = true
    editFieldErrors.value = {}

    try {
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
      const rfqMax = quotationExpiredMaxIso.value
      if (expiredDate && rfqMax && expiredDate > rfqMax) {
        editFieldErrors.value.quotation_expired_date = t('quotation.quotationExpiredAfterRfq', {
          max: formatDate(rfqMax) || rfqMax
        })
        return
      }
      const res = await quotationApi.extendQuotation(qid, expiredDate)
      toast.add({
        title: res.message || t('quotation.updateSuccess'),
        color: 'success',
        icon: 'i-lucide-circle-check'
      })

      if (selectedQuotation.value?.id === qid) {
        selectedQuotation.value = { ...selectedQuotation.value, expired_date: expiredDate }
      }
      syncQuotationExpiredBaseline()
      quotationsGridApi.value?.purgeInfiniteCache()
      handleQuotationChanged()
      } else {
        toast.add({
          title: t('quotation.updateSuccess'),
          color: 'success',
          icon: 'i-lucide-circle-check'
        })
      }
    } catch (err: unknown) {
      const fieldErrors = getApiFieldErrors(err)
      if (fieldErrors.length > 0) {
        applyFieldErrors(fieldErrors, true)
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

  async function updateQuotationRequestInfo() {
    if (savingRequest.value || sendingRfq.value || !showUpdateButton.value) return
    savingRequest.value = true
    editFieldErrors.value = {}

    try {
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
      handleQuotationChanged()
    } catch (err: unknown) {
      const fieldErrors = getApiFieldErrors(err)
      if (fieldErrors.length > 0) {
        applyFieldErrors(fieldErrors, false)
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

  type RfqHeaderFieldDef = {
    key: string
    format?: RfqHeaderFieldFormat
    mono?: boolean
    emphasis?: boolean
    editable?: 'expired_date' | 'person_in_charge'
    wide?: boolean
    cancelOnly?: boolean
  }

  type RfqHeaderAccent = {
    icon: string
    iconBox: string
    card: string
    value?: string
  }

  type RfqSummaryStatKey = 'products' | 'suppliers' | 'responded' | 'pending' | 'noQuote' | 'returned'

  type RfqSummaryStatDef = {
    key: RfqSummaryStatKey
    labelKey: string
    icon: string
    card: string
    iconBox: string
    iconClass: string
    valueClass: string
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
    item_group_code: {
      icon: 'qr-accent-icon--sky',
      iconBox: 'qr-accent-icon-box--sky',
      card: 'qr-accent-card--sky'
    },
    item_group_name: {
      icon: 'qr-accent-icon--violet',
      iconBox: 'qr-accent-icon-box--violet',
      card: 'qr-accent-card--violet'
    },
    unit: {
      icon: 'qr-accent-icon--amber',
      iconBox: 'qr-accent-icon-box--amber',
      card: 'qr-accent-card--amber'
    },
    quantity: {
      icon: 'qr-accent-icon--sky',
      iconBox: 'qr-accent-icon-box--sky',
      card: 'qr-accent-card--amount-sky'
    },
    original_amount: {
      icon: 'qr-accent-icon--emerald',
      iconBox: 'qr-accent-icon-box--emerald',
      card: 'qr-accent-card--amount-emerald'
    },
    specification: {
      icon: 'qr-accent-icon--violet',
      iconBox: 'qr-accent-icon-box--violet',
      card: 'qr-accent-card--violet'
    },
    moq: {
      icon: 'qr-accent-icon--sky',
      iconBox: 'qr-accent-icon-box--sky',
      card: 'qr-accent-card--sky'
    },
    unit_price_before_tax: {
      icon: 'qr-accent-icon--amber',
      iconBox: 'qr-accent-icon-box--amber',
      card: 'qr-accent-card--amber'
    },
    tax_rate: {
      icon: 'qr-accent-icon--violet',
      iconBox: 'qr-accent-icon-box--violet',
      card: 'qr-accent-card--violet'
    },
    tax_amount: {
      icon: 'qr-accent-icon--amber',
      iconBox: 'qr-accent-icon-box--amber',
      card: 'qr-accent-card--amber'
    },
    unit_price_after_tax: {
      icon: 'qr-accent-icon--emerald',
      iconBox: 'qr-accent-icon-box--emerald',
      card: 'qr-accent-card--emerald'
    },
    total_amount: {
      icon: 'qr-accent-icon--primary',
      iconBox: 'qr-accent-icon-box--primary',
      card: 'qr-accent-card--primary'
    },
    total_amount_vnd: {
      icon: 'qr-accent-icon--sky',
      iconBox: 'qr-accent-icon-box--sky',
      card: 'qr-accent-card--amount-sky'
    },
    lead_time_days: {
      icon: 'qr-accent-icon--sky',
      iconBox: 'qr-accent-icon-box--sky',
      card: 'qr-accent-card--sky'
    },
    remark: {
      icon: 'qr-accent-icon--violet',
      iconBox: 'qr-accent-icon-box--violet',
      card: 'qr-accent-card--violet'
    },
    arr_company_code: {
      icon: 'qr-accent-icon--primary',
      iconBox: 'qr-accent-icon-box--primary',
      card: 'qr-accent-card--primary'
    },
    code: {
      icon: 'qr-accent-icon--sky',
      iconBox: 'qr-accent-icon-box--sky',
      card: 'qr-accent-card--sky'
    },
    request_date: {
      icon: 'qr-accent-icon--violet',
      iconBox: 'qr-accent-icon-box--violet',
      card: 'qr-accent-card--violet'
    },
    expired_date: {
      icon: 'qr-accent-icon--amber',
      iconBox: 'qr-accent-icon-box--amber',
      card: 'qr-accent-card--amber'
    },
    person_in_charge_username: {
      icon: 'qr-accent-icon--emerald',
      iconBox: 'qr-accent-icon-box--emerald',
      card: 'qr-accent-card--emerald'
    },
    created_by_username: {
      icon: 'qr-accent-icon--primary',
      iconBox: 'qr-accent-icon-box--primary',
      card: 'qr-accent-card--primary'
    },
    created_at: {
      icon: 'qr-accent-icon--sky',
      iconBox: 'qr-accent-icon-box--sky',
      card: 'qr-accent-card--sky'
    },
    updated_at: {
      icon: 'qr-accent-icon--violet',
      iconBox: 'qr-accent-icon-box--violet',
      card: 'qr-accent-card--violet'
    },
    cancel_reason: {
      icon: 'qr-accent-icon--rose',
      iconBox: 'qr-accent-icon-box--rose',
      card: 'qr-accent-card--rose'
    },
    quotation_code: {
      icon: 'qr-accent-icon--sky',
      iconBox: 'qr-accent-icon-box--sky',
      card: 'qr-accent-card--sky'
    },
    quote_date: {
      icon: 'qr-accent-icon--violet',
      iconBox: 'qr-accent-icon-box--violet',
      card: 'qr-accent-card--violet'
    },
    company_name: {
      icon: 'qr-accent-icon--emerald',
      iconBox: 'qr-accent-icon-box--emerald',
      card: 'qr-accent-card--emerald'
    },
    currency_code: {
      icon: 'qr-accent-icon--amber',
      iconBox: 'qr-accent-icon-box--amber',
      card: 'qr-accent-card--amber'
    },
    responder_username: {
      icon: 'qr-accent-icon--primary',
      iconBox: 'qr-accent-icon-box--primary',
      card: 'qr-accent-card--primary'
    },
    ...QUOTATION_HEADER_INFO_ACCENT
  }

  const DEFAULT_RFQ_HEADER_ACCENT: RfqHeaderAccent = {
    icon: 'qr-accent-icon--default',
    iconBox: 'qr-accent-icon-box--default',
    card: 'qr-accent-card--default'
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

  const rfqSummaryStatFields: RfqSummaryStatDef[] = [
    {
      key: 'products',
      labelKey: 'quotation.summaryProducts',
      icon: 'i-lucide-package',
      card: 'qr-accent-card--amount-sky',
      iconBox: 'qr-accent-icon-box--sky',
      iconClass: 'qr-accent-icon--sky',
      valueClass: 'qr-accent-value--sky'
    },
    {
      key: 'suppliers',
      labelKey: 'quotation.summarySuppliers',
      icon: 'i-lucide-building-2',
      card: 'qr-accent-card--amount-violet',
      iconBox: 'qr-accent-icon-box--violet',
      iconClass: 'qr-accent-icon--violet',
      valueClass: 'qr-accent-value--violet'
    },
    {
      key: 'responded',
      labelKey: 'quotation.summaryResponded',
      icon: 'i-lucide-circle-check',
      card: 'qr-accent-card--amount-emerald',
      iconBox: 'qr-accent-icon-box--emerald',
      iconClass: 'qr-accent-icon--emerald',
      valueClass: 'qr-accent-value--emerald'
    },
    {
      key: 'pending',
      labelKey: 'quotation.summaryPending',
      icon: 'i-lucide-clock',
      card: 'qr-accent-card--amount-amber',
      iconBox: 'qr-accent-icon-box--amber',
      iconClass: 'qr-accent-icon--amber',
      valueClass: 'qr-accent-value--amber'
    },
    {
      key: 'noQuote',
      labelKey: 'common.statusNoQuote',
      icon: 'i-lucide-circle-off',
      card: 'qr-accent-card--amount-neutral',
      iconBox: 'qr-accent-icon-box--default',
      iconClass: 'qr-accent-icon--default',
      valueClass: ''
    },
    {
      key: 'returned',
      labelKey: 'common.statusReturned',
      icon: 'i-lucide-undo-2',
      card: 'qr-accent-card--amount-amber',
      iconBox: 'qr-accent-icon-box--amber',
      iconClass: 'qr-accent-icon--amber',
      valueClass: 'qr-accent-value--amber'
    }
  ]

  type QuotationHeaderFieldDef = {
    key: string
    label?: string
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
    { key: 'quotation_code', mono: true, emphasis: true },
    { key: 'quote_date', format: 'date' },
    { key: 'expired_date', format: 'date', editable: 'quotation_expired_date' },
    { key: 'currency_code', resolve: 'currency', label: 'supplierPortal.currencyLabel' },
    { key: 'responder_username', resolve: 'quoter', label: 'supplierPortal.quoterFieldLabel' },
    { key: 'company_name', resolve: 'supplier', span2: true },
    { key: 'ship_via_code', label: 'supplierPortal.fieldShipVia', resolve: 'ship_via' },
    { key: 'payment_terms_code', label: 'supplierPortal.fieldPaymentTerms', resolve: 'payment_terms', span2: true },
    { key: 'freight_terms_code', label: 'supplierPortal.fieldFreightTerms', resolve: 'freight_terms', span2: true },
    { key: 'fob_point_code', label: 'supplierPortal.fieldFobPoint', resolve: 'fob_point', span2: true },
    { key: 'port_of_loading', label: 'supplierPortal.fieldPortOfLoading', span2: true, multiline: true },
    { key: 'description', label: 'common.content', span2: true, multiline: true },
    { key: 'created_at', format: 'datetime' },
    { key: 'updated_at', format: 'datetime' },
    { key: 'cancel_reason', wide: true, cancelOnly: true, multiline: true }
  ]

  const rfqDocSubtitle = computed(() => {
    const code = String(editForm.value.code ?? '').trim()
    return code || ''
  })

  const rfqStatusLabel = computed(() => {
    if (!requestStatus.value) return ''
    return formatQuotationStatus(requestStatus.value, t)
  })

  const quotationDocSubtitle = computed(() => {
    return String(focusQuotation.value?.quotation_request_code ?? editForm.value.code ?? '').trim()
  })

  const quotationStatusLabel = computed(() => {
    const q = focusQuotation.value
    if (!q?.status) return ''
    return formatQuotationStatus(q.status, t)
  })

  function rfqHeaderFieldIcon(key: string): string {
    return RFQ_HEADER_FIELD_ICONS[key] ?? 'i-lucide-circle-dot'
  }

  function rfqHeaderInfoAccent(key: string): RfqHeaderAccent {
    return RFQ_HEADER_INFO_ACCENT[key] ?? DEFAULT_RFQ_HEADER_ACCENT
  }

  function formatRfqHeaderFieldValue(key: string, format: RfqHeaderFieldFormat = 'text'): string {
    if (key === 'person_in_charge_username') {
      return selectedPersonInChargeLabel.value || '—'
    }

    const raw = editForm.value[key]
    if (format === 'date') {
      const formatted = formatDate(raw)
      return formatted || '—'
    }
    if (format === 'datetime') {
      return formatDateTime(raw, '—')
    }

    const text = raw == null || raw === '' ? '' : String(raw)
    return text || '—'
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
    formatDate,
    formatDateTime,
    formatNumber,
    formKey,
    formatQuotationStatus,
    getQuotationRowClass,
    RFQ_LIFECYCLE_STEPS,
    rfqCardUi,
    rfqHeaderInfoFields,
    rfqSummaryStatFields,
    quotationHeaderFields,
    quotationDocumentTotalFields,
    rfqDocSubtitle,
    rfqStatusLabel,
    quotationDocSubtitle,
    quotationStatusLabel,
    rfqHeaderFieldIcon,
    rfqHeaderInfoAccent,
    formatRfqHeaderFieldValue,
    formatQuotationHeaderFieldValue,
    quotationHeaderFieldLabel,
    auth,
    quotationApi,
    lookupApi,
    toast,
    colLabel,
    isInternalQuotationManager,
    listLoading,
    listInitialized,
    toolbarStatus,
    editModalOpen,
    editRequestId,
    listCancelModalOpen,
    listCancelRequestId,
    listCancelReason,
    listCancelSubmitting,
    listSendingRfqId,
    listGrid,
    statusTabItems,
    activeStatusTab,
    listColumnDefs,
    quickView,
    quickViewColumnDefs,
    gridCreate,
    gridActions,
    createActiveStep,
    createStepItems,
    itemQuotesOpen,
    itemQuotesInfo,
    loadItemQuotes,
    openItemQuotesFromCell,
    createFilters,
    productGroupOptions,
    manufacturerOptions,
    createEmployeeOptions,
    createLoadingLookups,
    createBuyerPIC,
    createGroupGridApi,
    createGroupLastError,
    createGroupGridLoading,
    createGroupGridInitialized,
    createAssignedRowsCount,
    createSelectedRowsCount,
    createSubmitting,
    createShowAssigneeColumn,
    createAssignedRowsById,
    createAssigneeSelectKey,
    createPreviousSelectedRowsCount,
    createSelectedItemGroupCodes,
    createSelectedManufacturerCodes,
    createSelectedDateRange,
    createValidatingStepOne,
    createStepOneFieldErrors,
    createCanAssign,
    createShowAssignControls,
    createShowStepTwoFooterActions,
    createSelectedBuyer,
    createSelectedBuyerName,
    createSelectedBuyerUserId,
    createCanSubmit,
    createGroupColumnDefs,
    completeTargetRequestId,
    completingRequest,
    editGridApi,
    editLoading,
    editError,
    editForm,
    editFieldErrors,
    deletingItems,
    editEmployeeOptions,
    editEmployeeLoading,
    selectedPersonInChargeId,
    supplierNameCache,
    supplierNameLoadingMap,
    supplierPickerOpen,
    supplierPickerSearch,
    supplierPickerRows,
    supplierPickerLoading,
    supplierPickerDraftTaxNos,
    confirmSupplierPicker,
    sendRfqUnassignedCount,
    supplierPickerPage,
    supplierPickerLastPage,
    supplierPickerPageSize,
    supplierPickerMountRef,
    supplierPickerEditingItemIds,
    supplierPickerBulkMode,
    supplierPickerShowProductTooltips,
    editItemsSelectedCount,
    editItemsSelectedCancellableCount,
    editItemsSelectedDeletableCount,
    editItemsRowSelection,
    supplierTaxNosByItemId,
    lockedSupplierTaxNosByItemId,
    editBaseline,
    readonlyEditFields,
    hiddenEditFields,
    editFieldKeys,
    editReadonlyFields,
    editWritableFields,
    fieldLabel,
    requestStatus,
    canEditSuppliers,
    canRemoveSupplierAssignment,
    showItemsActionsColumn,
    canSaveRequest,
    isViewOnlyMode,
    rfqExpiredDate,
    isExpiredDateEditable,
    isPersonInChargeEditable,
    canCompleteRequest,
    showCompleteBlockedHint,
    canSendRfq,
    canCancelRfq,
    lifecycleActiveIndex,
    isRfqCancelled,
    currentSupplierAssignments,
    hasPersonInChargeChanges,
    hasExpiredDateChanges,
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
    quotationsTabGridRef,
    quotationDetailFormOpen,
    canReturnQuotation,
    canCancelQuotation,
    markedReturnRowIds,
    returnSubmitting,
    hasMarkedReturnRows,
    canSubmitMarkedReturns,
    markedCancelRowIds,
    cancelLineSubmitting,
    cancelReasonModalOpen,
    cancelReasonModalRow,
    cancelReasonDraft,
    cancelReasonModalEditable,
    canBulkCancelSelectedItems,
    canBulkDeleteSelectedItems,
    addItemsDrawerOpen,
    addItemsFilters,
    addItemsFieldErrors,
    addItemsGridLoading,
    addItemsSelectedCount,
    addItemsSubmitting,
    addItemsColumnDefs,
    addItemsRowSelection,
    editItemsGridCreateConfig,
    addItemsGridCreateConfig,
    addItemsRefreshDatasource,
    editTabs,
    activeEditTab,
    tabContentRef,
    quotationsGridApi,
    quotationsError,
    selectedQuotation,
    focusQuotation,
    focusCurrency,
    focusSupplierLabel,
    focusCurrencyLabel,
    focusQuoterLabel,
    quotationExpiredDateDraft,
    quotationExpiredBaseline,
    isQuotationExpiredDateEditable,
    hasQuotationExpiredDateChanges,
    showQuotationExpiredUpdateButton,
    quotationItemsGridApi,
    quotationItemsError,
    getRelatedQuotationRowId,
    getQuotationItemRowId,
    quotationsColumnDefs,
    quotationsTabGridActions,
    quotationItemsGridActions,
    quotationItemsColumnDefs,
    supplierPickerGroups,
    itemPickerOpen,
    itemPickerGroups,
    itemPickerCurrentCode,
    itemPickerSearch,
    itemPickerLoading,
    itemPickerMountRef,
    onItemPickerUpdateOpen,
    applyItemPickerSelection,
    editItemColumnDefs,
    editSourceDocs,
    activeSourceDocCode,
    toggleSourceDocFilter,
    expiredDateValueModel,
    quotationExpiredDateValueModel,
    editItemsGridActions,
    editItemsGridContext,
    selectedPersonInChargeLabel,
    createListDatasource,
    getListRowId,
    getRowId,
    getListRowClass,
    getRowStatus,
    onGridEdit,
    openListCancelRfqModal,
    completeQuotationRequestFromList,
    handleQuotationChanged,
    stepTwoTextCell,
    resetCreateModalState,
    getCreateStepTwoRowId,
    getEditItemRowId,
    toLookupCodeList,
    normalizeNullableText,
    normalizeRowId,
    normalizeRowIdList,
    buildRowIdKey,
    normalizeNullableNumber,
    normalizeStepTwoRow,
    hasRequiredItemData,
    createGroupDatasource,
    setCreateGroupDatasource,
    onCreateGroupGridReady,
    refreshCreateGroupGrid,
    applyCreateStepTwoStateFromFilters,
    goToCreateStepOne,
    updateCreateAssignedRowsCount,
    collectCreateSelectedStepTwoNodes,
    assignCreateBuyerPIC,
    onCreateGroupSelectionChanged,
    buildStepTwoRequestItems,
    buildStepTwoRequests,
    statusBadgeColor,
    mergeSupplierAssignments,
    supplierAssignmentTaxNoKey,
    supplierAssignmentMapsEqual,
    canReturnQuotationLine,
    shouldShowQuotationItemRowActions,
    canEditReturnReason,
    returnReasonModalOpen,
    returnReasonModalField,
    returnReasonModalRow,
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
    resetQuotationTabsState,
    createQuotationsDatasource,
    onQuotationsGridReady,
    createQuotationItemsDatasource,
    onQuotationItemsGridReady,
    reloadQuotationItemsGrid,
    applyQuotationDetailRow,
    onQuotationDetailFormClosed,
    getQuotationRowStatus,
    openEvaluationTabCancelQuotationModal,
    normalizeSupplierTaxNoList,
    formatSupplierTaxNos,
    teardownSupplierPickerScroll,
    canLoadMoreSupplierPicker,
    onSupplierPickerViewportScroll,
    isScrollable,
    findSupplierPickerScrollEl,
    rememberLockedSuppliers,
    mergeSupplierPickerSelection,
    openSupplierPickerForRow,
    openSupplierPickerForSelectedItems,
    supplierPickerTooltipForItem,
    onEditItemsSelectionChanged,
    applySupplierPickerToRow,
    onSupplierPickerUpdateOpen,
    resolveEditItemCancelReason,
    resolveEditItemSupplierNames,
    getEditItemSupplierTaxNos,
    statusField,
    strField,
    numField,
    buildRequestItemDetailFields,
    buildSupplierQuoteDetailFieldRows,
    quotationItemDocSubtitle,
    quotationItemStatusLabel,
    quotationItemDetailFieldIcon,
    resolveQuotationItemReasonAlerts,
    syncQuotationExpiredBaseline,
    mapApiFieldErrorToForm,
    applyFieldErrors,
    normalizeFieldValue,
    normalizeDateForApi,
    normalizePersonInChargeId,
    buildQuotationPayloadsFromAssignments,
    onModalClosed,
    resetEditModalState,
    createEditItemsDatasource,
    onEditGridReady,
    markCancelForRow,
    openCancelForSelectedItems,
    confirmDeleteSelectedItems,
    openAddItemsDrawer,
    onAddItemsGridReady,
    onAddItemsSelectionChanged,
    submitAddItems,
    saveCancelReasonModal,
    closeCancelReasonModal,
    onQuotationReturned,
    onQuotationCancelled,
    sendRfqFromList,
    confirmListCancelRfq,
    refreshCreateLookups,
    goToCreateStepTwo,
    submitCreateQuotationRequests,
    loadRfqSummary,
    sendRfqFromModal,
    confirmCancelRfqFromModal,
    ensureSupplierNames,
    setupSupplierPickerScroll,
    fetchSuppliersForPicker,
    resolveAllItemSupplierAssignments,
    collectQuotationPayloadsAsync,
    buildUpdatePayloadAsync,
    loadEditBaselineFromServer,
    loadEditEmployeeOptions,
    openEditModal,
    deleteSingleEditRow,
    confirmCancelQuotationFromModal,
    submitMarkedReturns,
    executeCompleteQuotationRequest,
    completeQuotationRequestFromModal,
    saveQuotationExpiredDate,
    updateQuotationRequestInfo
  }
}
