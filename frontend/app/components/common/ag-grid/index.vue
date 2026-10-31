<script setup lang="ts">
import type {
  CellClassFunc,
  CellKeyDownEvent,
  ColDef,
  FilterChangedEvent,
  GridReadyEvent,
  PaginationChangedEvent,
  GridApi,
  ICellRendererParams,
  IDatasource,
  SelectionColumnDef,
  SelectionChangedEvent,
  SortChangedEvent,
  Theme,
  ValueFormatterFunc,
  ValueFormatterParams
} from 'ag-grid-community'
import { computed, defineComponent, getCurrentInstance, h, inject, markRaw, onBeforeMount, onBeforeUnmount, onMounted, ref, shallowRef, toValue, unref, useAttrs, useSlots, watch } from 'vue'
import { themeQuartz } from 'ag-grid-community'
import { AgGridVue } from 'ag-grid-vue3'
import { useTranslation } from 'i18next-vue'
import {
  type AgGridActionsConfig,
  type AgGridCreateConfig,
  type AgGridRowActionsState,
  type AgGridRowExtraAction,
  AG_GRID_FORM_HANDLERS_KEY,
  buildRowActionsFromActionsConfig,
  isActionsColumnVisible,
  resolveAgGridActionsUi,
  resolveAgGridCreateUi,
  useAgGridColumnLabel,
  useAgGridInfiniteListInject,
  useAgGridLocaleText
} from '~/composables/useAgGrid'
import { getApiErrorDisplay, getApiMessage } from '~/utils/response'
import {
  buildTreeGroups,
  createTreeDatasource,
  flattenTreeRows,
  isAgTreeGroupRow,
  resolveTreeDataField
} from './treeData'
import './ag-grid.page.css'

type AgGridBindings = Record<string, unknown>
const pageSize = defineModel<number>('pageSize', { default: 10 })

const { t } = useTranslation()
const toast = useToast()
const slots = useSlots()

const props = withDefaults(defineProps<{
  loading?: boolean
  showSkeletonOnLoading?: boolean
  skeletonRows?: number
  gridClass?: string
  theme?: Theme
  localeText?: Record<string, string>
  tooltipShowMode?: 'whenTruncated' | 'standard'
  tooltipShowDelay?: number
  animateRows?: boolean
  pagination?: boolean
  paginationPageSizeSelector?: number[]
  defaultColDef?: ColDef
  useInfiniteDefaults?: boolean
  maxBlocksInCache?: number
  syncInfinitePagination?: boolean
  resetToFirstPageOnFilterSort?: boolean
  filters?: boolean
  sortable?: boolean
  checkbox?: boolean
  radio?: boolean
  selectionColumn?: boolean
  selectionColumnDef?: SelectionColumnDef
  actions?: boolean | AgGridActionsConfig
  actionsColumnDef?: Partial<ColDef>
  refresh?: boolean | (() => IDatasource)
  create?: boolean | AgGridCreateConfig
  createLabel?: string
  createIcon?: string
  createDisabled?: boolean
  formModalTitle?: string
  formModalUi?: Record<string, string>
  cellClipboard?: boolean
  treeData?: string | false | null
  createDatasource?: () => IDatasource
}>(), {
  loading: false,
  showSkeletonOnLoading: true,
  skeletonRows: 4,
  gridClass: 'w-full',
  theme: undefined,
  localeText: undefined,
  tooltipShowMode: 'whenTruncated',
  tooltipShowDelay: 500,
  animateRows: true,
  pagination: false,
  paginationPageSizeSelector: () => [10, 20, 30, 40, 50, 60, 70, 80, 90, 100],
  defaultColDef: undefined,
  useInfiniteDefaults: true,
  maxBlocksInCache: 5,
  syncInfinitePagination: true,
  resetToFirstPageOnFilterSort: true,
  filters: false,
  sortable: false,
  checkbox: false,
  radio: false,
  selectionColumn: false,
  selectionColumnDef: undefined,
  actions: false,
  actionsColumnDef: undefined,
  refresh: false,
  create: false,
  createLabel: undefined,
  createIcon: 'i-lucide-plus',
  createDisabled: false,
  formModalTitle: undefined,
  cellClipboard: true,
  treeData: false,
  createDatasource: undefined
})

const treeField = computed(() => resolveTreeDataField(props.treeData))
const treeCollapsedKeys = ref(new Set<string>())
const treeLoading = ref(false)

function toggleTreeGroup(key: string): void {
  const next = new Set(treeCollapsedKeys.value)
  if (next.has(key)) next.delete(key)
  else next.add(key)
  treeCollapsedKeys.value = next

  const api = gridApiRef.value
  if (!api || api.isDestroyed()) return
  if (String(api.getGridOption('rowModelType') ?? '') === 'infinite') {
    api.purgeInfiniteCache()
  }
}

const infiniteList = useAgGridInfiniteListInject()
const formHandlers = inject(AG_GRID_FORM_HANDLERS_KEY, null)
const gridApiRef = shallowRef<GridApi | null>(null)
const gridInstanceUid = getCurrentInstance()?.uid ?? 0
const isPageInfiniteListOwner = ref(false)

onBeforeMount(() => {
  if (props.refresh === true && infiniteList?.claimAsPrimaryGrid) {
    isPageInfiniteListOwner.value = infiniteList.claimAsPrimaryGrid(gridInstanceUid)
  }
})

const resolvedCreateUi = computed(() =>
  resolveAgGridCreateUi(
    props.create,
    {
      label: props.createLabel,
      icon: props.createIcon,
      disabled: props.createDisabled
    },
    { label: t('common.createNew'), icon: 'i-lucide-plus' }
  )
)

const resolvedActionsUi = computed(() =>
  resolveAgGridActionsUi(props.actions, {
    editIcon: 'i-lucide-eye',
    editTooltip: t('common.viewDetail'),
    deleteIcon: 'i-lucide-trash-2',
    deleteTooltip: t('common.delete'),
    deleteColor: 'error',
    deleteVariant: 'soft',
    deleteMessage: '',
    deleteConfirmLabel: t('common.agree'),
    deleteCancelLabel: t('common.cancel')
  })
)

const showRefreshButton = computed(
  () => props.refresh === true || typeof props.refresh === 'function'
)

const showCreateButton = computed(() => resolvedCreateUi.value.show)

const hasExtraActions = computed(() => Boolean(slots['extra-actions']))

const showToolbar = computed(() => showRefreshButton.value || showCreateButton.value || hasExtraActions.value)

const formModalOpen = ref(false)
const formModalMode = ref<'create' | 'edit'>('create')
const formModalRow = ref<unknown>(null)

const hasFormModalShell = computed(
  () => Boolean(
    resolvedCreateUi.value.size
    || resolvedActionsUi.value.edit.size
    || useFormModalGroupBody.value
  )
)

const formModalSize = computed(() => {
  if (formModalMode.value === 'create') {
    return resolvedCreateUi.value.size ?? 'lg'
  }
  return resolvedActionsUi.value.edit.size ?? 'lg'
})

function openFormModal(mode: 'create' | 'edit', row: unknown = null) {
  formModalMode.value = mode
  formModalRow.value = row
  formModalOpen.value = true
}

function closeFormModal() {
  formModalOpen.value = false
}

function resolveCreateConfig(): AgGridCreateConfig {
  return typeof props.create === 'object' && props.create != null ? props.create : {}
}

function handleDefaultActionError(error: unknown, _action: 'edit' | 'delete') {
  toast.add({
    title: getApiErrorDisplay(error),
    color: 'error',
    icon: 'i-lucide-circle-alert'
  })
}

function handleDefaultDeleted(response?: unknown) {
  const message = getApiMessage(response)
  if (message) {
    toast.add({
      title: message,
      color: 'success',
      icon: 'i-lucide-check'
    })
  }
  clearReloadError()
  reloadDatasource()
}

function runFormReset(): void {
  if (formHandlers?.refreshForm) {
    formHandlers.refreshForm()
    return
  }
  formHandlers?.reset?.()
}

function resolveActionsConfig(): AgGridActionsConfig {
  const raw = typeof props.actions === 'object' && props.actions != null ? props.actions : {}
  return {
    ...raw,
    onEditLoad: raw.onEditLoad ?? (async (data) => {
      await formHandlers?.onEditLoad?.(data)
    }),
    onActionError: raw.onActionError ?? handleDefaultActionError,
    onDeleted: raw.onDeleted ?? handleDefaultDeleted
  }
}

function onFormModalClosed() {
  runFormReset()
  if (formModalMode.value === 'create') {
    resolveCreateConfig().onClosed?.()
  }
  formModalRow.value = null
  emit('form-modal-closed')
}

const formModalSlotProps = computed(() => ({
  mode: formModalMode.value,
  row: formModalRow.value,
  close: closeFormModal
}))

const useFormModalCreateBody = computed(
  () => formModalMode.value === 'create' && Boolean(slots['form-modal-create'])
)

const useFormModalEditBody = computed(
  () => formModalMode.value === 'edit' && Boolean(slots['form-modal-edit'])
)

const useFormModalGroupBody = computed(() => Boolean(slots['form-modal-group']))

const defaultFormModalHeaderText = computed(() => {
  if (props.formModalTitle) return props.formModalTitle
  return formModalMode.value === 'edit' ? t('common.edit') : t('common.createNew')
})

const hasFormModalHeader = computed(() => {
  if (formModalMode.value === 'create' && slots['form-modal-create-header']) return true
  if (formModalMode.value === 'edit' && slots['form-modal-edit-header']) return true
  if (slots['form-modal-group-header']) return true
  if (slots['form-modal-header']) return true
  if (formModalMode.value === 'create' && useFormModalCreateBody.value) return true
  if (formModalMode.value === 'edit' && useFormModalEditBody.value) return true
  if (useFormModalGroupBody.value) return true
  return Boolean(props.formModalTitle)
})

const showDefaultFormModalHeader = computed(() => {
  if (formModalMode.value === 'create' && slots['form-modal-create-header']) return false
  if (formModalMode.value === 'edit' && slots['form-modal-edit-header']) return false
  if (slots['form-modal-group-header']) return false
  if (slots['form-modal-header']) return false
  return (
    (formModalMode.value === 'create' && useFormModalCreateBody.value)
    || (formModalMode.value === 'edit' && useFormModalEditBody.value)
    || useFormModalGroupBody.value
    || Boolean(props.formModalTitle)
  )
})

const hasFormModalFooter = computed(() => {
  if (formModalMode.value === 'create' && slots['form-modal-create-footer']) return true
  if (formModalMode.value === 'edit' && slots['form-modal-edit-footer']) return true
  if (slots['form-modal-group-footer']) return true
  return Boolean(slots['form-modal-footer'])
})

const hasDynamicFormModalFooter = computed(
  () => formHandlers?.formModalFooterVisible != null
)

const formModalFooterVisible = computed(() => {
  const visible = formHandlers?.formModalFooterVisible
  return visible == null ? true : visible.value
})

const shouldRenderFormModalFooter = computed(() => {
  if (hasDynamicFormModalFooter.value) {
    return formModalFooterVisible.value
  }
  return hasFormModalFooter.value
})

const formModalUi = computed(() => props.formModalUi)

function onCreateClick() {
  const createCfg = resolveCreateConfig()
  const hasGroupSlot = useFormModalGroupBody.value
  const hasCreateSlot = Boolean(slots['form-modal-create'])
  if (hasGroupSlot || hasCreateSlot) {
    runFormReset()
  } else if (!hasGroupSlot && !hasCreateSlot) {
    emit('create')
  }
  createCfg.onPrepare?.()
  if (resolvedCreateUi.value.size || useFormModalGroupBody.value) {
    openFormModal('create')
  }
}

function resolveInnerDatasourceFactory(): (() => IDatasource) | undefined {
  if (typeof props.refresh === 'function') return props.refresh
  if (props.createDatasource) return props.createDatasource
  if (isPageInfiniteListOwner.value && infiniteList?.createDatasource) {
    return infiniteList.createDatasource
  }
  return undefined
}

function resolveDatasourceFactory(): (() => IDatasource) | undefined {
  const inner = resolveInnerDatasourceFactory()
  if (!inner) return undefined
  const field = treeField.value
  if (!field) return inner
  return () => createTreeDatasource(inner, {
    field,
    blankLabel: t('agGrid.locale.blank'),
    collapsedKeys: () => treeCollapsedKeys.value,
    onFetchStart: () => { treeLoading.value = true },
    onFetchEnd: () => { treeLoading.value = false }
  })
}

function clearReloadError(): void {
  if (isPageInfiniteListOwner.value && infiniteList?.loadError) {
    infiniteList.loadError.value = null
  }
}

const infiniteListLoadError = computed(() =>
  isPageInfiniteListOwner.value ? (infiniteList?.loadError.value ?? null) : null
)

const infiniteListLoadErrorTitle = computed(() => {
  const custom = infiniteList?.loadErrorTitle
  if (custom === '') return undefined
  if (custom) return custom
  return t('common.loadErrorTitle')
})

const infiniteListLoadErrorActions = computed(() => {
  if (!infiniteListLoadError.value) return undefined
  return [{
    label: t('common.retry'),
    onClick: onRefreshClick
  }]
})

function reloadDatasource(): void {
  const api = gridApiRef.value
  if (!api) return
  const factory = resolveDatasourceFactory()
  if (factory) {
    api.purgeInfiniteCache()
    api.setGridOption('datasource', factory())
    return
  }
  if (props.refresh === true || typeof props.refresh === 'function') {
    api.purgeInfiniteCache()
  }
}

watch(treeField, (next, prev) => {
  treeCollapsedKeys.value = new Set()
  treeLoading.value = false
  if (next === prev) return
  reloadDatasource()
})

function onRefreshClick(): void {
  clearReloadError()
  reloadDatasource()
}

const emit = defineEmits<{
  (e: 'page-size-changed', value: number, event: PaginationChangedEvent): void
  (e: 'grid-ready', event: GridReadyEvent): void
  (e: 'pagination-changed', event: PaginationChangedEvent): void
  (e: 'filter-changed', event: FilterChangedEvent): void
  (e: 'sort-changed', event: SortChangedEvent): void
  (e: 'selection-changed', event: SelectionChangedEvent): void
  (e: 'create'): void
  (e: 'form-modal-closed'): void
}>()

watch(
  () => {
    if (!isPageInfiniteListOwner.value) return null
    const deps = infiniteList?.reloadDeps
    if (deps == null) return null
    const sources = Array.isArray(deps) ? deps : [deps]
    return sources.map(source => toValue(source))
  },
  (next, prev) => {
    if (next == null || prev == null) return
    clearReloadError()
    reloadDatasource()
  }
)

const attrs = useAttrs()
const UCheckbox = resolveComponent('UCheckbox')
const URadioGroup = resolveComponent('URadioGroup')
const UTooltip = resolveComponent('UTooltip')
const UButton = resolveComponent('UButton')
const UPopover = resolveComponent('UPopover')
const UIcon = resolveComponent('UIcon')
const ACTIONS_OVERLAY_UI = { content: 'z-[61]' }
const ACTIONS_OVERLAY_CONTENT = { class: 'z-[61]' }

const agGridLocaleText = useAgGridLocaleText()
const colLabel = useAgGridColumnLabel()
const showSkeleton = computed(
  () => (props.loading || treeLoading.value) && props.showSkeletonOnLoading
)
const rowIndexes = computed(() => Array.from({ length: Math.max(1, props.skeletonRows) }, (_, i) => i))
const defaultTheme = themeQuartz.withParams({
  accentColor: 'var(--ui-primary)',
  backgroundColor: 'var(--ui-bg)',
  foregroundColor: 'var(--ui-text)',
  headerBackgroundColor: 'var(--ui-bg-elevated)',
  headerTextColor: 'var(--ui-text)',
  headerFontWeight: 600,
  headerFontSize: 13,
  headerHeight: 48,
  borderColor: 'var(--ui-border)',
  borderRadius: 10,
  wrapperBorderRadius: 0,
  rowHeight: 44,
  fontSize: 13,
  cellHorizontalPadding: 14,
  oddRowBackgroundColor: 'color-mix(in oklab, var(--ui-primary) 2.5%, var(--ui-bg))',
  rowHoverColor: 'color-mix(in oklab, var(--ui-primary) 6%, var(--ui-bg-elevated))',
  selectedRowBackgroundColor: 'color-mix(in oklab, var(--ui-primary) 11%, var(--ui-bg-elevated))',
  columnBorder: false,
  rowBorder: true,
  headerColumnBorder: false,
  spacing: 6,
  iconSize: 16
})
const resolvedTheme = computed(() => props.theme ?? defaultTheme)
const resolvedLocaleText = computed(() => props.localeText ?? unref(agGridLocaleText))
const CurrentPageHeaderCheckbox = defineComponent({
  props: {
    params: {
      type: Object,
      required: true
    }
  },
  setup(props) {
    const headerCheckboxValue = ref<boolean | 'indeterminate'>(false)
    const applyingHeaderSelection = ref(false)

    const syncCheckboxState = () => {
      if (applyingHeaderSelection.value) return
      const api = (props.params as { api: GridApi }).api
      const page = api.paginationGetCurrentPage()
      const currentPageSize = api.paginationGetPageSize()
      const start = page * currentPageSize
      const end = start + currentPageSize
      let pageRowCount = 0
      let selectableRowCount = 0
      let selectedSelectableCount = 0

      api.forEachNode((node) => {
        const rowIndex = node.rowIndex ?? -1
        if (rowIndex >= start && rowIndex < end) {
          pageRowCount++
          if (node.selectable !== false) {
            selectableRowCount++
            if (node.isSelected()) selectedSelectableCount++
          }
        }
      })

      const hasDisabledRows = selectableRowCount < pageRowCount
      const allSelectableRowsSelected = selectableRowCount > 0 && selectedSelectableCount === selectableRowCount
      const hasPartialSelection = selectedSelectableCount > 0 && selectedSelectableCount < selectableRowCount

      if (selectableRowCount === 0 || selectedSelectableCount === 0) {
        headerCheckboxValue.value = false
        return
      }

      if (hasPartialSelection) {
        headerCheckboxValue.value = 'indeterminate'
        return
      }

      if (allSelectableRowsSelected) {
        headerCheckboxValue.value = hasDisabledRows ? 'indeterminate' : true
      }
    }

    const toggleCurrentPage = (value: boolean) => {
      const api = (props.params as { api: GridApi }).api
      const page = api.paginationGetCurrentPage()
      const currentPageSize = api.paginationGetPageSize()
      const start = page * currentPageSize
      const end = start + currentPageSize
      applyingHeaderSelection.value = true
      api.forEachNode((node) => {
        const rowIndex = node.rowIndex ?? -1
        if (rowIndex >= start && rowIndex < end && node.selectable !== false) node.setSelected(value)
      })
      applyingHeaderSelection.value = false
      syncCheckboxState()
    }

    const toggleFromHeaderCheckbox = () => {
      toggleCurrentPage(headerCheckboxValue.value !== true)
    }

    onMounted(() => {
      const api = (props.params as { api: GridApi }).api
      api.addEventListener('selectionChanged', syncCheckboxState)
      api.addEventListener('paginationChanged', syncCheckboxState)
      api.addEventListener('modelUpdated', syncCheckboxState)
      syncCheckboxState()
    })

    onBeforeUnmount(() => {
      const api = (props.params as { api: GridApi }).api
      api.removeEventListener('selectionChanged', syncCheckboxState)
      api.removeEventListener('paginationChanged', syncCheckboxState)
      api.removeEventListener('modelUpdated', syncCheckboxState)
    })

    return () => h('div', { class: 'ag-grid-header-checkbox w-full h-full flex items-center justify-center' }, [
      h(UCheckbox, {
        'modelValue': headerCheckboxValue.value,
        'size': 'md',
        'onUpdate:modelValue': toggleFromHeaderCheckbox
      })
    ])
  }
})

const CurrentPageRowRadio = defineComponent({
  props: {
    params: {
      type: Object,
      required: true
    }
  },
  setup(props) {
    const selected = ref(false)
    const disabled = ref(false)

    const cellParams = computed(() => props.params as ICellRendererParams)
    const rowValue = computed(() => String(cellParams.value.node.id ?? cellParams.value.node.rowIndex ?? ''))
    const radioGroupName = computed(() => {
      const ctx = cellParams.value.context as { radioGroupName?: string } | undefined
      return ctx?.radioGroupName ?? 'ag-grid-radio'
    })

    const syncRadioState = () => {
      const node = cellParams.value.node
      selected.value = node.isSelected() === true
      disabled.value = node.selectable === false
    }

    const onSelect = (value: string | undefined) => {
      if (!value || disabled.value) return
      cellParams.value.node.setSelected(true, true)
      syncRadioState()
    }

    onMounted(() => {
      const api = cellParams.value.api
      api.addEventListener('selectionChanged', syncRadioState)
      api.addEventListener('modelUpdated', syncRadioState)
      syncRadioState()
    })

    onBeforeUnmount(() => {
      const api = cellParams.value.api
      api.removeEventListener('selectionChanged', syncRadioState)
      api.removeEventListener('modelUpdated', syncRadioState)
    })

    return () => h('div', { class: 'w-full h-full flex items-center justify-center' }, [
      h(URadioGroup, {
        'modelValue': selected.value ? rowValue.value : undefined,
        'name': radioGroupName.value,
        'items': [{ value: rowValue.value }],
        'disabled': disabled.value,
        'onUpdate:modelValue': onSelect
      })
    ])
  }
})

const AgTreeGroupCellRenderer = defineComponent({
  props: {
    params: {
      type: Object,
      required: true
    }
  },
  setup(props) {
    const params = computed(() => props.params as ICellRendererParams & {
      context?: {
        agTree?: {
          field: string
          toggle: (key: string) => void
          isCollapsed: (key: string) => boolean
        }
      }
    })

    return () => {
      const data = params.value.data as Record<string, unknown> | undefined
      const agTree = params.value.context?.agTree
      if (!data || !agTree) return null

      if (isAgTreeGroupRow(data)) {
        const expanded = !agTree.isCollapsed(data.__agTreeKey)
        const formatter = params.value.colDef?.valueFormatter
        let label = String(data.__agTreeKey ?? '')
        if (typeof formatter === 'function') {
          const formatted = (formatter as ValueFormatterFunc)({
            ...params.value,
            value: data[agTree.field] ?? data.__agTreeKey,
            data
          } as ValueFormatterParams)
          if (formatted != null && String(formatted).trim() !== '') {
            label = String(formatted).trim()
          }
        }
        return h('button', {
          type: 'button',
          class: 'ag-grid-tree-toggle',
          onClick: (event: Event) => {
            event.preventDefault()
            event.stopPropagation()
            agTree.toggle(data.__agTreeKey)
          }
        }, [
          h(UIcon as never, {
            name: expanded ? 'i-lucide-chevron-down' : 'i-lucide-chevron-right',
            class: 'size-4 shrink-0'
          }),
          h('span', { class: 'ag-grid-tree-toggle__label truncate' }, label),
          h('span', { class: 'ag-grid-tree-toggle__count' }, String(data.__agTreeCount))
        ])
      }

      return h('span', { class: 'ag-grid-tree-leaf-placeholder' }, '')
    }
  }
})

const InlineAgGridRowActions = defineComponent({
  props: {
    params: {
      type: Object,
      required: true
    }
  },
  setup(props) {
    const params = computed(() => props.params as ICellRendererParams & { context?: { rowActions?: AgGridRowActionsState } })
    const ctx = computed(() => params.value.context?.rowActions)
    const row = computed(() => params.value.data)

    const deleteDisabled = computed(() => {
      if (!ctx.value?.disableDelete || row.value == null) return false
      return ctx.value.disableDelete(row.value)
    })
    const editDisabled = computed(() => {
      if (!ctx.value?.disableEdit || row.value == null) return false
      return ctx.value.disableEdit(row.value)
    })
    const showEdit = computed(() => {
      if (row.value == null || isAgTreeGroupRow(row.value)) return false
      if (ctx.value?.hideEdit || !ctx.value?.onEdit) return false
      if (!resolvedActionsUi.value.edit.enabled && !ctx.value.onEdit) return false
      if (!ctx.value.showEdit) return true
      return ctx.value.showEdit(row.value)
    })
    const showDelete = computed(() => {
      if (row.value == null || isAgTreeGroupRow(row.value)) return false
      if (ctx.value?.hideDelete || !ctx.value?.onConfirmDelete) return false
      if (!resolvedActionsUi.value.delete.enabled && !ctx.value.onConfirmDelete) return false
      if (!ctx.value.showDelete) return true
      return ctx.value.showDelete(row.value)
    })

    function resolveEditIcon() {
      return ctx.value?.editIcon ?? resolvedActionsUi.value.edit.icon
    }

    function resolveEditTooltip() {
      return ctx.value?.editTooltip ?? resolvedActionsUi.value.edit.tooltip
    }

    function resolveDeleteIcon() {
      return ctx.value?.deleteIcon ?? resolvedActionsUi.value.delete.icon
    }

    function resolveDeleteTooltip() {
      return ctx.value?.deleteTooltip ?? resolvedActionsUi.value.delete.tooltip
    }

    function resolveDeleteMessage() {
      return ctx.value?.deleteQuestion ?? resolvedActionsUi.value.delete.message
    }

    function resolveDeleteConfirmLabel() {
      return ctx.value?.confirmLabel ?? resolvedActionsUi.value.delete.confirmLabel
    }

    function resolveDeleteCancelLabel() {
      return ctx.value?.cancelLabel ?? resolvedActionsUi.value.delete.cancelLabel
    }

    function resolveDeleteColor() {
      return ctx.value?.deleteColor ?? resolvedActionsUi.value.delete.color
    }

    function resolveDeleteVariant() {
      return ctx.value?.deleteVariant ?? resolvedActionsUi.value.delete.variant
    }

    function isExtraVisible(a: AgGridRowExtraAction): boolean {
      if (row.value == null) return false
      if (a.show) return a.show(row.value)
      return true
    }

    function isExtraDisabled(a: AgGridRowExtraAction): boolean {
      if (row.value == null) return true
      if (a.disabled) return a.disabled(row.value)
      return false
    }

    return () => {
      if (!ctx.value || row.value == null || isAgTreeGroupRow(row.value)) return null
      if (ctx.value.showRowActions && !ctx.value.showRowActions(row.value)) return null

      const actionNodes: any[] = []
      for (const a of ctx.value.extraActions ?? []) {
        if (!isExtraVisible(a)) continue
        const actionColor = (a.color ?? 'neutral') as never
        const actionVariant = (a.variant ?? 'soft') as never
        const actionButton = () => h(UButton as never, {
          color: actionColor,
          variant: actionVariant,
          size: 'xs',
          square: true,
          icon: a.icon,
          class: 'rounded-md',
          disabled: isExtraDisabled(a),
          onClick: a.message ? undefined : () => a.onClick?.(row.value)
        })

        if (a.message) {
          const confirmLabel = a.confirmLabel ?? resolvedActionsUi.value.delete.confirmLabel
          const cancelLabel = a.cancelLabel ?? resolvedActionsUi.value.delete.cancelLabel
          actionNodes.push(h(UPopover as never, {
            arrow: true,
            dismissible: false,
            ui: ACTIONS_OVERLAY_UI,
            content: { side: 'bottom', align: 'end', class: 'z-[61]' }
          }, {
            default: () => h(UTooltip as never, {
              text: a.tooltip ?? '',
              ui: ACTIONS_OVERLAY_UI,
              content: ACTIONS_OVERLAY_CONTENT
            }, {
              default: actionButton
            }),
            content: ({ close }: { close: () => void }) => h('div', { class: 'w-64 space-y-3 p-3' }, [
              h('p', { class: 'text-sm text-muted' }, a.message),
              h('div', { class: 'flex items-center justify-between gap-2' }, [
                h(UButton as never, {
                  size: 'xs',
                  color: actionColor,
                  disabled: isExtraDisabled(a),
                  onClick: () => {
                    if (!isExtraDisabled(a)) {
                      const handler = a.onConfirm ?? a.onClick
                      handler?.(row.value)
                    }
                    close()
                  }
                }, () => confirmLabel),
                h(UButton as never, { size: 'xs', variant: 'ghost', onClick: close }, () => cancelLabel)
              ])
            ])
          }))
          continue
        }

        actionNodes.push(h(UTooltip as never, {
          text: a.tooltip ?? '',
          ui: ACTIONS_OVERLAY_UI,
          content: ACTIONS_OVERLAY_CONTENT
        }, {
          default: actionButton
        }))
      }

      if (showEdit.value) {
        actionNodes.push(h(UTooltip as never, {
          text: resolveEditTooltip(),
          ui: ACTIONS_OVERLAY_UI,
          content: ACTIONS_OVERLAY_CONTENT
        }, {
          default: () => h(UButton as never, {
            color: 'primary',
            variant: 'soft',
            size: 'xs',
            square: true,
            icon: resolveEditIcon(),
            class: 'rounded-md',
            disabled: editDisabled.value,
            onClick: () => {
              const data = row.value
              ctx.value?.onEdit?.(data)
              if (resolvedActionsUi.value.edit.size || useFormModalGroupBody.value) {
                openFormModal('edit', data)
              }
            }
          })
        }))
      }

      if (showDelete.value && !deleteDisabled.value) {
        const deleteColor = resolveDeleteColor()
        const deleteVariant = resolveDeleteVariant()
        actionNodes.push(h(UPopover as never, {
          arrow: true,
          dismissible: false,
          ui: ACTIONS_OVERLAY_UI,
          content: { side: 'bottom', align: 'end', class: 'z-[61]' }
        }, {
          default: () => h(UTooltip as never, {
            text: resolveDeleteTooltip(),
            ui: ACTIONS_OVERLAY_UI,
            content: ACTIONS_OVERLAY_CONTENT
          }, {
            default: () => h(UButton as never, {
              color: deleteColor as never,
              variant: deleteVariant as never,
              size: 'xs',
              square: true,
              icon: resolveDeleteIcon(),
              class: 'rounded-md'
            })
          }),
          content: ({ close }: { close: () => void }) => h('div', { class: 'w-64 space-y-3 p-3' }, [
            h('p', { class: 'text-sm text-muted' }, resolveDeleteMessage()),
            h('div', { class: 'flex items-center justify-between gap-2' }, [
              h(UButton as never, {
                size: 'xs',
                color: deleteColor as never,
                onClick: () => {
                  ctx.value?.onConfirmDelete?.(row.value)
                  close()
                }
              }, () => resolveDeleteConfirmLabel()),
              h(UButton as never, { size: 'xs', variant: 'ghost', onClick: close }, () => resolveDeleteCancelLabel())
            ])
          ])
        }))
      }

      if (actionNodes.length === 0) {
        return null
      }

      return h('div', { class: 'flex h-full min-h-9 w-full items-center justify-center' }, [
        h('div', { class: 'ag-grid-row-actions' }, actionNodes)
      ])
    }
  }
})

const hasCheckboxColumn = computed(() => (props.checkbox || props.selectionColumn) && !props.radio)
const hasRadioColumn = computed(() => props.radio && !props.checkbox && !props.selectionColumn)
const hasSelectionColumn = computed(() => hasCheckboxColumn.value || hasRadioColumn.value)

const mergedSelectionColumnDef = computed<SelectionColumnDef>(() => {
  const base: SelectionColumnDef = {
    pinned: 'left',
    width: 48,
    minWidth: 48,
    maxWidth: 48,
    resizable: false,
    suppressMovable: true,
    cellClass: 'ag-grid-selection-cell',
    ...(hasCheckboxColumn.value
      ? {
          headerComponent: CurrentPageHeaderCheckbox as never,
          headerClass: 'ag-grid-selection-header'
        }
      : hasRadioColumn.value
        ? {
            headerName: '',
            cellRenderer: CurrentPageRowRadio as never,
            headerClass: 'ag-grid-selection-header',
            cellStyle: {
              display: 'flex',
              alignItems: 'center',
              justifyContent: 'center'
            }
          }
        : { headerName: '' })
  }
  return props.selectionColumnDef ? { ...base, ...props.selectionColumnDef } : base
})

const mergedDefaultColDef = computed<ColDef>(() => {
  const base: ColDef = {
    resizable: true,
    flex: 1,
    minWidth: 130,
    cellClass: 'truncate',
    sortable: props.sortable,
    ...(props.filters
      ? {
          filter: 'agTextColumnFilter',
          filterParams: { debounceMs: 400 }
        }
      : {})
  }
  const extra = props.defaultColDef
  return extra ? { ...base, ...extra } : base
})

function getDomLayoutFromBindings(raw: AgGridBindings): string | null {
  const kebab = raw['dom-layout']
  if (typeof kebab === 'string' && kebab.length > 0) return kebab
  const camel = raw.domLayout
  if (typeof camel === 'string' && camel.length > 0) return camel
  return null
}

function shouldUseInfiniteRowModelDefaults(raw: AgGridBindings): boolean {
  const hasExplicitRowModel = raw['row-model-type'] != null
  const hasDatasource = raw.datasource != null
  const hasClientRowData = raw['row-data'] != null
  return (
    props.useInfiniteDefaults
    && !hasExplicitRowModel
    && (hasDatasource || !hasClientRowData)
  )
}

function applyInfiniteRowModelDefaults(raw: AgGridBindings): void {
  if (raw['row-model-type'] == null) raw['row-model-type'] = 'infinite'
  if (props.pagination && raw.pagination == null) {
    raw.pagination = true
  }
  if (raw['max-blocks-in-cache'] == null) raw['max-blocks-in-cache'] = props.maxBlocksInCache
  const ps = pageSize.value
  if (ps != null) {
    if (raw['pagination-page-size'] == null) raw['pagination-page-size'] = ps
    if (raw['cache-block-size'] == null) raw['cache-block-size'] = ps
  }
}

function applyExplicitPaginationProp(raw: AgGridBindings): void {
  if (props.pagination) {
    raw.pagination = true
  }
}

function applyPaginationSizingDefaults(raw: AgGridBindings): void {
  if (raw.pagination !== true) return

  const ps = pageSize.value
  if (raw['pagination-page-size'] == null && ps != null) {
    raw['pagination-page-size'] = ps
  }
  if (
    raw['pagination-page-size-selector'] == null
    && props.paginationPageSizeSelector.length > 0
  ) {
    raw['pagination-page-size-selector'] = props.paginationPageSizeSelector
  }
}

function applyDefaultColDef(raw: AgGridBindings): void {
  if (raw['default-col-def'] == null) {
    raw['default-col-def'] = mergedDefaultColDef.value
  }
}

function resolveCellDisplayText(event: CellKeyDownEvent): string {
  const colDef = event.colDef
  const field = colDef.field
  let value: unknown = event.value
  if (value === undefined && field && event.node.data) {
    value = (event.node.data as Record<string, unknown>)[field]
  }

  if (typeof colDef.valueFormatter === 'function') {
    const formatted = (colDef.valueFormatter as ValueFormatterFunc)({
      value,
      data: event.node.data,
      node: event.node,
      colDef,
      api: event.api,
      column: event.column!,
      context: event.context
    } as ValueFormatterParams)
    return formatted == null ? '' : String(formatted)
  }

  return value == null ? '' : String(value)
}

async function writeClipboardText(text: string): Promise<void> {
  try {
    await navigator.clipboard.writeText(text)
  } catch {
    const el = document.createElement('textarea')
    el.value = text
    el.setAttribute('readonly', 'true')
    el.style.position = 'fixed'
    el.style.left = '-9999px'
    document.body.appendChild(el)
    el.select()
    document.execCommand('copy')
    document.body.removeChild(el)
  }
}

function isClipboardColumn(event: CellKeyDownEvent): boolean {
  const colId = event.column?.getColId()
  if (!colId || colId === 'actions') return false
  return !event.column?.getColDef()?.checkboxSelection
}

function handleCellClipboardKeyDown(event: CellKeyDownEvent): void {
  const keyboard = event.event
  if (!(keyboard instanceof KeyboardEvent)) return
  if (event.api.getEditingCells().length > 0) return
  if (!isClipboardColumn(event)) return

  const key = keyboard.key.toLowerCase()
  const withModifier = keyboard.ctrlKey || keyboard.metaKey
  if (!withModifier || (key !== 'c' && key !== 'v')) return

  if (key === 'c') {
    keyboard.preventDefault()
    void writeClipboardText(resolveCellDisplayText(event))
    return
  }

  if (key === 'v' && event.colDef.editable && event.colDef.field) {
    keyboard.preventDefault()
    void navigator.clipboard.readText()
      .then(text => event.node.setDataValue(event.colDef.field!, text))
      .catch(() => {})
  }
}

function applyCellClipboardDefaults(raw: AgGridBindings): void {
  if (!props.cellClipboard) return

  if (raw['enable-cell-text-selection'] == null) {
    raw['enable-cell-text-selection'] = true
  }
  if (raw['ensure-dom-order'] == null) {
    raw['ensure-dom-order'] = true
  }

  const existing = raw['on-cell-key-down'] ?? raw.onCellKeyDown
  raw['on-cell-key-down'] = (event: CellKeyDownEvent) => {
    handleCellClipboardKeyDown(event)
    if (typeof existing === 'function') {
      existing(event)
    }
  }
}

function applyDomLayoutDefaults(raw: AgGridBindings): void {
  if (raw['dom-layout'] == null && raw.domLayout == null) {
    raw['dom-layout'] = 'autoHeight'
  }
}

function applySelectionColumnDef(raw: AgGridBindings): void {
  if (!hasSelectionColumn.value) return
  if (raw['selection-column-def'] == null) {
    raw['selection-column-def'] = mergedSelectionColumnDef.value
  }
}

function applyRadioSelectionDefaults(raw: AgGridBindings): void {
  if (!hasRadioColumn.value) return

  const camel = raw.rowSelection as Record<string, unknown> | undefined
  const kebab = raw['row-selection'] as Record<string, unknown> | undefined
  const useKebab = camel == null && kebab != null
  const existing = useKebab ? kebab : camel

  const defaults: Record<string, unknown> = {
    mode: 'singleRow',
    checkboxes: true,
    headerCheckbox: false,
    enableClickSelection: false
  }

  const merged = existing != null && typeof existing === 'object' && !Array.isArray(existing)
    ? { ...defaults, ...existing }
    : defaults

  if (useKebab)
    raw['row-selection'] = merged
  else
    raw.rowSelection = merged
}

function applyRowSelectionClickPolicy(raw: AgGridBindings): void {
  if (!hasSelectionColumn.value) return

  const camel = raw.rowSelection as Record<string, unknown> | undefined
  const kebab = raw['row-selection'] as Record<string, unknown> | undefined
  const useKebab = camel == null && kebab != null
  const base = (useKebab ? kebab : camel) as Record<string, unknown> | undefined
  if (base == null || typeof base !== 'object' || Array.isArray(base)) return

  const merged = { ...base }
  merged.enableClickSelection = false

  if (useKebab)
    raw['row-selection'] = merged
  else
    raw.rowSelection = merged
}

function getColumnDefsFromBindings(raw: AgGridBindings): ColDef[] | null {
  const v = raw.columnDefs ?? raw['column-defs']
  return Array.isArray(v) ? (v as ColDef[]) : null
}

function setColumnDefsOnBindings(raw: AgGridBindings, defs: ColDef[]): void {
  if (Object.prototype.hasOwnProperty.call(raw, 'columnDefs'))
    raw.columnDefs = defs
  else if (Object.prototype.hasOwnProperty.call(raw, 'column-defs'))
    raw['column-defs'] = defs
  else
    raw.columnDefs = defs
}

function applyEmptyValueColumnDefs(raw: AgGridBindings): void {
  const incoming = getColumnDefsFromBindings(raw)
  if (incoming == null) return

  const defs = incoming.map((col) => {
    if (col.cellRenderer) return col

    const originalFormatter = col.valueFormatter as ValueFormatterFunc | undefined
    const resolveText = (params: ValueFormatterParams): string => {
      const formatted = typeof originalFormatter === 'function'
        ? originalFormatter(params)
        : params.value
      return formatted == null ? '' : String(formatted).trim()
    }

    const wrappedFormatter: ValueFormatterFunc = (params) => {
      const text = resolveText(params)
      if (isAgTreeGroupRow(params.data)) return text
      return text || '—'
    }

    const originalCellClass = col.cellClass
    const cellClass: CellClassFunc = (params) => {
      const base = typeof originalCellClass === 'function' ? originalCellClass(params) : originalCellClass
      const classes = base == null ? [] : (Array.isArray(base) ? [...base] : [base])
      if (!isAgTreeGroupRow(params.data) && resolveText(params as unknown as ValueFormatterParams) === '') {
        classes.push('ag-grid-cell--empty')
      }
      return classes
    }

    return { ...col, valueFormatter: wrappedFormatter, cellClass }
  })
  setColumnDefsOnBindings(raw, defs)
}

function applyRadioContext(raw: AgGridBindings): void {
  if (!hasRadioColumn.value) return
  const parent = (raw.context ?? raw['context']) as Record<string, unknown> | undefined
  raw.context = {
    ...(parent ?? {}),
    radioGroupName: `ag-grid-radio-${gridInstanceUid}`
  }
}

function applyRowActionsContext(raw: AgGridBindings): void {
  const fromActions = buildRowActionsFromActionsConfig(resolveActionsConfig())
  const parent = (raw.context ?? raw['context']) as Record<string, unknown> | undefined
  const parentRow = (parent?.rowActions ?? {}) as AgGridRowActionsState
  const merged = fromActions
    ? { ...fromActions, ...parentRow }
    : parentRow
  if (!fromActions && Object.keys(parentRow).length === 0) return
  raw.context = { ...(parent ?? {}), rowActions: merged }
}

function applyActionsColumn(raw: AgGridBindings): void {
  if (!isActionsColumnVisible(props.actions)) return
  applyRowActionsContext(raw)
  const incoming = getColumnDefsFromBindings(raw)
  if (incoming == null) return

  const defs = incoming
    .filter(c => c && c.colId !== 'actions')
    .map(c => ({ ...c }))

  const baseActionsCol: ColDef = {
    colId: 'actions',
    headerName: colLabel('actions'),
    width: 144,
    minWidth: 108,
    pinned: 'right',
    sortable: false,
    filter: false,
    resizable: true,
    suppressMovable: true,
    suppressSizeToFit: true,
    flex: 0,
    headerClass: 'ag-grid-actions-header',
    cellClass: 'ag-grid-actions-cell',
    cellRenderer: markRaw(InlineAgGridRowActions),
    ...props.actionsColumnDef
  }
  defs.push(baseActionsCol)
  setColumnDefsOnBindings(raw, defs)
}

function applyTreeGetRowId(raw: AgGridBindings, field: string): void {
  const original = (raw.getRowId ?? raw['get-row-id']) as ((params: { data?: unknown }) => string) | undefined
  const wrapped = (params: { data?: unknown }) => {
    if (isAgTreeGroupRow(params?.data)) {
      return `__ag-tree-group:${field}:${params.data.__agTreeKey}`
    }
    if (typeof original === 'function') return original(params)
    return ''
  }
  if (Object.prototype.hasOwnProperty.call(raw, 'get-row-id')) raw['get-row-id'] = wrapped
  else raw.getRowId = wrapped
}

function applyTreeRowClass(raw: AgGridBindings): void {
  const original = raw.getRowClass ?? raw['get-row-class']
  const wrapped = (params: { data?: unknown }) => {
    const extra = isAgTreeGroupRow(params?.data)
      ? 'ag-grid-tree-group-row'
      : (params?.data && typeof params.data === 'object' && (params.data as { __agTreeLeaf?: boolean }).__agTreeLeaf
          ? 'ag-grid-tree-leaf-row'
          : '')
    const base = typeof original === 'function' ? original(params) : original
    if (!extra) return base
    if (!base) return extra
    if (Array.isArray(base)) return [...base, extra]
    if (typeof base === 'string') return `${base} ${extra}`.trim()
    if (base && typeof base === 'object') return { ...(base as Record<string, boolean>), [extra]: true }
    return extra
  }
  if (Object.prototype.hasOwnProperty.call(raw, 'get-row-class')) raw['get-row-class'] = wrapped
  else raw.getRowClass = wrapped
}

function applyTreeSelectable(raw: AgGridBindings): void {
  const original = raw.isRowSelectable ?? raw['is-row-selectable']
  const wrapped = (node: { data?: unknown }) => {
    if (isAgTreeGroupRow(node?.data)) return false
    if (typeof original === 'function') return original(node) !== false
    return true
  }
  if (Object.prototype.hasOwnProperty.call(raw, 'is-row-selectable')) raw['is-row-selectable'] = wrapped
  else raw.isRowSelectable = wrapped
}

function applyTreeRowSelectionSelectable(raw: AgGridBindings): void {
  const camel = raw.rowSelection as Record<string, unknown> | undefined
  const kebab = raw['row-selection'] as Record<string, unknown> | undefined
  const useKebab = camel == null && kebab != null
  const base = (useKebab ? kebab : camel) as Record<string, unknown> | undefined
  if (base == null || typeof base !== 'object' || Array.isArray(base)) return

  const original = base.isRowSelectable as ((node: { data?: unknown }) => boolean) | undefined
  const merged = { ...base }
  merged.isRowSelectable = (node: { data?: unknown }) => {
    if (isAgTreeGroupRow(node?.data)) return false
    if (typeof original === 'function') return original(node) !== false
    return true
  }

  if (useKebab) raw['row-selection'] = merged
  else raw.rowSelection = merged
}

function mergeTreeCellClass(base: ColDef['cellClass']): ColDef['cellClass'] {
  const extra = 'ag-grid-tree-group-cell'
  if (!base) return extra
  if (typeof base === 'string') return `${base} ${extra}`
  if (Array.isArray(base)) return [...base, extra]
  return (params) => {
    const resolved = base(params)
    if (!resolved) return extra
    if (typeof resolved === 'string') return `${resolved} ${extra}`
    if (Array.isArray(resolved)) return [...resolved, extra]
    return extra
  }
}

function applyTreeColumnRenderer(raw: AgGridBindings, field: string): void {
  const incoming = getColumnDefsFromBindings(raw)
  if (incoming == null) return

  const defs: ColDef[] = incoming.map((col) => {
    const colField = String(col.field ?? col.colId ?? '')
    if (colField !== field) return col
    return {
      ...col,
      minWidth: Math.max(Number(col.minWidth ?? 0), 168),
      cellRenderer: markRaw(AgTreeGroupCellRenderer),
      cellClass: mergeTreeCellClass(col.cellClass)
    }
  })
  setColumnDefsOnBindings(raw, defs)
}

function applyTreeContext(raw: AgGridBindings, field: string): void {
  const parent = (raw.context ?? raw['context']) as Record<string, unknown> | undefined
  raw.context = {
    ...(parent ?? {}),
    agTree: {
      field,
      toggle: toggleTreeGroup,
      isCollapsed: (key: string) => treeCollapsedKeys.value.has(key)
    }
  }
}

function applyClientTreeRowData(raw: AgGridBindings, field: string): void {
  if (shouldUseInfiniteRowModelDefaults(raw)) return
  const source = raw.rowData ?? raw['row-data']
  if (!Array.isArray(source)) return
  raw.rowData = flattenTreeRows(
    buildTreeGroups(source, field, t('agGrid.locale.blank')),
    field,
    treeCollapsedKeys.value
  )
  delete raw['row-data']
}

function applyTreeDataBindings(raw: AgGridBindings): void {
  const field = treeField.value
  if (!field) return
  applyTreeGetRowId(raw, field)
  applyTreeRowClass(raw)
  applyTreeSelectable(raw)
  applyTreeRowSelectionSelectable(raw)
  applyTreeColumnRenderer(raw, field)
  applyTreeContext(raw, field)
  applyClientTreeRowData(raw, field)
}

const resolvedAttrs = computed(() => {
  const raw = { ...attrs } as AgGridBindings

  if (shouldUseInfiniteRowModelDefaults(raw)) {
    applyInfiniteRowModelDefaults(raw)
  }
  applyExplicitPaginationProp(raw)
  applyPaginationSizingDefaults(raw)
  applyDefaultColDef(raw)
  applyCellClipboardDefaults(raw)
  applyDomLayoutDefaults(raw)
  applyRadioSelectionDefaults(raw)
  applyRadioContext(raw)
  applySelectionColumnDef(raw)
  applyActionsColumn(raw)
  applyTreeDataBindings(raw)
  applyEmptyValueColumnDefs(raw)
  applyRowSelectionClickPolicy(raw)

  return raw
})

const resolvedGridClass = computed(() => {
  const domLayout = getDomLayoutFromBindings(resolvedAttrs.value)
  const radioClass = hasRadioColumn.value ? 'ag-grid-has-radio-selection' : ''
  const treeClass = treeField.value ? 'ag-grid-has-tree' : ''
  if (domLayout === 'autoHeight')
    return `${props.gridClass} ${radioClass} ${treeClass}`.trim()

  return `h-full min-h-0 ${props.gridClass} ${radioClass} ${treeClass}`.trim()
})

const resolvedWrapperClass = computed(() => {
  const domLayout = getDomLayoutFromBindings(resolvedAttrs.value)
  return domLayout === 'autoHeight'
    ? 'relative w-full'
    : 'relative h-full min-h-0'
})

const useInfiniteListChrome = computed(
  () => showToolbar.value || Boolean(infiniteListLoadError.value)
)

const resolvedRootClass = computed(() =>
  useInfiniteListChrome.value
    ? 'flex h-full min-h-0 flex-col gap-2'
    : resolvedWrapperClass.value
)

const resolvedGridShellClass = computed(() =>
  useInfiniteListChrome.value
    ? `${resolvedWrapperClass.value} min-h-0 flex-1`
    : resolvedWrapperClass.value
)

function applyMergedContextToGridApi(): void {
  const api = gridApiRef.value
  if (!api || api.isDestroyed()) return

  const bindings = resolvedAttrs.value
  const ctx = bindings.context ?? bindings['context']
  if (ctx != null) {
    api.setGridOption('context', ctx)
  }

  if (isActionsColumnVisible(props.actions)) {
    api.refreshCells({ columns: ['actions'], force: true })
  }
}

function onGridReady(event: GridReadyEvent): void {
  gridApiRef.value = event.api
  const factory = resolveDatasourceFactory()
  if (factory) {
    event.api.setGridOption('datasource', factory())
  }
  applyMergedContextToGridApi()
  if (isPageInfiniteListOwner.value) {
    infiniteList?.setReload(reloadDatasource)
  }
  emit('grid-ready', event)
}

watch(
  [() => props.actions, () => attrs.context, () => attrs['context']],
  () => {
    if (!gridApiRef.value || gridApiRef.value.isDestroyed()) return
    applyMergedContextToGridApi()
  },
  { deep: true, flush: 'post' }
)

onBeforeUnmount(() => {
  if (isPageInfiniteListOwner.value) {
    infiniteList?.setReload(null)
    infiniteList?.releasePrimaryGrid(gridInstanceUid)
  }
})

function onFilterChanged(event: FilterChangedEvent): void {
  if (
    props.resetToFirstPageOnFilterSort
    && props.pagination
    && props.filters
  ) {
    event.api.paginationGoToFirstPage()
  }
  emit('filter-changed', event)
}

function onSortChanged(event: SortChangedEvent): void {
  if (
    props.resetToFirstPageOnFilterSort
    && props.pagination
    && props.sortable
  ) {
    event.api.paginationGoToFirstPage()
  }
  emit('sort-changed', event)
}

function onPaginationChanged(event: PaginationChangedEvent): void {
  const api = event.api
  const next = api.paginationGetPageSize()
  const rowModelType = String(api.getGridOption('rowModelType') ?? '')
  const isInfinite = rowModelType === 'infinite'
  const current = pageSize.value

  if (next > 0 && next !== current) {
    if (isInfinite && props.pagination && props.syncInfinitePagination) {
      api.setGridOption('cacheBlockSize', next)
      pageSize.value = next
      emit('page-size-changed', next, event)
    } else if (!isInfinite && props.pagination) {
      pageSize.value = next
      emit('page-size-changed', next, event)
    }
  }

  emit('pagination-changed', event)
}

function onSelectionChanged(event: SelectionChangedEvent): void {
  emit('selection-changed', event)
}

defineExpose({
  reload: reloadDatasource,
  getApi: (): GridApi | null => gridApiRef.value,
  openFormModal,
  closeFormModal
})
</script>

<template>
  <div :class="resolvedRootClass" class="ag-grid-shell">
    <div v-if="showToolbar" class="ag-grid-shell__toolbar flex shrink-0 flex-wrap items-center justify-between gap-2">
      <div class="ag-grid-shell__toolbar-left flex items-center gap-2">
        <UButton
          v-if="showRefreshButton"
          :label="t('common.refresh')"
          color="neutral"
          variant="soft"
          icon="i-lucide-refresh-cw"
          size="lg"
          class="ag-grid-shell__btn-refresh"
          @click="onRefreshClick"
        />
      </div>
      <div
        v-if="hasExtraActions || showCreateButton"
        class="ag-grid-shell__toolbar-right flex flex-wrap items-center justify-end gap-2"
      >
        <slot name="extra-actions" />
        <UTooltip
          v-if="showCreateButton && resolvedCreateUi.tooltip"
          :text="resolvedCreateUi.tooltip"
        >
          <UButton
            :label="resolvedCreateUi.label"
            :icon="resolvedCreateUi.icon"
            :disabled="resolvedCreateUi.disabled"
            color="primary"
            size="lg"
            class="ag-grid-shell__btn-create"
            @click="onCreateClick"
          />
        </UTooltip>
        <UButton
          v-else-if="showCreateButton"
          :label="resolvedCreateUi.label"
          :icon="resolvedCreateUi.icon"
          :disabled="resolvedCreateUi.disabled"
          color="primary"
          size="lg"
          class="ag-grid-shell__btn-create"
          @click="onCreateClick"
        />
      </div>
    </div>
    <UAlert
      v-if="infiniteListLoadError"
      color="error"
      icon="i-lucide-circle-alert"
      :title="infiniteListLoadErrorTitle"
      :description="infiniteListLoadError"
      :actions="infiniteListLoadErrorActions"
      class="ag-grid-shell__alert shrink-0"
    />
    <div :class="resolvedGridShellClass" class="ag-grid-shell__grid">
      <ClientOnly>
        <AgGridVue
          :class="resolvedGridClass"
          :theme="resolvedTheme"
          :locale-text="resolvedLocaleText"
          :tooltip-show-mode="tooltipShowMode"
          :tooltip-show-delay="tooltipShowDelay"
          :animate-rows="animateRows"
          v-bind="resolvedAttrs"
          @grid-ready="onGridReady"
          @pagination-changed="onPaginationChanged"
          @filter-changed="onFilterChanged"
          @sort-changed="onSortChanged"
          @selection-changed="onSelectionChanged"
        />
      </ClientOnly>
      <div
        v-if="showSkeleton"
        class="ag-grid-shell__skeleton pointer-events-none absolute inset-0 z-10 p-4 space-y-3 bg-default/70 backdrop-blur-[1px]"
      >
        <USkeleton
          v-for="idx in rowIndexes"
          :key="`ag-grid-skeleton-${idx}`"
          class="h-10 w-full"
        />
        <USkeleton class="h-10 w-3/4" />
      </div>
    </div>
  </div>

  <CommonModal
    v-if="hasFormModalShell"
    v-model:open="formModalOpen"
    :size="formModalSize"
    :title="hasFormModalHeader ? undefined : (formModalTitle || undefined)"
    :ui="formModalUi"
    @closed="onFormModalClosed"
  >
    <template v-if="hasFormModalHeader" #header>
      <slot
        v-if="formModalMode === 'create' && slots['form-modal-create-header']"
        name="form-modal-create-header"
        :close="closeFormModal"
      />
      <slot
        v-else-if="formModalMode === 'edit' && slots['form-modal-edit-header']"
        name="form-modal-edit-header"
        :row="formModalRow"
        :close="closeFormModal"
      />
      <slot
        v-else-if="slots['form-modal-group-header']"
        name="form-modal-group-header"
        v-bind="formModalSlotProps"
      />
      <slot
        v-else-if="slots['form-modal-header']"
        name="form-modal-header"
        v-bind="formModalSlotProps"
      />
      <span v-else-if="showDefaultFormModalHeader" class="ag-grid-shell__modal-header">{{ defaultFormModalHeaderText }}</span>
    </template>
    <template #body>
      <template v-if="formModalOpen">
        <slot
          v-if="useFormModalCreateBody"
          name="form-modal-create"
          :close="closeFormModal"
        />
        <slot
          v-else-if="useFormModalEditBody"
          name="form-modal-edit"
          :row="formModalRow"
          :close="closeFormModal"
        />
        <slot
          v-else-if="useFormModalGroupBody"
          name="form-modal-group"
          v-bind="formModalSlotProps"
        />
        <slot
          v-else
          name="form-modal"
          v-bind="formModalSlotProps"
        />
      </template>
    </template>
    <template v-if="shouldRenderFormModalFooter" #footer>
      <slot
        v-if="formModalMode === 'create' && slots['form-modal-create-footer']"
        name="form-modal-create-footer"
        :close="closeFormModal"
      />
      <slot
        v-else-if="formModalMode === 'edit' && slots['form-modal-edit-footer']"
        name="form-modal-edit-footer"
        :row="formModalRow"
        :close="closeFormModal"
      />
      <slot
        v-else-if="slots['form-modal-group-footer'] || (hasDynamicFormModalFooter && useFormModalGroupBody)"
        name="form-modal-group-footer"
        v-bind="formModalSlotProps"
      />
      <slot
        v-else
        name="form-modal-footer"
        v-bind="formModalSlotProps"
      />
    </template>
  </CommonModal>
</template>
