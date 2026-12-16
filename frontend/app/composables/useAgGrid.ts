import type { GridApi, IDatasource, ICellEditorComp, ICellEditorParams, IGetRowsParams } from 'ag-grid-community'
import { computed, inject, provide, ref, type InjectionKey, type Ref, type WatchSource } from 'vue'
import { useTranslation } from 'i18next-vue'

export function gotoFirstPageInfiniteGrid(api: GridApi): void {
  api.paginationGoToFirstPage()
}

export interface GridListResponse<T> {
  data: {
    items: T[]
    pagination?: {
      total: number
    }
    meta?: {
      has_assigned_quotations?: boolean
    }
  }
}

export interface GridRequestPayload {
  [key: string]: unknown
  page: number
  per_page: number
  sort?: string
  order?: string
  filters?: Record<string, unknown>
}

export type AgGridModalSize = 'sm' | 'md' | 'lg' | 'xl' | '2xl' | 'full' | 'fullscreen'

export interface AgGridCreateConfig {
  hide?: boolean
  size?: AgGridModalSize
  label?: string
  icon?: string
  tooltip?: string
  disabled?: boolean
  onPrepare?: () => void
  onClosed?: () => void
}

export interface AgGridActionIconConfig {
  hide?: boolean
  icon?: string
  tooltip?: string
}

export type AgGridRowId = number | string

export interface AgGridRowActionTraits<TRow = unknown> {
  hide?: boolean
  show?: (row: TRow) => boolean
  disabled?: (row: TRow) => boolean
}

export interface AgGridEditActionConfig<TRow = unknown>
  extends AgGridActionIconConfig, AgGridRowActionTraits<TRow> {
  size?: AgGridModalSize
  idField?: string
  fetch?: (id: AgGridRowId) => Promise<unknown>
  onClick?: (row: TRow) => void
}

export interface AgGridDeleteActionConfig<TRow = unknown>
  extends AgGridActionIconConfig, AgGridRowActionTraits<TRow> {
  idField?: string
  remove?: (id: AgGridRowId) => Promise<unknown>
  onConfirm?: (row: TRow) => void
  message?: string
  confirmLabel?: string
  cancelLabel?: string
  color?: string
  variant?: string
}

export interface AgGridActionsLegacyHandlers<TRow = unknown> {
  onEdit?: (row: TRow) => void
  onConfirmDelete?: (row: TRow) => void
  onDelete?: (row: TRow) => void
  hideEdit?: boolean
  hideDelete?: boolean
  disableEdit?: (row: TRow) => boolean
  disableDelete?: (row: TRow) => boolean
  showEdit?: (row: TRow) => boolean
  showDelete?: (row: TRow) => boolean
  deleteQuestion?: string
}

export interface AgGridActionsConfig<TRow = unknown> extends AgGridActionsLegacyHandlers<TRow> {
  hide?: boolean
  showRowActions?: (row: TRow) => boolean
  extraActions?: AgGridRowExtraAction<TRow>[]
  idField?: string
  getRowId?: (row: unknown) => AgGridRowId | null
  onEditLoad?: (data: unknown) => void | Promise<void>
  onBeforeEditLoad?: (id: AgGridRowId) => void | Promise<void>
  onDeleted?: (response?: unknown) => void | Promise<void>
  onActionError?: (error: unknown, action: 'edit' | 'delete') => void
  edit?: boolean | AgGridEditActionConfig<TRow>
  delete?: boolean | AgGridDeleteActionConfig<TRow>
}

export interface AgGridResolvedCreateUi {
  show: boolean
  label: string
  icon: string
  tooltip?: string
  disabled: boolean
  size?: AgGridModalSize
}

export interface AgGridResolvedEditUi {
  enabled: boolean
  icon: string
  tooltip: string
  size?: AgGridModalSize
}

export interface AgGridResolvedDeleteUi {
  enabled: boolean
  icon: string
  tooltip: string
  message: string
  confirmLabel: string
  cancelLabel: string
  color: string
  variant: string
}

export interface AgGridResolvedActionsUi {
  showColumn: boolean
  edit: AgGridResolvedEditUi
  delete: AgGridResolvedDeleteUi
}

export type AgGridFormModalMode = 'create' | 'edit'

export interface AgGridFormModalSlotProps<TRow = unknown> {
  mode: AgGridFormModalMode
  row: TRow | null
  close: () => void
}

export interface AgGridFormModalGroupSlotProps<TRow = unknown> {
  mode: AgGridFormModalMode
  row: TRow | null
  close: () => void
}

export interface AgGridFormModalCreateSlotProps {
  close: () => void
}

export interface AgGridFormModalEditSlotProps<TRow = unknown> {
  row: TRow
  close: () => void
}

export interface AgGridCreateLegacyProps {
  label?: string
  icon?: string
  disabled?: boolean
}

export function isCreateButtonVisible(
  create: boolean | AgGridCreateConfig | undefined
): boolean {
  if (create === true) return true
  if (create === false || create == null) return false
  return create.hide !== true
}

export function isActionsColumnVisible(
  actions: boolean | AgGridActionsConfig | undefined
): boolean {
  if (actions === true) return true
  if (actions === false || actions == null) return false
  return actions.hide !== true
}

function resolveActionToggle(
  value: boolean | AgGridActionIconConfig | undefined,
  defaultEnabled: boolean
): { enabled: boolean, config: AgGridActionIconConfig } {
  if (value === false) return { enabled: false, config: {} }
  if (value === true) return { enabled: true, config: {} }
  if (value == null) return { enabled: defaultEnabled, config: {} }
  if (value.hide === true) return { enabled: false, config: value }
  return { enabled: true, config: value }
}

export function resolveAgGridCreateUi(
  create: boolean | AgGridCreateConfig | undefined,
  legacy: AgGridCreateLegacyProps,
  defaults: { label: string, icon: string }
): AgGridResolvedCreateUi {
  const show = isCreateButtonVisible(create)
  const cfg = typeof create === 'object' && create != null ? create : {}

  return {
    show,
    label: cfg.label ?? legacy.label ?? defaults.label,
    icon: cfg.icon ?? legacy.icon ?? defaults.icon,
    tooltip: cfg.tooltip,
    disabled: cfg.disabled ?? legacy.disabled ?? false,
    size: cfg.size
  }
}

export function resolveAgGridActionsUi(
  actions: boolean | AgGridActionsConfig | undefined,
  defaults: {
    editIcon: string
    editTooltip: string
    deleteIcon: string
    deleteTooltip: string
    deleteColor: string
    deleteVariant: string
    deleteMessage: string
    deleteConfirmLabel: string
    deleteCancelLabel: string
  }
): AgGridResolvedActionsUi {
  const showColumn = isActionsColumnVisible(actions)
  const cfg = typeof actions === 'object' && actions != null ? actions : {}

  const editToggle = resolveActionToggle(cfg.edit, true)
  const editCfg = editToggle.config as AgGridEditActionConfig

  const deleteToggle = resolveActionToggle(cfg.delete, true)
  const deleteCfg = deleteToggle.config as AgGridDeleteActionConfig

  return {
    showColumn,
    edit: {
      enabled: editToggle.enabled,
      icon: editCfg.icon ?? defaults.editIcon,
      tooltip: editCfg.tooltip ?? defaults.editTooltip,
      size: editCfg.size
    },
    delete: {
      enabled: deleteToggle.enabled,
      icon: deleteCfg.icon ?? defaults.deleteIcon,
      tooltip: deleteCfg.tooltip ?? defaults.deleteTooltip,
      message: deleteCfg.message ?? defaults.deleteMessage,
      confirmLabel: deleteCfg.confirmLabel ?? defaults.deleteConfirmLabel,
      cancelLabel: deleteCfg.cancelLabel ?? defaults.deleteCancelLabel,
      color: deleteCfg.color ?? defaults.deleteColor,
      variant: deleteCfg.variant ?? defaults.deleteVariant
    }
  }
}

export interface AgGridRowExtraAction<TRow = unknown> {
  key: string
  icon: string
  tooltip?: string
  color?: string
  variant?: string
  message?: string
  confirmLabel?: string
  cancelLabel?: string
  show?: (row: TRow) => boolean
  disabled?: (row: TRow) => boolean
  onClick?: (row: TRow) => void
  onConfirm?: (row: TRow) => void
}

export function resolveAgGridRowId(
  row: unknown,
  idField = 'id'
): AgGridRowId | null {
  if (row == null || typeof row !== 'object') return null
  const raw = (row as Record<string, unknown>)[idField]
  if (raw == null || raw === '') return null
  if (typeof raw === 'number' && Number.isFinite(raw)) return raw
  if (typeof raw === 'string' && raw.trim() !== '') return raw
  const n = Number(raw)
  if (Number.isFinite(n)) return n
  return String(raw)
}

export function unwrapAgGridApiData<T = unknown>(res: unknown): T {
  if (res != null && typeof res === 'object' && 'data' in (res as object)) {
    return (res as { data: T }).data
  }
  return res as T
}

function wireAgGridApiRowHandlers(
  state: AgGridRowActionsState,
  actions: AgGridActionsConfig
): AgGridRowActionsState {
  const result = { ...state }
  const defaultIdField = actions.idField ?? 'id'
  const resolveId = (row: unknown, field?: string) => {
    if (actions.getRowId) return actions.getRowId(row)
    return resolveAgGridRowId(row, field ?? defaultIdField)
  }

  const editCfg = actionConfigObject(actions.edit)
  const deleteCfg = actionConfigObject(actions.delete)

  if (!result.onEdit && editCfg.fetch) {
    result.onEdit = (row) => {
      const id = resolveId(row, editCfg.idField)
      if (id == null) return
      void (async () => {
        try {
          await actions.onBeforeEditLoad?.(id)
          const res = await editCfg.fetch!(id)
          await actions.onEditLoad?.(unwrapAgGridApiData(res))
        } catch (error) {
          actions.onActionError?.(error, 'edit')
        }
      })()
    }
  }

  if (!result.onConfirmDelete && deleteCfg.remove) {
    result.onConfirmDelete = (row) => {
      const id = resolveId(row, deleteCfg.idField)
      if (id == null) return
      void (async () => {
        try {
          const response = await deleteCfg.remove!(id)
          await actions.onDeleted?.(response)
        } catch (error) {
          actions.onActionError?.(error, 'delete')
        }
      })()
    }
  }

  return result
}

function actionConfigObject<T extends AgGridActionIconConfig>(
  value: boolean | T | undefined
): T {
  if (value != null && typeof value === 'object') return value
  return {} as T
}

export function buildRowActionsFromActionsConfig(
  actions: boolean | AgGridActionsConfig | undefined
): AgGridRowActionsState | undefined {
  if (actions == null || actions === true || actions === false) return undefined

  const editCfg = actionConfigObject(actions.edit)
  const deleteCfg = actionConfigObject(actions.delete)

  const onEdit = editCfg.onClick ?? actions.onEdit
  const onConfirmDelete = deleteCfg.onConfirm ?? actions.onConfirmDelete ?? actions.onDelete

  const state: AgGridRowActionsState = {
    onEdit,
    onConfirmDelete,
    hideEdit: editCfg.hide ?? actions.hideEdit,
    hideDelete: deleteCfg.hide ?? actions.hideDelete,
    disableEdit: editCfg.disabled ?? actions.disableEdit,
    disableDelete: deleteCfg.disabled ?? actions.disableDelete,
    showEdit: editCfg.show ?? actions.showEdit,
    showDelete: deleteCfg.show ?? actions.showDelete,
    showRowActions: actions.showRowActions,
    extraActions: actions.extraActions,
    editIcon: editCfg.icon,
    editTooltip: editCfg.tooltip,
    deleteIcon: deleteCfg.icon,
    deleteTooltip: deleteCfg.tooltip,
    deleteColor: deleteCfg.color,
    deleteVariant: deleteCfg.variant,
    deleteQuestion: deleteCfg.message ?? actions.deleteQuestion,
    confirmLabel: deleteCfg.confirmLabel,
    cancelLabel: deleteCfg.cancelLabel
  }

  return wireAgGridApiRowHandlers(state, actions)
}

export function mergeGridContextWithActions(
  parentContext: Record<string, unknown> | undefined,
  actions: boolean | AgGridActionsConfig | undefined
): Record<string, unknown> {
  const parent = parentContext ?? {}
  const fromActions = buildRowActionsFromActionsConfig(actions)
  const parentRow = (parent.rowActions ?? {}) as AgGridRowActionsState
  const mergedRow = fromActions ? { ...fromActions, ...parentRow } : parentRow

  if (!fromActions && Object.keys(mergedRow).length === 0) {
    return { ...parent }
  }

  return { ...parent, rowActions: mergedRow }
}

export interface AgGridRowActionsState<TRow = unknown> {
  onEdit?: (data: TRow) => void
  onConfirmDelete?: (data: TRow) => void
  hideEdit?: boolean
  hideDelete?: boolean
  editTooltip?: string
  editIcon?: string
  deleteIcon?: string
  deleteColor?: string
  deleteVariant?: string
  deleteTooltip?: string
  deleteQuestion?: string
  cancelLabel?: string
  confirmLabel?: string
  disableEdit?: (data: TRow) => boolean
  disableDelete?: (data: TRow) => boolean
  showEdit?: (data: TRow) => boolean
  showDelete?: (data: TRow) => boolean
  showRowActions?: (data: TRow) => boolean
  extraActions?: AgGridRowExtraAction<TRow>[]
}

export type AgGridContextWithRowActions<TRow = unknown> = {
  rowActions: AgGridRowActionsState<TRow>
} & Record<string, unknown>

export function bracketEncodeNestedFilterRoot(
  rootKey: string,
  records: Record<string, unknown>
): Record<string, unknown> {
  const flat: Record<string, unknown> = {}

  function walk(prefix: string, val: unknown): void {
    if (val === undefined) return

    if (val === null) {
      flat[prefix] = ''
      return
    }

    if (Array.isArray(val)) {
      val.forEach((item, i) => walk(`${prefix}[${i}]`, item))
      return
    }

    if (typeof val === 'object') {
      for (const [k, v] of Object.entries(val as Record<string, unknown>)) {
        walk(`${prefix}[${k}]`, v)
      }
      return
    }

    flat[prefix] = val
  }

  for (const [colKey, model] of Object.entries(records)) {
    walk(`${rootKey}[${colKey}]`, model)
  }

  return flat
}

export function expandGridHttpQuery(payload: GridRequestPayload): Record<string, unknown> {
  const { filters, ...rest } = payload
  const out: Record<string, unknown> = { ...rest }

  if (filters != null && typeof filters === 'object' && Object.keys(filters).length > 0) {
    Object.assign(out, bracketEncodeNestedFilterRoot('filters', filters))
  }

  return out
}

export function createServerSideDatasource<T>(
  pageSize: number,
  buildPayload: (payload: GridRequestPayload, request: IGetRowsParams) => GridRequestPayload,
  fetcher: (params: Record<string, unknown>) => Promise<GridListResponse<T>>,
  onSuccess?: (items: T[]) => void,
  onError?: (error: unknown) => void
): IDatasource {
  return {
    getRows: async (params: IGetRowsParams) => {
      try {
        const { startRow = 0, endRow = pageSize, sortModel = [], filterModel = {} } = params
        const blockSize = Math.max(1, endRow - startRow)

        const payload: GridRequestPayload = {
          page: Math.floor(startRow / blockSize) + 1,
          per_page: blockSize,
          skip_total: startRow > 0
        }

        const primarySort = sortModel[0]
        if (primarySort?.colId) {
          payload.sort = primarySort.colId
          payload.order = primarySort.sort ?? 'asc'
        }

        const finalPayload = buildPayload(payload, {
          startRow,
          endRow,
          sortModel,
          filterModel,
          successCallback: params.successCallback,
          failCallback: params.failCallback
        } as IGetRowsParams)

        const res = await fetcher(expandGridHttpQuery(finalPayload))
        const { items, pagination } = res.data

        onSuccess?.(items)

        const total = pagination?.total
        const lastRow = typeof total === 'number'
          ? total
          : (items.length < blockSize ? startRow + items.length : undefined)
        params.successCallback(items, lastRow)
      } catch (error) {
        onError?.(error)
        params.failCallback()
      }
    }
  }
}

const AG_GRID_LOCALE_KEYS = [
  'page',
  'more',
  'to',
  'of',
  'firstPage',
  'previousPage',
  'nextPage',
  'lastPage',
  'pageSizeSelectorLabel',
  'pageLastRowUnknown',
  'loadingOoo',
  'loadingError',
  'noRowsToShow',
  'noMatchingRows',
  'exportingOoo',
  'sortAscending',
  'sortDescending',
  'sortUnSort',
  'filterOoo',
  'empty',
  'equals',
  'notEqual',
  'lessThan',
  'lessThanOrEqual',
  'greaterThan',
  'greaterThanOrEqual',
  'inRange',
  'contains',
  'notContains',
  'startsWith',
  'endsWith',
  'blank',
  'notBlank',
  'before',
  'after',
  'andCondition',
  'orCondition',
  'applyFilter',
  'resetFilter',
  'clearFilter',
  'cancelFilter',
  'textFilter',
  'numberFilter',
  'dateFilter',
  'setFilter',
  'pinColumn',
  'pinLeft',
  'pinRight',
  'noPin',
  'valueAggregation',
  'autosizeThisColumn',
  'autosizeAllColumns',
  'groupBy',
  'ungroupBy',
  'resetColumns',
  'expandAll',
  'collapseAll',
  'copy',
  'ctrlC',
  'copyWithHeaders',
  'copyWithGroupHeaders',
  'cut',
  'paste',
  'export',
  'csvExport',
  'excelExport',
  'separator',
  'thousandSeparator',
  'decimalSeparator',
  'rowDragRow',
  'rowDragRows',
  'invalidDate',
  'invalidNumber',
  'invalidBigInt',
  'invalidSelectionValidation',
  'tooltipValidationErrorSeparator',
  'ariaChecked',
  'ariaUnchecked',
  'ariaIndeterminate',
  'ariaRowSelectAll',
  'ariaHeaderSelection',
  'ariaFilteringOperator',
  'ariaMenuColumn',
  'ariaFilterColumn',
  'ariaFilterMenuOpen',
  'ariaFilterInput',
  'ariaDateFilterInput',
  'ariaInputEditor',
  'ariaLabelColumnMenu',
  'ariaLabelColumnFilter',
  'ariaLabelTooltip',
  'ariaPageSizeSelectorLabel',
  'ariaSortableColumn',
  'ariaColumnFiltered',
  'ariaToggleCellValue',
  'ariaPendingChange',
  'ariaDeferSkeletonCellLoading',
  'ariaSkeletonCellLoading',
  'ariaSkeletonCellLoadingFailed',
  'ariaValidationErrorPrefix'
] as const

export function useAgGridLocaleText() {
  const { t } = useTranslation()

  return computed(() => {
    const out: Record<string, string> = {}
    for (const key of AG_GRID_LOCALE_KEYS) {
      out[key] = t(`agGrid.locale.${key}`)
    }
    return out
  })
}

/** Cột ag-grid trùng label form → dùng common.* (tránh nhân đôi locale). */
const AG_GRID_COLUMN_COMMON_LABEL: Record<string, string> = {
  assignee_name: 'common.personInCharge',
  person_in_charge_username: 'common.personInCharge',
  requested_specification: 'common.requestedSpecification',
  specifications: 'common.requestedSpecification',
  address: 'common.address',
  cancel_reason: 'common.cancellationReason',
  code: 'common.code',
  company_name: 'common.supplierName',
  created_at: 'common.createdAt',
  dept_name: 'common.department',
  description: 'common.content',
  email: 'common.email',
  full_name: 'common.fullName',
  item_code: 'common.itemCode',
  item_name: 'common.itemName',
  invoice_item_name: 'common.invoiceItemName',
  manufacturer: 'common.manufacturer',
  name: 'common.name',
  original_amount: 'common.amount',
  original_amount9: 'common.amount',
  quantity: 'common.quantity',
  quantity9: 'common.quantity',
  quotation_code: 'common.quotationCode',
  quote_valid_until: 'common.quoteValidUntil',
  status: 'common.status',
  tax_rate: 'common.vatRate',
  tax_reg_no: 'common.taxCode',
  tel: 'common.phone',
  total_amount: 'common.totalAmount',
  unit: 'common.unit'
}

export function useAgGridColumnLabel() {
  const { t, i18next } = useTranslation()

  return (fieldKey: string) => {
    const commonKey = AG_GRID_COLUMN_COMMON_LABEL[fieldKey]
    if (commonKey && i18next.exists(commonKey)) {
      return String(t(commonKey))
    }
    const fullKey = `agGrid.columns.${fieldKey}`
    return i18next.exists(fullKey) ? String(t(fullKey)) : fieldKey.replaceAll('_', ' ')
  }
}

export function withAgGridRowPermissions<TRow>(
  _permissions: unknown,
  actions: AgGridRowActionsState<TRow>
): AgGridRowActionsState<TRow> {
  return actions
}

export const AG_GRID_FORM_HANDLERS_KEY: InjectionKey<AgGridFormHandlers> = Symbol('ag-grid-form-handlers')

export interface AgGridFormHandlers {
  reset?: () => void
  onEditLoad?: (data: unknown) => void | Promise<void>
  refreshForm?: () => void
  formModalFooterVisible?: Ref<boolean>
}

export function useAgGridFormReset(reset: () => void): void {
  provide(AG_GRID_FORM_HANDLERS_KEY, { reset })
}

export function useAgGridFormEditLoad(
  apply: (data: unknown) => void | Promise<void>
): void {
  provide(AG_GRID_FORM_HANDLERS_KEY, { onEditLoad: apply })
}

export function useAgGridForm(options: AgGridFormHandlers): {
  refreshForm: () => void
  formKey: Ref<number>
} {
  const formKey = ref(0)

  function refreshForm(): void {
    options.reset?.()
    formKey.value += 1
  }

  provide(AG_GRID_FORM_HANDLERS_KEY, { ...options, refreshForm })

  return { refreshForm, formKey }
}

export const AG_GRID_INFINITE_LIST_KEY = Symbol('ag-grid-infinite-list')

export interface AgGridInfiniteListRegistration {
  createDatasource: () => IDatasource
  reloadDeps?: WatchSource | WatchSource[]
  loadError: Ref<string | null>
  loadErrorTitle?: string
  setReload: (fn: (() => void) | null) => void
  claimAsPrimaryGrid: (instanceUid: number) => boolean
  isPrimaryGrid: (instanceUid: number) => boolean
  releasePrimaryGrid: (instanceUid: number) => void
}

export interface AgGridInfiniteListOptions {
  createDatasource: () => IDatasource
  reloadDeps?: WatchSource | WatchSource[]
  loadError?: Ref<string | null>
  loadErrorTitle?: string
}

export function useAgGridInfiniteList(options: AgGridInfiniteListOptions) {
  let reloadFn: (() => void) | null = null
  let primaryGridUid: number | null = null
  const loadError = options.loadError ?? ref<string | null>(null)

  const registration: AgGridInfiniteListRegistration = {
    createDatasource: options.createDatasource,
    reloadDeps: options.reloadDeps,
    loadError,
    loadErrorTitle: options.loadErrorTitle,
    setReload(fn) {
      reloadFn = fn
    },
    claimAsPrimaryGrid(instanceUid) {
      if (primaryGridUid == null) {
        primaryGridUid = instanceUid
        return true
      }
      return primaryGridUid === instanceUid
    },
    isPrimaryGrid(instanceUid) {
      return primaryGridUid === instanceUid
    },
    releasePrimaryGrid(instanceUid) {
      if (primaryGridUid === instanceUid) {
        primaryGridUid = null
      }
    }
  }

  provide(AG_GRID_INFINITE_LIST_KEY, registration)

  function reload(): void {
    loadError.value = null
    reloadFn?.()
  }

  return { reload, loadError }
}

export function useAgGridInfiniteListInject(): AgGridInfiniteListRegistration | null {
  return inject(AG_GRID_INFINITE_LIST_KEY, null)
}

export interface ToggleSelectCellEditorParams extends ICellEditorParams {
  values?: string[]
  searchable?: boolean
  searchPlaceholder?: string
  searchEmptyText?: string
}

function normalizeSelectSearchText(value: unknown): string {
  return String(value ?? '').trim().toLocaleLowerCase()
}

function matchesSelectSearch(option: string, query: string): boolean {
  if (!query) return true
  return normalizeSelectSearchText(option).includes(query)
}

export class ToggleSelectCellEditor implements ICellEditorComp {
  private eGui!: HTMLDivElement

  private listEl!: HTMLDivElement

  private searchInput: HTMLInputElement | null = null

  private emptyEl: HTMLParagraphElement | null = null

  private params!: ToggleSelectCellEditorParams

  private initialValue = ''

  private committed = false

  private nextValue: string | null = null

  private allValues: string[] = []

  private ready = false

  init(params: ToggleSelectCellEditorParams): void {
    this.params = params
    this.initialValue = String(params.value ?? '').trim()
    this.committed = false
    this.nextValue = null
    this.ready = false
    this.allValues = (params.values ?? []).filter(value => String(value ?? '').trim() !== '')

    this.eGui = document.createElement('div')
    this.eGui.className = 'ag-toggle-select-editor'

    if (params.searchable) {
      const searchWrap = document.createElement('div')
      searchWrap.className = 'ag-toggle-select-editor__search'

      this.searchInput = document.createElement('input')
      this.searchInput.type = 'search'
      this.searchInput.className = 'ag-toggle-select-editor__search-input'
      this.searchInput.placeholder = params.searchPlaceholder ?? 'Search…'
      this.searchInput.setAttribute('autocomplete', 'off')
      this.searchInput.setAttribute('spellcheck', 'false')
      this.searchInput.addEventListener('mousedown', (event) => {
        event.stopPropagation()
      })
      this.searchInput.addEventListener('keydown', (event) => {
        event.stopPropagation()
      })
      this.searchInput.addEventListener('input', () => {
        this.renderOptions(this.searchInput?.value ?? '')
      })

      searchWrap.appendChild(this.searchInput)
      this.eGui.appendChild(searchWrap)
    }

    this.listEl = document.createElement('div')
    this.listEl.className = 'ag-toggle-select-editor__list'
    this.listEl.setAttribute('role', 'listbox')
    this.eGui.appendChild(this.listEl)

    this.emptyEl = document.createElement('p')
    this.emptyEl.className = 'ag-toggle-select-editor__empty'
    this.emptyEl.hidden = true
    this.emptyEl.textContent = params.searchEmptyText ?? 'No results'
    this.eGui.appendChild(this.emptyEl)

    this.renderOptions('')
  }

  private renderOptions(query: string): void {
    const normalizedQuery = normalizeSelectSearchText(query)
    const filtered = this.allValues.filter(value => matchesSelectSearch(value, normalizedQuery))

    this.listEl.replaceChildren()
    this.listEl.hidden = filtered.length === 0
    if (this.emptyEl) {
      this.emptyEl.hidden = filtered.length > 0
    }

    for (const value of filtered) {
      const option = document.createElement('button')
      option.type = 'button'
      option.className = 'ag-toggle-select-editor__option'
      option.setAttribute('role', 'option')
      option.textContent = value
      if (value === this.initialValue) {
        option.classList.add('ag-toggle-select-editor__option--selected')
        option.setAttribute('aria-selected', 'true')
      }
      option.addEventListener('mousedown', (event) => {
        event.preventDefault()
        event.stopPropagation()
      })
      option.addEventListener('click', (event) => {
        event.preventDefault()
        event.stopPropagation()
        if (!this.ready) return
        this.committed = true
        this.nextValue = value === this.initialValue ? null : value
        this.params.stopEditing()
      })
      this.listEl.appendChild(option)
    }
  }

  getGui(): HTMLElement {
    return this.eGui
  }

  afterGuiAttached(): void {
    requestAnimationFrame(() => {
      this.ready = true
    })

    if (this.searchInput) {
      this.searchInput.focus()
      this.searchInput.select()
      return
    }

    const selected = this.eGui.querySelector<HTMLButtonElement>('.ag-toggle-select-editor__option--selected')
    const first = this.eGui.querySelector<HTMLButtonElement>('.ag-toggle-select-editor__option')
    ;(selected ?? first)?.focus()
  }

  isPopup(): boolean {
    return true
  }

  getValue(): string | null {
    if (!this.committed) {
      return this.initialValue
    }
    return this.nextValue
  }
}
