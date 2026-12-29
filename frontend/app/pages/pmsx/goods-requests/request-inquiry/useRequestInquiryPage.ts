import type {
  CellClickedEvent,
  ColDef,
  FilterChangedEvent,
  GridApi,
  GridReadyEvent,
  IDatasource,
  IGetRowsParams
} from 'ag-grid-community'
import type { CommandPaletteGroup } from '@nuxt/ui'
import type { AnyCalendarDate } from '@internationalized/date'
import { getLocalTimeZone, today } from '@internationalized/date'
import { computed, nextTick, reactive, ref, shallowRef, watch } from 'vue'
import { useTranslation } from 'i18next-vue'
import {
  createServerSideDatasource,
  type AgGridActionsConfig,
  type AgGridCreateConfig,
  type GridRequestPayload,
  useAgGridColumnLabel,
  useAgGridInfiniteList,
  useAgGridFormEditLoad
} from '~/composables/useAgGrid'
import type {
  PrDocumentApiKind,
  RequestInquiryDetailRow,
  RequestInquiryRow
} from '~/composables/useRequestInquiry'
import { useRequestInquiry } from '~/composables/useRequestInquiry'
import {
  type DepartmentLookupItem,
  type DocStatusLookupItem,
  type EmployeeLookupItem,
  type ItemLookupItem,
  type ProductLookupItem,
  type SupplierCompanyLookupItem,
  useLookup
} from '~/composables/useLookup'
import { useAuth } from '~/composables/useAuth'
import { getApiErrorDisplay, getApiFieldErrors, getApiMessage } from '~/utils/response'
import { calendarDateToIso } from '~/utils/dateInput'
import { useFormat } from '~/composables/useFormat'
import { ITEM_QUOTES_COL_ID, itemQuotesColDef, QUOTATION_GRID_NO_SERVER_OPS, quotationStatusColDef } from '~/utils/quotationManagement'

export const planCardUi = {
  body: 'p-0 sm:p-0',
  header: 'bp-plan-card__header'
}

export type CreateLineDraft = {
  key: string
  item_id: number | null
  item_label: string
  product_id: number | null
  product_label: string
  specifications: string
  unit: string
  quantity9: number | null
  estimated_quotation_date: AnyCalendarDate | null
  estimated_time_delivery: AnyCalendarDate | null
  remark: string
  current_quantity: number | null
}

function newCreateLineKey(): string {
  return `line-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`
}

function emptyCreateLine(): CreateLineDraft {
  return {
    key: newCreateLineKey(),
    item_id: null,
    item_label: '',
    product_id: null,
    product_label: '',
    specifications: '',
    unit: '',
    quantity9: null,
    estimated_quotation_date: null,
    estimated_time_delivery: null,
    remark: '',
    current_quantity: null
  }
}

function prDocumentModule(kind: PrDocumentApiKind): string {
  if (kind === 'tt') return 'REQUEST_PURCHASE'
  if (kind === 'nl') return 'REQUEST_PURCHASE_EXCEPTION'
  return 'REQUEST_INQUIRY'
}

function prDocumentTitleKey(kind: PrDocumentApiKind): string {
  if (kind === 'tt') return 'purchaseRequest.pageTitle'
  if (kind === 'nl') return 'purchaseRequestException.pageTitle'
  return 'requestInquiry.pageTitle'
}

export function useRequestInquiryPage(kind: PrDocumentApiKind = 'hh') {
  const { t } = useTranslation()
  const { formatNumber, formatDate, intlLocale } = useFormat()
  const moduleCode = prDocumentModule(kind)
  useHead(() => ({ title: t(prDocumentTitleKey(kind)) }))

  const requestInquiryApi = useRequestInquiry(kind)
  const lookupApi = useLookup()
  const auth = useAuth()
  const toast = useToast()
  const colLabel = useAgGridColumnLabel()
  
  const listLoading = ref(true)
  const listInitialized = ref(false)
  
  const activeBizDocId = ref<string | null>(null)
  const viewDetail = ref<RequestInquiryRow | null>(null)
  const viewDetailLoading = ref(false)
  const viewDetailError = ref<string | null>(null)
  const detailGridApi = shallowRef<GridApi | null>(null)
  const detailItemsLoading = ref(false)
  const detailLastError = ref<string | null>(null)
  
  const createSaving = ref(false)
  const createLookupsLoading = ref(false)
  const createFieldErrors = ref<Record<string, string>>({})
  const createForm = reactive({
    doc_no: '',
    doc_date: today(getLocalTimeZone()) as AnyCalendarDate | null,
    doc_status: 1 as number | null,
    customer_id: null as number | null,
    description: '',
    dept_id: null as number | null,
    pur_employee_id: null as number | null,
    employee_id: null as number | null,
    pur_hh: false,
    pur_tt: false,
    pur_nl: false,
    address: '',
    port_of_loading: ''
  })
  const createLines = ref<CreateLineDraft[]>([emptyCreateLine()])
  const departmentOptions = ref<DepartmentLookupItem[]>([])
  const employeeOptions = ref<EmployeeLookupItem[]>([])
  const docStatusOptions = ref<DocStatusLookupItem[]>([])

  const customerOptions = ref<SupplierCompanyLookupItem[]>([])
  const customerSelectLoading = ref(false)
  const customerSearchTerm = ref('')
  const customerSelectOpen = ref(false)
  const customerSelectMountRef = ref<HTMLElement | null>(null)
  const customerPage = ref(1)
  const customerLastPage = ref(1)
  const customerPageSize = 50
  let customerFetchSeq = 0
  let customerSearchTimer: ReturnType<typeof setTimeout> | null = null
  let customerSelectScrollEl: HTMLElement | null = null
  let customerScrollPollTimer: ReturnType<typeof setInterval> | null = null
  let customerScrollSetupTimer: ReturnType<typeof setTimeout> | null = null

  type LinePickerKind = 'item' | 'product'
  const linePickerOpen = ref(false)
  const linePickerKind = ref<LinePickerKind>('item')
  const linePickerLineKey = ref<string | null>(null)
  const linePickerSearch = ref('')
  const linePickerItemRows = ref<ItemLookupItem[]>([])
  const linePickerProductRows = ref<ProductLookupItem[]>([])
  const linePickerLoading = ref(false)
  let linePickerSearchTimer: ReturnType<typeof setTimeout> | null = null
  let linePickerFetchSeq = 0

  const overlayStackModalUi = {
    content: 'z-[80]',
    overlay: 'z-[70]'
  } as const

  const customerSelectItems = computed(() => {
    const map = new Map<number, { label: string, value: number }>()
    for (const item of customerOptions.value) {
      map.set(item.id, {
        value: item.id,
        label: `${item.company_code} · ${item.name}`
      })
    }
    return [...map.values()]
  })
  
  function createListDatasource(): IDatasource {
    return createServerSideDatasource<RequestInquiryRow>(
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
        if (!listInitialized.value) {
          listLoading.value = true
        }
        return requestInquiryApi.list(payload)
      },
      () => {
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
    createDatasource: createListDatasource
  })
  
  function getListRowId(params: { data?: RequestInquiryRow }): string {
    const row = params.data
    if (!row) return ''
    const raw = row.biz_doc_id ?? row.BizDocId
    return raw == null ? '' : String(raw)
  }
  
  function onListFilterChanged(event: FilterChangedEvent) {
    event.api.paginationGoToFirstPage()
    if (String(event.api.getGridOption('rowModelType') ?? '') === 'infinite') {
    event.api.purgeInfiniteCache()
    }
  }
  
  function resolveBizDocId(row: RequestInquiryRow): string | null {
    const raw = row.biz_doc_id ?? row.BizDocId
    if (raw == null || raw === '') return null
    return String(raw)
  }
  
  function createDetailDatasource(bizDocId: string): IDatasource {
    return createServerSideDatasource<RequestInquiryDetailRow>(
      50,
      (payload: GridRequestPayload, request: IGetRowsParams) => {
        const filterModel = (request.filterModel ?? {}) as Record<string, unknown>
        return {
          ...payload,
          filters: Object.keys(filterModel).length > 0 ? filterModel : undefined
        }
      },
      (payload) => {
        detailLastError.value = null
        detailItemsLoading.value = true
        return requestInquiryApi.listItems(bizDocId, payload)
      },
      () => {
        detailItemsLoading.value = false
      },
      (err) => {
        detailLastError.value = getApiErrorDisplay(err)
        detailItemsLoading.value = false
      }
    )
  }
  
  function replaceDetailDatasource(bizDocId: string): void {
    detailGridApi.value?.purgeInfiniteCache()
    detailGridApi.value?.setGridOption('datasource', createDetailDatasource(bizDocId))
  }
  
  const ITEM_QUOTES_CLICK_COLUMNS = new Set(['item_code', 'item_name', ITEM_QUOTES_COL_ID])
  const itemQuotesOpen = ref(false)
  const itemQuotesRow = ref<RequestInquiryDetailRow | null>(null)
  const itemQuotesInfo = computed(() => {
    const row = itemQuotesRow.value
    const qty = row?.quantity9 != null && row.quantity9 !== '' ? `${t('itemSupplierQuotes.quantity')}: ${formatNumber(row.quantity9 as number | string)} ${row.unit ?? ''}`.trim() : ''
    return { code: String(row?.item_code ?? ''), name: String(row?.item_name || row?.specifications || ''), meta: qty }
  })

  function onDetailCellClicked(event: CellClickedEvent<RequestInquiryDetailRow>) {
    const colId = String(event.colDef.colId ?? event.colDef.field ?? '')
    if (!event.data || !ITEM_QUOTES_CLICK_COLUMNS.has(colId)) return
    itemQuotesRow.value = event.data
    itemQuotesOpen.value = true
  }

  function loadItemQuotes() {
    return requestInquiryApi.getItemSupplierQuotes(String(itemQuotesRow.value?.row_id ?? '')).then(res => res.data)
  }

  function onDetailGridReady(params: GridReadyEvent) {
    detailGridApi.value = params.api
    params.api.addEventListener('cellClicked', onDetailCellClicked)
    if (activeBizDocId.value) {
      replaceDetailDatasource(activeBizDocId.value)
    }
  }
  
  function onDetailFilterChanged(event: FilterChangedEvent) {
    event.api.paginationGoToFirstPage()
    event.api.purgeInfiniteCache()
  }
  
  function refreshDetailGrid() {
    if (!activeBizDocId.value) return
    detailLastError.value = null
    replaceDetailDatasource(activeBizDocId.value)
  }
  
  function resetDetailPanelState() {
    detailLastError.value = null
    detailItemsLoading.value = false
    if (detailGridApi.value && !detailGridApi.value.isDestroyed()) {
      detailGridApi.value.setGridOption('datasource', undefined as unknown as IDatasource)
    }
    detailGridApi.value = null
  }
  
  const detailGridActions = computed<AgGridActionsConfig>(() => ({
    delete: { hide: true },
    edit: { hide: true }
  }))
  
  async function loadViewDetail(bizDocId: string) {
    activeBizDocId.value = bizDocId
    viewDetailLoading.value = true
    viewDetailError.value = null
    viewDetail.value = null
    try {
      const res = await requestInquiryApi.show(bizDocId)
      viewDetail.value = res.data ?? null
    } catch (err: unknown) {
      viewDetailError.value = getApiErrorDisplay(err)
      viewDetail.value = null
    } finally {
      viewDetailLoading.value = false
    }
  }
  
  function applyDetailFromApi(data: unknown) {
    viewDetail.value = (data as RequestInquiryRow | null) ?? null
    viewDetailLoading.value = false
  }
  
  useAgGridFormEditLoad(applyDetailFromApi)
  
  const gridActions = computed<AgGridActionsConfig>(() => ({
    getRowId: row => resolveBizDocId(row as RequestInquiryRow),
    onBeforeEditLoad: (id) => {
      activeBizDocId.value = String(id)
      viewDetailLoading.value = true
      viewDetailError.value = null
      viewDetail.value = null
      resetDetailPanelState()
    },
    onActionError: (error) => {
      viewDetailError.value = getApiErrorDisplay(error)
      viewDetail.value = null
      viewDetailLoading.value = false
    },
    delete: { hide: true },
    edit: {
      size: 'fullscreen',
      fetch: id => requestInquiryApi.show(String(id))
    }
  }))
  
  const listColumnDefs = computed<ColDef<RequestInquiryRow>[]>(() => [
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
      field: 'doc_no',
      headerName: colLabel('doc_no'),
      headerTooltip: colLabel('doc_no'),
      tooltipValueGetter: ({ value }) => String(value ?? ''),
      valueFormatter: ({ value }) => String(value ?? '')
    },
    {
      field: 'doc_date',
      headerName: colLabel('doc_date'),
      headerTooltip: colLabel('doc_date'),
      valueFormatter: ({ value }) => formatDate(value),
      tooltipValueGetter: ({ value }) => formatDate(value)
    },
    {
      field: 'customer_name',
      headerName: colLabel('customer_name'),
      headerTooltip: colLabel('customer_name'),
      tooltipValueGetter: ({ value }) => String(value ?? ''),
      valueFormatter: ({ value }) => String(value ?? '')
    },
    {
      field: 'employee_name',
      headerName: colLabel('request_officer'),
      headerTooltip: colLabel('request_officer'),
      tooltipValueGetter: ({ value }) => String(value ?? ''),
      valueFormatter: ({ value }) => String(value ?? '')
    }
  ])
  
  function formatDetailText(value: unknown): string {
    return value == null || value === '' ? '' : String(value)
  }
  
  const formatSelectedNumber = (value: unknown) => value == null ? '—' : formatNumber(value as number | string)
  const SELECTED_QUOTE_COLUMNS: { field: string, format: (row: RequestInquiryDetailRow) => string }[] = [
    { field: 'selected_supplier', format: row => formatDetailText(row.selected_supplier) || '—' },
    { field: 'selected_unit_price', format: row => row.selected_unit_price == null ? '—' : `${formatSelectedNumber(row.selected_unit_price)} ${row.selected_currency ?? ''}`.trim() },
    { field: 'selected_total_amount', format: row => formatSelectedNumber(row.selected_total_amount) },
    { field: 'selected_lead_time_days', format: row => formatSelectedNumber(row.selected_lead_time_days) },
    { field: 'selected_specification', format: row => formatDetailText(row.selected_specification) || '—' }
  ]

  const detailGridColumnDefs = computed<ColDef<RequestInquiryDetailRow>[]>(() => [
    ...detailColumnDefs.value.map(col => ITEM_QUOTES_CLICK_COLUMNS.has(String(col.field ?? ''))
      ? { ...col, cellClass: 'cursor-pointer text-primary hover:underline', headerTooltip: t('itemSupplierQuotes.clickHint') }
      : col),
    itemQuotesColDef<RequestInquiryDetailRow>(t)
  ])

  const detailColumnDefs = computed<ColDef<RequestInquiryDetailRow>[]>(() => {
    void intlLocale.value
    return [
      {
        field: 'item_code',
        headerName: colLabel('item_code'),
        headerTooltip: colLabel('item_code'),
        tooltipValueGetter: ({ value }) => value,
        valueFormatter: ({ value }) => value
      },
      {
        field: 'item_name',
        headerName: colLabel('item_name'),
        headerTooltip: colLabel('item_name'),
        tooltipValueGetter: ({ value }) => value,
        valueFormatter: ({ value }) => value
      },
      {
        field: 'project_name',
        headerName: colLabel('project_name'),
        headerTooltip: colLabel('project_name'),
        tooltipValueGetter: ({ value }) => value,
        valueFormatter: ({ value }) => value
      },
      {
        field: 'specifications',
        headerName: colLabel('specifications'),
        headerTooltip: colLabel('specifications'),
        tooltipValueGetter: ({ value }) => value,
        valueFormatter: ({ value }) => value
      },
      {
        field: 'unit',
        headerName: colLabel('unit'),
        headerTooltip: colLabel('unit'),
        tooltipValueGetter: ({ value }) => value,
        valueFormatter: ({ value }) => value
      },
      {
        field: 'quantity9',
        headerName: colLabel('quantity9'),
        headerTooltip: colLabel('quantity9'),
        tooltipValueGetter: ({ value }) => formatNumber(value),
        valueFormatter: ({ value }) => formatNumber(value)
      },
      {
        field: 'estimated_quotation_date',
        headerName: colLabel('estimated_quotation_date'),
        headerTooltip: colLabel('estimated_quotation_date'),
        tooltipValueGetter: ({ value }) => formatDate(value),
        valueFormatter: ({ value }) => formatDate(value)
      },
      {
        field: 'estimated_time_delivery',
        headerName: colLabel('estimated_time_delivery'),
        headerTooltip: colLabel('estimated_time_delivery'),
        tooltipValueGetter: ({ value }) => formatDate(value),
        valueFormatter: ({ value }) => formatDate(value)
      },
      {
        field: 'remark',
        headerName: colLabel('remark'),
        headerTooltip: colLabel('remark'),
        tooltipValueGetter: ({ value }) => formatDetailText(value),
        valueFormatter: ({ value }) => formatDetailText(value)
      },
      {
        field: 'current_quantity',
        headerName: colLabel('current_quantity'),
        headerTooltip: colLabel('current_quantity'),
        tooltipValueGetter: ({ value }) => formatNumber(value),
        valueFormatter: ({ value }) => formatNumber(value)
      },
      // Filled from the approved supplier quote (not PR columns), so no server-side sort/filter on Bravo.
      ...SELECTED_QUOTE_COLUMNS.map(({ field, format }) => ({
        field,
        headerName: colLabel(field),
        headerTooltip: colLabel(field),
        tooltipValueGetter: ({ data }: { data?: RequestInquiryDetailRow }) => format(data ?? {}),
        valueFormatter: ({ data }: { data?: RequestInquiryDetailRow }) => format(data ?? {}),
        ...QUOTATION_GRID_NO_SERVER_OPS
      })),
      // Status comes from request_inquiries_detail (procurement DB), so no server-side sort/filter on Bravo.
      { ...quotationStatusColDef<RequestInquiryDetailRow>('status', colLabel('status'), t), ...QUOTATION_GRID_NO_SERVER_OPS }
    ]
  })
  
  const quickView = useListQuickView<RequestInquiryRow, RequestInquiryDetailRow>({
    rowId: resolveBizDocId,
    load: async (row) => {
      const res = await requestInquiryApi.listItems(resolveBizDocId(row)!, { page: 1, per_page: 200 })
      const items = res.data?.items ?? []
      return { items, total: res.data?.pagination?.total ?? items.length }
    }
  })

  function getDetailRowId(params: { data?: RequestInquiryDetailRow }): string {
    const row = params.data
    if (!row) return ''
    const raw = row.row_id ?? row.rowId
    return raw == null ? '' : String(raw)
  }
  
  type PlanHeaderFieldFormat = 'text' | 'date' | 'money' | 'rate' | 'flag' | 'flags'
  
  type PlanHeaderInfoField = {
    key: string
    labelKey?: string
    format: PlanHeaderFieldFormat
    mono?: boolean
    emphasis?: boolean
    className?: string
  }

  type PlanHeaderRow = {
    className: string
    fields: PlanHeaderInfoField[]
  }
  
  const PLAN_HEADER_FIELD_ICONS: Record<string, string> = {
    customer_name: 'i-lucide-building-2',
    port_of_loading: 'i-lucide-map-pinned',
    dept_name: 'i-lucide-building',
    employee_name: 'i-lucide-user-round',
    purchase_officer_name: 'i-lucide-user-cog',
    pur_hh: 'i-lucide-message-circle-question',
    pur_tt: 'i-lucide-shopping-cart',
    pur_nl: 'i-lucide-triangle-alert',
    address: 'i-lucide-map-pin',
    description: 'i-lucide-align-left'
  }
  
type PlanHeaderAccent = {
  icon: string
  iconBox: string
  card: string
  value?: string
}

const PLAN_HEADER_INFO_ACCENT: Record<string, PlanHeaderAccent> = {
    customer_name: {
      icon: 'bp-accent-icon--emerald',
      iconBox: 'bp-accent-icon-box--emerald',
      card: 'bp-accent-card--emerald'
    },
    port_of_loading: {
    icon: 'bp-accent-icon--sky',
    iconBox: 'bp-accent-icon-box--sky',
    card: 'bp-accent-card--sky'
  },
    dept_name: {
    icon: 'bp-accent-icon--violet',
    iconBox: 'bp-accent-icon-box--violet',
    card: 'bp-accent-card--violet'
  },
    employee_name: {
      icon: 'bp-accent-icon--amber',
      iconBox: 'bp-accent-icon-box--amber',
      card: 'bp-accent-card--amber'
    },
    purchase_officer_name: {
    icon: 'bp-accent-icon--emerald',
    iconBox: 'bp-accent-icon-box--emerald',
    card: 'bp-accent-card--emerald'
  },
    pur_hh: {
      icon: 'bp-accent-icon--sky',
      iconBox: 'bp-accent-icon-box--sky',
      card: 'bp-accent-card--sky'
    },
    pur_tt: {
      icon: 'bp-accent-icon--violet',
      iconBox: 'bp-accent-icon-box--violet',
      card: 'bp-accent-card--violet'
    },
    pur_nl: {
    icon: 'bp-accent-icon--amber',
    iconBox: 'bp-accent-icon-box--amber',
    card: 'bp-accent-card--amber'
  },
  address: {
    icon: 'bp-accent-icon--rose',
    iconBox: 'bp-accent-icon-box--rose',
    card: 'bp-accent-card--rose'
    },
    description: {
    icon: 'bp-accent-icon--sky',
    iconBox: 'bp-accent-icon-box--sky',
      card: 'bp-accent-card--sky'
  }
}

const DEFAULT_HEADER_ACCENT: PlanHeaderAccent = {
  icon: 'bp-accent-icon--default',
  iconBox: 'bp-accent-icon-box--default',
  card: 'bp-accent-card--default'
}
  
  // Mỗi field là một ô trong lưới 4 cột (.bp-form-grid); className chỉ định độ rộng.
  const planHeaderRows: PlanHeaderRow[] = [
    {
      className: 'bp-form-grid',
      fields: [
        { key: 'customer_name', format: 'text', className: 'sm:col-span-2' },
        { key: 'dept_name', labelKey: 'division_name', format: 'text' },
        { key: 'purchase_officer_name', labelKey: 'purchase_officer', format: 'text' },
        { key: 'employee_name', labelKey: 'request_creator', format: 'text' },
        { key: 'request_flags', format: 'flags', className: 'sm:col-span-2 lg:col-span-3' }
      ]
    },
    {
      className: 'bp-form-grid',
      fields: [
        { key: 'description', format: 'text', className: 'sm:col-span-2 lg:col-span-4' },
        { key: 'address', format: 'text', className: 'sm:col-span-2' },
        { key: 'port_of_loading', format: 'text', className: 'sm:col-span-2' },
        { key: 'input_total_amount', format: 'money', emphasis: true, className: 'sm:col-span-2' },
        { key: 'selected_lines', format: 'text', className: 'sm:col-span-2' }
      ]
    }
  ]

  const PLAN_HEADER_FLAG_KEYS = ['pur_hh', 'pur_tt', 'pur_nl'] as const
  
  const planDocSubtitle = computed(() => {
    const row = viewDetail.value
    if (!row) return ''

    const docNo = formatDetailText(row.doc_no)
    const docDate = formatDate(row.doc_date)
    if (docNo && docDate) return `${docNo} · ${docDate}`

    return docNo || docDate
  })
  
  const planStatusLabel = computed(() => formatDetailText(viewDetail.value?.status))
  
  function planHeaderFieldIcon(key: string): string {
    return PLAN_HEADER_FIELD_ICONS[key] ?? 'i-lucide-circle-dot'
  }
  
  function planHeaderInfoAccent(key: string): PlanHeaderAccent {
    return PLAN_HEADER_INFO_ACCENT[key] ?? DEFAULT_HEADER_ACCENT
  }
  
  function formatHeaderFieldValue(field: string, format: PlanHeaderFieldFormat): string {
    const raw = viewDetail.value?.[field]
    if (format === 'date') {
      return formatDate(raw) || ''
    }
    if (format === 'money' || format === 'rate') {
      if (raw == null) return '—'
      const formatted = formatNumber(raw as number | string | null | undefined)
      if (!formatted) return ''
      return format === 'rate' ? `${formatted}%` : formatted
    }
  
    const text = formatDetailText(raw)
    return text || ''
  }

  function isHeaderFlagYes(key: string): boolean {
    return Number(viewDetail.value?.[key]) === 1
  }

  function resetCreateForm() {
    createFieldErrors.value = {}
    createForm.doc_no = ''
    createForm.doc_date = today(getLocalTimeZone())
    createForm.doc_status = 1
    createForm.customer_id = null
    createForm.description = ''
    createForm.dept_id = auth.user.value?.dept_id ?? null
    createForm.pur_employee_id = null
    createForm.employee_id = auth.user.value?.employee_id ?? null
    createForm.pur_hh = kind === 'hh'
    createForm.pur_tt = kind === 'tt'
    createForm.pur_nl = kind === 'nl'
    createForm.address = ''
    createForm.port_of_loading = ''
    createLines.value = [emptyCreateLine()]
    customerOptions.value = []
    customerSearchTerm.value = ''
    customerPage.value = 1
    customerLastPage.value = 1
    customerSelectOpen.value = false
    teardownCustomerSelectScroll()
  }

  async function suggestCreateDocNo() {
    try {
      const docDate = calendarDateToIso(createForm.doc_date) || undefined
      const res = await requestInquiryApi.nextDocNo(docDate ? { doc_date: docDate } : undefined)
      createForm.doc_no = String(res.data?.doc_no ?? '').trim()
    } catch {
      // Keep empty; backend will auto-generate on submit if blank.
    }
  }

  async function loadCreateLookups() {
    createLookupsLoading.value = true
    try {
      const [departmentsRes, employeesRes, docStatusesRes] = await Promise.all([
        lookupApi.getDepartments(),
        lookupApi.getEmployees(),
        lookupApi.getDocStatuses()
      ])
      departmentOptions.value = departmentsRes.data ?? []
      employeeOptions.value = employeesRes.data ?? []
      docStatusOptions.value = docStatusesRes.data ?? []
      if (
        createForm.doc_status != null
        && !docStatusOptions.value.some(item => item.id === createForm.doc_status)
        && docStatusOptions.value.length > 0
      ) {
        createForm.doc_status = docStatusOptions.value[0]?.id ?? null
      }
      await suggestCreateDocNo()
    } catch (err: unknown) {
      toast.add({
        title: getApiErrorDisplay(err),
        color: 'error',
        icon: 'i-lucide-circle-alert'
      })
    } finally {
      createLookupsLoading.value = false
    }
  }

  async function onCreateOpened() {
    resetCreateForm()
    await loadCreateLookups()
  }

  const gridCreate = computed<AgGridCreateConfig>(() => ({
    hide: !auth.hasFunction(moduleCode, 'CREATE'),
    size: 'fullscreen',
    label: t('common.createNew'),
    icon: 'i-lucide-plus',
    onPrepare: () => {
      void onCreateOpened()
    },
    onClosed: () => {
      resetCreateForm()
    }
  }))

  async function fetchCustomersForSelect(q: string, mode: 'reset' | 'append' = 'reset') {
    const seq = ++customerFetchSeq
    customerSelectLoading.value = true
    try {
      const page = mode === 'append' ? customerPage.value + 1 : 1
      const res = await lookupApi.getSupplierCompanies({
        q: q || undefined,
        page,
        per_page: customerPageSize
      })
      if (seq !== customerFetchSeq) return

      const items = res.data?.items ?? []
      customerLastPage.value = Math.max(1, Number(res.data?.pagination?.last_page ?? 1))

      if (mode === 'append') {
        const seen = new Set(customerOptions.value.map(item => item.id))
        const merged = [...customerOptions.value]
        for (const item of items) {
          if (seen.has(item.id)) continue
          seen.add(item.id)
          merged.push(item)
        }
        customerOptions.value = merged
        customerPage.value = page
      } else {
        customerOptions.value = items
        customerPage.value = 1
      }
    } catch {
      if (seq === customerFetchSeq) {
        customerOptions.value = []
        customerPage.value = 1
        customerLastPage.value = 1
      }
    } finally {
      if (seq === customerFetchSeq) {
        customerSelectLoading.value = false
        if (customerSelectOpen.value) {
          void nextTick().then(async () => {
            if (mode === 'reset') {
              await autoloadCustomerSelectUntilScrollableOrLastPage()
            }
            scheduleCustomerSelectScrollSetup()
          })
        }
      }
    }
  }

  function isCustomerSelectScrollable(el: HTMLElement) {
    const style = getComputedStyle(el)
    const overflowY = style.overflowY
    if (!['auto', 'scroll', 'overlay'].includes(overflowY)) return false
    return el.scrollHeight > el.clientHeight + 2
  }

  function isCustomerComboboxDropdownEl(el: HTMLElement): boolean {
    return Boolean(
      el.closest('[data-reka-combobox-content][data-state="open"]')
      || el.closest('[data-reka-select-content][data-state="open"]')
      || (
        el.closest('[role="listbox"]')
        && !el.closest('.bp-modal-body, .bp-create-form, .bp-plan-card')
      )
    )
  }

  function findCustomerSelectScrollEl(): HTMLElement | null {
    const mount = customerSelectMountRef.value
    if (mount) {
      const trigger = mount.querySelector<HTMLElement>('button, [role="combobox"], input')
      const controlsId = trigger?.getAttribute('aria-controls')
      if (controlsId) {
        const controlled = document.getElementById(controlsId)
        if (controlled) {
          const candidates = [
            controlled,
            ...Array.from(controlled.querySelectorAll<HTMLElement>(
              '.overflow-y-auto, [data-reka-combobox-viewport], [data-slot="viewport"]'
            ))
          ]
          for (const el of candidates) {
            if (isCustomerSelectScrollable(el) && isCustomerComboboxDropdownEl(el)) {
              return el
            }
          }
        }
      }
    }

    const contents = document.querySelectorAll<HTMLElement>(
      '[data-reka-combobox-content][data-state="open"], [data-reka-select-content][data-state="open"]'
    )
    for (let i = contents.length - 1; i >= 0; i--) {
      const content = contents[i]
      if (!content) continue
      const viewports = content.querySelectorAll<HTMLElement>(
        '.overflow-y-auto, [data-reka-combobox-viewport], [data-slot="viewport"]'
      )
      for (const viewport of viewports) {
        if (isCustomerSelectScrollable(viewport)) return viewport
      }
      if (isCustomerSelectScrollable(content)) return content
    }

    const listboxes = Array.from(document.querySelectorAll<HTMLElement>('[role="listbox"]'))
    for (let i = listboxes.length - 1; i >= 0; i--) {
      const listbox = listboxes[i]
      if (!listbox) continue
      const style = getComputedStyle(listbox)
      if (style.display === 'none' || style.visibility === 'hidden') continue
      if (!isCustomerComboboxDropdownEl(listbox)) continue
      let el: HTMLElement | null = listbox
      while (el) {
        if (isCustomerSelectScrollable(el)) return el
        el = el.parentElement
      }
    }

    return null
  }

  function stopCustomerScrollPoll() {
    if (customerScrollPollTimer) {
      clearInterval(customerScrollPollTimer)
      customerScrollPollTimer = null
    }
  }

  function stopCustomerScrollSetupRetries() {
    if (customerScrollSetupTimer) {
      clearTimeout(customerScrollSetupTimer)
      customerScrollSetupTimer = null
    }
  }

  function canLoadMoreCustomers() {
    return customerSelectOpen.value
      && !customerSelectLoading.value
      && customerPage.value < customerLastPage.value
  }

  function tryLoadMoreCustomersFromElement(el: HTMLElement) {
    if (!canLoadMoreCustomers()) return
    if (!isCustomerComboboxDropdownEl(el)) return
    if (!isCustomerSelectScrollable(el)) return
    const nearBottom = el.scrollTop + el.clientHeight >= el.scrollHeight - 64
    if (nearBottom) {
      void fetchCustomersForSelect(customerSearchTerm.value.trim(), 'append')
    }
  }

  function tryLoadMoreCustomersFromViewport() {
    if (!canLoadMoreCustomers()) return
    const el = customerSelectScrollEl ?? findCustomerSelectScrollEl()
    if (!el) return
    if (!customerSelectScrollEl) {
      customerSelectScrollEl = el
      customerSelectScrollEl.addEventListener('scroll', onCustomerSelectViewportScroll, { passive: true })
    }
    tryLoadMoreCustomersFromElement(el)
  }

  function onCustomerSelectDocumentScroll(event: Event) {
    if (!customerSelectOpen.value) return
    const target = event.target
    if (!(target instanceof HTMLElement)) return
    if (!isCustomerComboboxDropdownEl(target)) return
    customerSelectScrollEl = target
    tryLoadMoreCustomersFromElement(target)
  }

  function startCustomerScrollPoll() {
    stopCustomerScrollPoll()
    customerScrollPollTimer = setInterval(() => {
      if (!customerSelectOpen.value) return
      tryLoadMoreCustomersFromViewport()
    }, 250)
  }

  function teardownCustomerSelectScroll() {
    stopCustomerScrollPoll()
    stopCustomerScrollSetupRetries()
    document.removeEventListener('scroll', onCustomerSelectDocumentScroll, true)
    if (customerSelectScrollEl) {
      customerSelectScrollEl.removeEventListener('scroll', onCustomerSelectViewportScroll)
      customerSelectScrollEl = null
    }
  }

  function onCustomerSelectViewportScroll() {
    tryLoadMoreCustomersFromViewport()
  }

  async function setupCustomerSelectScroll() {
    teardownCustomerSelectScroll()
    await nextTick()
    await new Promise<void>((resolve) => {
      requestAnimationFrame(() => requestAnimationFrame(() => resolve()))
    })
    if (!customerSelectOpen.value) return

    document.addEventListener('scroll', onCustomerSelectDocumentScroll, true)

    const scrollEl = findCustomerSelectScrollEl()
    if (scrollEl) {
      customerSelectScrollEl = scrollEl
      customerSelectScrollEl.addEventListener('scroll', onCustomerSelectViewportScroll, { passive: true })
    }
    startCustomerScrollPoll()
  }

  function scheduleCustomerSelectScrollSetup(retries = 12) {
    stopCustomerScrollSetupRetries()
    let attempt = 0
    const tick = () => {
      if (!customerSelectOpen.value) return
      attempt++
      void setupCustomerSelectScroll()
      if (attempt < retries && customerSelectOpen.value && !customerSelectScrollEl) {
        customerScrollSetupTimer = setTimeout(tick, 80)
      }
    }
    tick()
  }

  async function autoloadCustomerSelectUntilScrollableOrLastPage() {
    let guard = 0
    while (
      guard < 10
      && customerSelectOpen.value
      && !customerSelectLoading.value
      && customerPage.value < customerLastPage.value
    ) {
      await setupCustomerSelectScroll()
      const el = customerSelectScrollEl ?? findCustomerSelectScrollEl()
      if (!el) return
      customerSelectScrollEl = el
      if (el.scrollHeight > el.clientHeight + 12) break
      guard++
      await fetchCustomersForSelect(customerSearchTerm.value.trim(), 'append')
    }
    await setupCustomerSelectScroll()
  }

  function bindCustomerSelectMount(el: Element | { $el?: Element } | null) {
    if (el instanceof HTMLElement) {
      customerSelectMountRef.value = el
      return
    }
    if (el && '$el' in el && el.$el instanceof HTMLElement) {
      customerSelectMountRef.value = el.$el
      return
    }
    customerSelectMountRef.value = null
  }

  function onCustomerSelectOpen(open: boolean) {
    customerSelectOpen.value = open
    if (!open) {
      teardownCustomerSelectScroll()
      return
    }
    createFieldErrors.value = { ...createFieldErrors.value, customer_id: '' }
    if (customerOptions.value.length === 0 && !customerSelectLoading.value) {
      void fetchCustomersForSelect(customerSearchTerm.value.trim(), 'reset')
    } else {
      scheduleCustomerSelectScrollSetup()
    }
  }

  watch(customerSearchTerm, (term) => {
    if (!customerSelectOpen.value) return
    if (customerSearchTimer) clearTimeout(customerSearchTimer)
    customerSearchTimer = setTimeout(() => {
      void fetchCustomersForSelect(term.trim(), 'reset')
    }, 300)
  })

  async function fetchLinePicker(q: string) {
    const seq = ++linePickerFetchSeq
    linePickerLoading.value = true
    try {
      if (linePickerKind.value === 'item') {
        const res = await lookupApi.getItems({ q: q || undefined, page: 1, per_page: 50 })
        if (seq !== linePickerFetchSeq) return
        linePickerItemRows.value = res.data?.items ?? []
      } else {
        const res = await lookupApi.getProducts({ q: q || undefined, page: 1, per_page: 50 })
        if (seq !== linePickerFetchSeq) return
        linePickerProductRows.value = res.data?.items ?? []
      }
    } catch {
      if (seq !== linePickerFetchSeq) return
      if (linePickerKind.value === 'item') linePickerItemRows.value = []
      else linePickerProductRows.value = []
    } finally {
      if (seq === linePickerFetchSeq) linePickerLoading.value = false
    }
  }

  function openLinePicker(kind: LinePickerKind, lineKey: string) {
    linePickerKind.value = kind
    linePickerLineKey.value = lineKey
    linePickerSearch.value = ''
    linePickerItemRows.value = []
    linePickerProductRows.value = []
    linePickerOpen.value = true
    void fetchLinePicker('')
  }

  function onLinePickerUpdateOpen(next: boolean) {
    linePickerOpen.value = next
    if (!next) {
      linePickerLineKey.value = null
      linePickerSearch.value = ''
      linePickerItemRows.value = []
      linePickerProductRows.value = []
    }
  }

  watch(linePickerSearch, (value) => {
    if (!linePickerOpen.value) return
    if (linePickerSearchTimer) clearTimeout(linePickerSearchTimer)
    linePickerSearchTimer = setTimeout(() => {
      void fetchLinePicker(value.trim())
    }, 300)
  })

  const linePickerGroups = computed<CommandPaletteGroup[]>(() => {
    const q = linePickerSearch.value.trim()
    if (linePickerKind.value === 'item') {
      return [{
        id: 'items',
        label: q ? t('requestInquiry.pickerSearchGroup', { q }) : t('requestInquiry.itemPickerGroup'),
        ignoreFilter: true,
        items: linePickerItemRows.value.map(item => ({
          label: `${item.code} · ${item.name}`,
          value: String(item.id)
        }))
      }]
    }
    return [{
      id: 'products',
      label: q ? t('requestInquiry.pickerSearchGroup', { q }) : t('requestInquiry.productPickerGroup'),
      ignoreFilter: true,
      items: linePickerProductRows.value.map(item => ({
        label: item.code ? `${item.code} · ${item.name}` : item.name,
        value: String(item.id)
      }))
    }]
  })

  const linePickerTitle = computed(() =>
    linePickerKind.value === 'item'
      ? t('requestInquiry.itemPickerTitle')
      : t('requestInquiry.productPickerTitle')
  )

  function applyLinePickerSelection(value: string | number | null | undefined) {
    const lineKey = linePickerLineKey.value
    if (!lineKey) return
    const line = createLines.value.find(row => row.key === lineKey)
    if (!line) return

    if (linePickerKind.value === 'item') {
      const selected = linePickerItemRows.value.find(item => String(item.id) === String(value ?? ''))
      if (!selected) return
      line.item_id = selected.id
      line.item_label = `${selected.code} · ${selected.name}`
      if (!line.unit) line.unit = selected.unit || ''
      createFieldErrors.value = { ...createFieldErrors.value, items: '' }
    } else {
      const selected = linePickerProductRows.value.find(item => String(item.id) === String(value ?? ''))
      if (!selected) return
      line.product_id = selected.id
      line.product_label = selected.code ? `${selected.code} · ${selected.name}` : selected.name
    }
    linePickerOpen.value = false
  }

  function addCreateLine() {
    createLines.value = [...createLines.value, emptyCreateLine()]
  }

  function removeCreateLine(lineKey: string) {
    if (createLines.value.length <= 1) {
      createLines.value = [emptyCreateLine()]
      return
    }
    createLines.value = createLines.value.filter(row => row.key !== lineKey)
  }

  function clearCreateLineItem(lineKey: string) {
    const line = createLines.value.find(row => row.key === lineKey)
    if (!line) return
    line.item_id = null
    line.item_label = ''
  }

  function clearCreateLineProduct(lineKey: string) {
    const line = createLines.value.find(row => row.key === lineKey)
    if (!line) return
    line.product_id = null
    line.product_label = ''
  }

  function validateCreateForm(): boolean {
    const errors: Record<string, string> = {}
    if (!String(createForm.doc_no ?? '').trim()) {
      errors.doc_no = t('requestInquiry.validation.docNoRequired')
    }
    if (!createForm.doc_date) {
      errors.doc_date = t('requestInquiry.validation.docDateRequired')
    }
    if (createForm.doc_status == null) {
      errors.doc_status = t('requestInquiry.validation.docStatusRequired')
    }
    if (!createForm.customer_id) {
      errors.customer_id = t('requestInquiry.validation.customerRequired')
    }
    if (!createForm.dept_id) {
      errors.dept_id = t('requestInquiry.validation.deptRequired')
    }
    if (!createForm.pur_employee_id) {
      errors.pur_employee_id = t('requestInquiry.validation.purEmployeeRequired')
    }
    const validLines = createLines.value.filter(
      row => row.item_id != null && Number(row.quantity9) > 0
    )
    if (validLines.length === 0) {
      errors.items = t('requestInquiry.validation.itemsRequired')
    }
    createFieldErrors.value = errors
    return Object.keys(errors).length === 0
  }

  async function submitCreate(close: () => void) {
    if (!validateCreateForm()) return
    createSaving.value = true
    createFieldErrors.value = {}
    try {
      const payload = {
        doc_no: createForm.doc_no.trim() || null,
        doc_date: calendarDateToIso(createForm.doc_date) || null,
        doc_status: createForm.doc_status,
        customer_id: createForm.customer_id,
        description: createForm.description.trim() || null,
        dept_id: createForm.dept_id,
        pur_employee_id: createForm.pur_employee_id,
        employee_id: createForm.employee_id || null,
        pur_hh: kind === 'hh',
        pur_tt: kind === 'tt',
        pur_nl: kind === 'nl',
        address: createForm.address.trim() || null,
        port_of_loading: createForm.port_of_loading.trim() || null,
        items: createLines.value
          .filter(row => row.item_id != null && Number(row.quantity9) > 0)
          .map(row => ({
            item_id: row.item_id,
            product_id: row.product_id || null,
            specifications: row.specifications.trim() || null,
            unit: row.unit.trim() || null,
            quantity9: Number(row.quantity9),
            estimated_quotation_date: calendarDateToIso(row.estimated_quotation_date) || null,
            estimated_time_delivery: calendarDateToIso(row.estimated_time_delivery) || null,
            remark: row.remark.trim() || null,
            current_quantity: row.current_quantity == null
              ? null
              : Number(row.current_quantity)
          }))
      }
      const res = await requestInquiryApi.create(payload)
      toast.add({
        title: getApiMessage(res) || t('common.saveSuccess'),
        color: 'success',
        icon: 'i-lucide-check'
      })
      listGrid.reload()
      close()
    } catch (err: unknown) {
      const list = getApiFieldErrors(err)
      if (list.length) {
        const next: Record<string, string> = {}
        for (const item of list) {
          const name = item.name.startsWith('items.') ? 'items' : item.name
          if (!next[name]) next[name] = item.message
        }
        createFieldErrors.value = next
        await nextTick()
      } else {
        toast.add({
          title: getApiErrorDisplay(err),
          color: 'error',
          icon: 'i-lucide-circle-alert'
        })
      }
    } finally {
      createSaving.value = false
    }
  }
  
  watch(activeBizDocId, (id) => {
    if (id && detailGridApi.value) {
      replaceDetailDatasource(id)
    }
  })

  return {
    t,
    colLabel,
    formatDate,
    planCardUi,
    listLoading,
    activeBizDocId,
    viewDetail,
    viewDetailLoading,
    viewDetailError,
    detailItemsLoading,
    detailLastError,
    gridActions,
    gridCreate,
    listColumnDefs,
    getListRowId,
    onListFilterChanged,
    detailGridActions,
    detailColumnDefs,
    detailGridColumnDefs,
    itemQuotesOpen,
    itemQuotesInfo,
    loadItemQuotes,
    onDetailCellClicked,
    quickView,
    getDetailRowId,
    onDetailGridReady,
    onDetailFilterChanged,
    refreshDetailGrid,
    planHeaderRows,
    PLAN_HEADER_FLAG_KEYS,
    planDocSubtitle,
    planStatusLabel,
    planHeaderFieldIcon,
    planHeaderInfoAccent,
    formatHeaderFieldValue,
    isHeaderFlagYes,
    loadViewDetail,
    createSaving,
    createLookupsLoading,
    createFieldErrors,
    createForm,
    createLines,
    departmentOptions,
    employeeOptions,
    docStatusOptions,
    customerSelectItems,
    customerSearchTerm,
    customerSelectLoading,
    onCustomerSelectOpen,
    bindCustomerSelectMount,
    linePickerOpen,
    linePickerSearch,
    linePickerLoading,
    linePickerGroups,
    linePickerTitle,
    openLinePicker,
    onLinePickerUpdateOpen,
    applyLinePickerSelection,
    addCreateLine,
    removeCreateLine,
    clearCreateLineItem,
    clearCreateLineProduct,
    submitCreate,
    overlayStackModalUi
  }
}
