import type { TabsItem } from '@nuxt/ui'
import type {
  ColDef,
  GridApi,
  GridReadyEvent,
  IDatasource,
  IGetRowsParams,
  SelectionChangedEvent
} from 'ag-grid-community'
import { useTranslation } from 'i18next-vue'
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue'
import {
  createServerSideDatasource,
  type AgGridActionsConfig,
  type AgGridCreateConfig,
  type GridRequestPayload,
  useAgGridColumnLabel,
  useAgGridForm,
  useAgGridInfiniteList
} from '~/composables/useAgGrid'
import {
  useQuotationReview,
  type QuotationReviewCandidate,
  type QuotationReviewComparisonMatrix,
  type QuotationReviewCriterion,
  type QuotationReviewDetail,
  type QuotationReviewItemDetail,
  type QuotationReviewListRow,
  type QuotationReviewSelectionPayloadItem
} from '~/composables/useQuotationManagement'
import {
  formatQuotationReviewStatus,
  normalizeReviewStatus,
  quotationReviewStatusTextColDef,
  quotationStatusBadgeColor,
  reviewCanApprove,
  reviewCanCancel,
  reviewCanEdit,
  reviewCanSubmit,
  reviewStatusTabIcon,
  rowReviewPermissions,
  type QuotationReviewWorkMode
} from '~/utils/quotationManagement'
import { getApiErrorDisplay, getApiFieldErrors } from '~/utils/response'

export const rfqCardUi = {
  body: 'p-0 sm:p-0',
  header: 'qr-rfq-card__header'
}

export const REVIEW_LIFECYCLE_STEPS = [
  { slug: 'draft', key: 'common.statusDraft' },
  { slug: 'evaluating', key: 'common.statusEvaluating' },
  { slug: 'pending_evaluation', key: 'common.statusPendingEvaluation' },
  { slug: 'pending_approval', key: 'quotationReview.statusPendingApproval' },
  { slug: 'approved', key: 'quotationReview.statusApproved' }
] as const

const EVALUATING_POLL_MS = 5000

export function useQuotationReviewPage() {
  const { t } = useTranslation()
  const { formatNumber, formatDate, intlLocale } = useFormat()
  const auth = useAuth()
  useHead(() => ({ title: t('quotationReview.pageTitle') }))

  const reviewApi = useQuotationReview()
  const colLabel = useAgGridColumnLabel()
  const toast = useToast()
  const route = useRoute()

  const loading = ref(true)
  const initialized = ref(false)
  const activeStatus = ref<string | null>(null)

  const statusTabItems = computed<TabsItem[]>(() => {
    const slugs = [
      'all',
      'draft',
      'evaluating',
      'pending_evaluation',
      'pending_approval',
      'approved',
      'rejected',
      'cancelled'
    ] as const
    const labels: Record<string, string> = {
      all: t('common.all'),
      draft: t('common.statusDraft'),
      evaluating: t('common.statusEvaluating'),
      pending_evaluation: t('common.statusPendingEvaluation'),
      pending_approval: t('quotationReview.statusPendingApproval'),
      approved: t('quotationReview.statusApproved'),
      rejected: t('quotationReview.statusRejected'),
      cancelled: t('common.statusCancelled')
    }
    return slugs.map(slug => ({
      label: labels[slug] ?? slug,
      value: slug,
      icon: reviewStatusTabIcon(slug)
    }))
  })

  const activeStatusTab = computed<string>({
    get: () => activeStatus.value ?? 'all',
    set: (v) => {
      const next = v === 'all' ? null : v
      if (next === activeStatus.value) return
      activeStatus.value = next
    }
  })

  const selectedStatusItem = computed(() =>
    (statusTabItems.value ?? []).find(item => item.value === activeStatusTab.value)
  )

  const statusSelectWidthCh = computed(() => {
    const labels = (statusTabItems.value ?? []).map(item => String(item.label ?? '').trim())
    const longest = labels.reduce((max, s) => Math.max(max, s.length), 0)
    return Math.min(42, Math.max(18, longest + 8))
  })

  function createDatasource(): IDatasource {
    return createServerSideDatasource<QuotationReviewListRow>(
      50,
      (payload: GridRequestPayload, request: IGetRowsParams) => ({
          ...payload,
          status: activeStatus.value ?? undefined,
        filters: Object.keys(request.filterModel ?? {}).length > 0
          ? (request.filterModel as Record<string, unknown>)
          : undefined
      }),
      (payload) => {
        listGrid.loadError.value = null
        if (!initialized.value) loading.value = true
        return reviewApi.list(payload)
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
    createDatasource,
    reloadDeps: [activeStatus]
  })

  function getRowId(params: { data?: QuotationReviewListRow }): string {
    return params.data?.id != null ? String(params.data.id) : ''
  }

  const columnDefs = computed<ColDef<QuotationReviewListRow>[]>(() => {
    void intlLocale.value
    return [
      quotationReviewStatusTextColDef<QuotationReviewListRow>('status', colLabel('status'), t),
      {
        field: 'code',
        headerName: colLabel('code'),
        headerTooltip: colLabel('code'),
        tooltipValueGetter: ({ value }) => String(value ?? '')
      },
      {
        field: 'quotation_request_code',
        headerName: colLabel('quotation_request_code'),
        headerTooltip: colLabel('quotation_request_code'),
        tooltipValueGetter: ({ value }) => String(value ?? '')
      },
      {
        field: 'person_in_charge_username',
        headerName: colLabel('person_in_charge_username'),
        headerTooltip: colLabel('person_in_charge_username'),
        tooltipValueGetter: ({ value }) => String(value ?? '')
      },
      {
        field: 'created_at',
        headerName: colLabel('created_at'),
        headerTooltip: colLabel('created_at'),
        valueFormatter: ({ value }) => formatDate(value)
      }
    ]
  })

  const quickView = useListQuickView<QuotationReviewListRow, QuotationReviewItemDetail>({
    rowId: row => row.id,
    load: async (row) => {
      const items = (await reviewApi.getDetail(row.id)).data?.items ?? []
      return { items, total: items.length }
    }
  })
  const quickViewColumnDefs = computed<ColDef<QuotationReviewItemDetail>[]>(() => {
    void intlLocale.value
    const column = (
      headerName: string,
      value: (item: QuotationReviewItemDetail) => unknown
    ): ColDef<QuotationReviewItemDetail> => ({
      headerName,
      headerTooltip: headerName,
      valueGetter: ({ data }) => data ? String(value(data) ?? '') : '',
      tooltipValueGetter: ({ value }) => String(value ?? '')
    })
    const supplier = (item: QuotationReviewItemDetail, quotationItemId?: number | null) => {
      const candidate = item.candidates.find(c => c.quotation_item_id === quotationItemId)
      return candidate?.company_name || candidate?.company_code
    }
    return [
      column(colLabel('item_code'), item => item.item_code),
      column(colLabel('item_name'), item => item.item_name),
      column(colLabel('unit'), item => item.unit),
      column(t('common.quantity'), item => formatNumber(item.quantity)),
      column(t('quotationReview.summaryCandidates'), item => item.candidates.length),
      column(t('quotationReview.quickViewRecommended'), item => supplier(item, item.recommended_quotation_item_id)),
      column(t('quotationReview.summarySelected'), item => supplier(item, item.selected_quotation_item_id)),
      column(t('quotationReview.fieldSelectionReason'), item => item.remark)
    ]
  })

  const workModalOpen = ref(false)
  const workReviewId = ref<number | null>(null)
  const workMode = ref<QuotationReviewWorkMode>('view')
  const workLoading = ref(false)
  const workError = ref<string | null>(null)
  const workDetail = ref<QuotationReviewDetail | null>(null)
  const workSaving = ref(false)
  const workSubmitting = ref(false)
  const workApproving = ref(false)
  const workRejecting = ref(false)
  const workEvaluating = ref(false)

  const remarkByItemId = reactive<Record<number, string>>({})

  const rejectModalOpen = ref(false)
  const rejectReviewId = ref<number | null>(null)
  const rejectReason = ref('')

  const submitModalOpen = ref(false)
  const submitDescription = ref('')

  let evaluatingPollTimer: ReturnType<typeof setInterval> | null = null

  function stopEvaluatingPoll() {
    if (evaluatingPollTimer !== null) {
      clearInterval(evaluatingPollTimer)
      evaluatingPollTimer = null
    }
  }

  function startEvaluatingPoll() {
    stopEvaluatingPoll()
    evaluatingPollTimer = setInterval(() => {
      if (!workModalOpen.value || workReviewId.value === null) return
      if (normalizeReviewStatus(workDetail.value?.review.status) !== 'evaluating') {
        stopEvaluatingPoll()
        return
      }
      void loadWorkDetail({ silent: true })
    }, EVALUATING_POLL_MS)
  }

  onUnmounted(() => stopEvaluatingPoll())

  const workReview = computed(() => workDetail.value?.review ?? null)
  const workCriteria = computed(() => workDetail.value?.criteria ?? [])
  const workPermissions = computed(() => workDetail.value?.permissions)
  const reviewStatus = computed(() => normalizeReviewStatus(workReview.value?.status))
  const isReviewEvaluating = computed(() => reviewStatus.value === 'evaluating')
  const isReviewCancelled = computed(() => reviewStatus.value === 'cancelled')
  const isReviewRejected = computed(() => reviewStatus.value === 'rejected')
  const workCanUpdateSelection = computed(() => {
    if (isReviewEvaluating.value) return false
    if (!reviewCanSubmit(reviewStatus.value)) return false
    return workPermissions.value?.can_edit === true || workPermissions.value?.can_update_selection === true
  })

  const workIsEditable = computed(() =>
    workMode.value === 'edit' && workCanUpdateSelection.value
  )

  const workCanEnterSelectionMode = computed(() =>
    workMode.value === 'view' && workCanUpdateSelection.value
  )

  function enterSupplierSelectionMode() {
    if (!workCanUpdateSelection.value) return
    workMode.value = 'edit'
  }
  const workIsApprovable = computed(() =>
    workMode.value === 'approve' && workPermissions.value?.can_approve === true
  )

  const workModalTitle = computed(() => {
    if (workMode.value === 'approve') return t('quotationReview.modalTitleApprove')
    if (workMode.value === 'edit') return t('quotationReview.modalTitleEdit')
    return t('quotationReview.modalTitleView')
  })

  function reviewStatusBadgeColor(status: unknown) {
    return quotationStatusBadgeColor('review', status)
  }

  function closeWorkModal() {
    closeCandidateEvaluationDetail()
    closeComparisonModal()
    workModalOpen.value = false
    stopEvaluatingPoll()
  }

  function syncWorkModeAfterDetailUpdate(data: QuotationReviewDetail, previousStatus: string) {
    const nextStatus = normalizeReviewStatus(data.review.status)
    if (workMode.value === 'edit' && data.permissions?.can_edit !== true && data.permissions?.can_update_selection !== true) {
      workMode.value = 'view'
    } else if (workMode.value === 'approve' && data.permissions?.can_approve !== true) {
      workMode.value = 'view'
    } else if (
      workMode.value === 'view'
      && previousStatus === 'evaluating'
      && nextStatus === 'pending_evaluation'
      && (data.permissions?.can_edit === true || data.permissions?.can_update_selection === true)
    ) {
      workMode.value = 'edit'
    }

    if (workMode.value !== 'approve' && data.permissions?.can_approve === true && reviewCanApprove(nextStatus)) {
      workMode.value = 'approve'
    }
  }

  async function loadWorkDetail(options?: { silent?: boolean }) {
    const id = workReviewId.value
    if (!id) return
    if (!options?.silent) {
    workLoading.value = true
    workError.value = null
    }
    try {
      const previousStatus = normalizeReviewStatus(workDetail.value?.review.status)
      const res = await reviewApi.getDetail(id)
      workDetail.value = res.data
      syncWorkModeAfterDetailUpdate(res.data, previousStatus)
      syncWorkEditState(res.data)
      if (normalizeReviewStatus(res.data.review.status) === 'evaluating') {
        startEvaluatingPoll()
      } else {
        stopEvaluatingPoll()
      }
    } catch (err: unknown) {
      if (!options?.silent) {
      workError.value = getApiErrorDisplay(err)
      }
    } finally {
      if (!options?.silent) {
      workLoading.value = false
    }
    }
  }

  function syncWorkEditState(data: QuotationReviewDetail) {
    const currentItemIds = new Set(data.items.map(item => item.id))
    for (const key of Object.keys(remarkByItemId)) {
      if (!currentItemIds.has(Number(key))) delete remarkByItemId[Number(key)]
    }
    for (const item of data.items) {
      if (!(item.id in remarkByItemId)) {
        remarkByItemId[item.id] = ''
      }
    }
  }

  function getWorkItemSelectedQuotationItemId(item: QuotationReviewItemDetail): number {
    return Number(item.selected_quotation_item_id ?? 0)
  }

  function workItemNeedsReason(item: QuotationReviewItemDetail): boolean {
    const selectedId = getWorkItemSelectedQuotationItemId(item)
    if (!selectedId) return false
    const recommendedId = Number(item.recommended_quotation_item_id ?? 0)
    return recommendedId > 0 && selectedId !== recommendedId
  }

  function setRemark(itemId: number, value: string) {
    remarkByItemId[itemId] = value
  }

  const workAllSuppliersSelected = computed(() => {
    const items = workDetail.value?.items ?? []
    if (items.length === 0) return false
    return items.every(item => getWorkItemSelectedQuotationItemId(item) > 0)
  })

  function getWorkItemRecommendedSupplierName(item: QuotationReviewItemDetail): string {
    const recommendedId = Number(item.recommended_quotation_item_id ?? 0)
    if (recommendedId < 1) return ''
    const candidate = item.candidates.find(c => c.quotation_item_id === recommendedId)
    return String(candidate?.company_name ?? candidate?.company_code ?? '').trim()
  }

  function getWorkItemSelectedSupplierName(item: QuotationReviewItemDetail): string {
    const selectedId = getWorkItemSelectedQuotationItemId(item)
    if (selectedId < 1) return ''
    const candidate = item.candidates.find(c => c.quotation_item_id === selectedId)
    return String(candidate?.company_name ?? candidate?.company_code ?? '').trim()
  }

  function buildSelectionsPayload(): QuotationReviewSelectionPayloadItem[] {
    return (workDetail.value?.items ?? []).map(item => ({
      quotation_review_item_id: item.id,
      selected_quotation_item_id: getWorkItemSelectedQuotationItemId(item),
      remark: remarkByItemId[item.id] ?? ''
    }))
  }

  async function saveWorkSelections() {
    const id = workReviewId.value
    if (!id || workSaving.value) return
    workSaving.value = true
    try {
      const res = await reviewApi.updateSelections(id, buildSelectionsPayload())
      workDetail.value = res.data
      syncWorkEditState(res.data)
      toast.add({ title: res.message, color: 'success', icon: 'i-lucide-circle-check' })
      handleUpdated()
    } catch (err: unknown) {
      toast.add({ title: getApiErrorDisplay(err), color: 'error', icon: 'i-lucide-circle-alert' })
    } finally {
      workSaving.value = false
    }
  }

  function openSubmitModal() {
    submitDescription.value = ''
    submitModalOpen.value = true
  }

  async function submitWorkReview() {
    const id = workReviewId.value
    if (!id || workSubmitting.value) return
    workSubmitting.value = true
    try {
      const previousStatus = normalizeReviewStatus(workDetail.value?.review.status)
      const res = await reviewApi.submit(id, submitDescription.value.trim(), buildSelectionsPayload())
      workDetail.value = res.data
      syncWorkModeAfterDetailUpdate(res.data, previousStatus)
      syncWorkEditState(res.data)
      toast.add({ title: res.message, color: 'success', icon: 'i-lucide-circle-check' })
      handleUpdated()
      submitModalOpen.value = false
    } catch (err: unknown) {
      toast.add({ title: getApiErrorDisplay(err), color: 'error', icon: 'i-lucide-circle-alert' })
    } finally {
      workSubmitting.value = false
    }
  }

  const listApprovingId = ref<number | null>(null)

  async function approveReviewById(id: number): Promise<void> {
    const res = await reviewApi.approve(id)
    if (workModalOpen.value && workReviewId.value === id) {
      workDetail.value = res.data
    }
    toast.add({ title: res.message, color: 'success', icon: 'i-lucide-circle-check' })
    handleUpdated()
    if (workModalOpen.value && workReviewId.value === id) closeWorkModal()
  }

  async function approveWorkReview() {
    const id = workReviewId.value
    if (!id || workApproving.value) return
    workApproving.value = true
    try {
      await approveReviewById(id)
    } catch (err: unknown) {
      toast.add({ title: getApiErrorDisplay(err), color: 'error', icon: 'i-lucide-circle-alert' })
    } finally {
      workApproving.value = false
    }
  }

  async function approveReviewFromList(row: QuotationReviewListRow) {
    const id = row.id
    if (!id || listApprovingId.value != null) return
    const perms = rowReviewPermissions(row)
    if (perms?.can_approve !== true || !reviewCanApprove(normalizeReviewStatus(row.status))) return
    listApprovingId.value = id
    try {
      await approveReviewById(id)
    } catch (err: unknown) {
      toast.add({ title: getApiErrorDisplay(err), color: 'error', icon: 'i-lucide-circle-alert' })
    } finally {
      listApprovingId.value = null
    }
  }

  function openRejectModal() {
    rejectReviewId.value = workReviewId.value
    rejectReason.value = ''
    rejectModalOpen.value = true
  }

  function openRejectModalFromList(row: QuotationReviewListRow) {
    rejectReviewId.value = row.id
    rejectReason.value = ''
    rejectModalOpen.value = true
  }

  async function confirmReject() {
    const id = rejectReviewId.value
    const reason = rejectReason.value.trim()
    if (!id || !reason || workRejecting.value) return
    workRejecting.value = true
    try {
      const res = await reviewApi.reject(id, reason)
      if (workModalOpen.value && workReviewId.value === id) {
        workDetail.value = res.data
      }
      rejectModalOpen.value = false
      rejectReviewId.value = null
      toast.add({ title: res.message, color: 'success', icon: 'i-lucide-circle-check' })
      handleUpdated()
      if (workModalOpen.value && workReviewId.value === id) closeWorkModal()
    } catch (err: unknown) {
      toast.add({ title: getApiErrorDisplay(err), color: 'error', icon: 'i-lucide-circle-alert' })
    } finally {
      workRejecting.value = false
    }
  }

  async function runEvaluationById(id: number): Promise<void> {
    const res = await reviewApi.runEvaluation(id)
    if (workModalOpen.value && workReviewId.value === id) {
      workDetail.value = res.data
      startEvaluatingPoll()
    }
    toast.add({ title: res.message, color: 'success', icon: 'i-lucide-circle-check' })
    handleUpdated()
  }

  async function rerunEvaluation() {
    const id = workReviewId.value
    if (!id || workEvaluating.value) return
    workEvaluating.value = true
    try {
      await runEvaluationById(id)
    } catch (err: unknown) {
      toast.add({ title: getApiErrorDisplay(err), color: 'error', icon: 'i-lucide-circle-alert' })
    } finally {
      workEvaluating.value = false
    }
  }

  const listRunningEvaluationId = ref<number | null>(null)

  async function runEvaluationFromList(row: QuotationReviewListRow) {
    const id = row.id
    if (!id || listRunningEvaluationId.value != null) return
    const perms = rowReviewPermissions(row)
    if (perms?.can_run_evaluation !== true) return
    listRunningEvaluationId.value = id
    try {
      await runEvaluationById(id)
    } catch (err: unknown) {
      toast.add({ title: getApiErrorDisplay(err), color: 'error', icon: 'i-lucide-circle-alert' })
    } finally {
      listRunningEvaluationId.value = null
    }
  }

  type WorkItemMatrixState = { gridApi: GridApi | null, syncingSelection: boolean }
  const workItemMatrixById = reactive<Record<number, WorkItemMatrixState>>({})

  function ensureWorkItemMatrixState(itemId: number): WorkItemMatrixState {
    if (!workItemMatrixById[itemId]) {
      workItemMatrixById[itemId] = { gridApi: null, syncingSelection: false }
    }
    return workItemMatrixById[itemId]
  }

  function clearWorkItemMatrixState() {
    for (const key of Object.keys(workItemMatrixById)) {
      delete workItemMatrixById[Number(key)]
    }
  }

  function formatReviewItemTitle(item: QuotationReviewItemDetail): string {
    const groupName = String(item.item_group_name ?? '').trim()
    const itemName = String(item.item_name ?? '').trim()
    if (groupName && itemName) return `${groupName} · ${itemName}`
    return groupName || itemName || ''
  }

  function formatReviewItemCodeLine(item: QuotationReviewItemDetail): string {
    const groupCode = String(item.item_group_code ?? '').trim()
    const itemCode = String(item.item_code ?? '').trim()
    if (groupCode && itemCode) return `${groupCode} · ${itemCode}`
    return groupCode || itemCode
  }

  function createWorkItemCandidatesDatasource(item: QuotationReviewItemDetail): IDatasource {
    return createServerSideDatasource<Record<string, unknown>>(
      50,
      (payload: GridRequestPayload, request: IGetRowsParams) => ({
        ...payload,
        filters: Object.keys(request.filterModel ?? {}).length > 0
          ? (request.filterModel as Record<string, unknown>)
          : undefined
      }),
      params => reviewApi.listItemCandidates(item.id, params)
    )
  }

  const candidateEvaluationDetailOpen = ref(false)
  const candidateEvaluationDetail = ref<QuotationReviewCandidate | null>(null)

  function closeCandidateEvaluationDetail() {
    candidateEvaluationDetailOpen.value = false
    candidateEvaluationDetail.value = null
  }

  function openCandidateEvaluationDetail(item: QuotationReviewItemDetail, row: Record<string, unknown>) {
    const quotationItemId = Number(row.quotation_item_id ?? 0)
    const candidate = item.candidates.find(c => c.quotation_item_id === quotationItemId) ?? null
    if (!candidate) return
    candidateEvaluationDetail.value = candidate
    candidateEvaluationDetailOpen.value = true
  }

  function workItemMatrixActions(item: QuotationReviewItemDetail): AgGridActionsConfig {
    return {
      edit: {
        tooltip: t('common.viewDetail'),
        onClick: (row) => openCandidateEvaluationDetail(item, row as Record<string, unknown>)
      },
      delete: { hide: true }
    }
  }

  const workItemMatrixColumnDefs = computed<ColDef[]>(() => [
    {
      field: 'supplier_quotation',
      headerName: t('quotationReview.colSupplierQuotation'),
      headerTooltip: t('quotationReview.colSupplierQuotation'),
      tooltipValueGetter: ({ value }) => String(value ?? '')
    },
    {
      field: 'score',
        headerName: t('quotationReview.colTotalScore'),
      sortable: false,
      filter: false,
      valueFormatter: ({ value }) => value != null && value !== '' ? formatNumber(value) : ''
    },
    {
      field: 'rank',
        headerName: t('quotationReview.colRankScore'),
      sortable: false,
      filter: false
    },
    {
      field: 'evaluation_reason',
      headerName: t('quotationReview.colEvaluationReason'),
      headerTooltip: t('quotationReview.colEvaluationReason'),
      sortable: false,
      filter: false,
      tooltipValueGetter: ({ value }) => String(value ?? '')
    }
  ])

  function getWorkItemRowId(params: { data?: Record<string, unknown> }): string {
    return params.data?.quotation_item_id != null ? String(params.data.quotation_item_id) : ''
  }

  function getWorkItemMatrixRowClassFor(item: QuotationReviewItemDetail) {
    return (params: { data?: Record<string, unknown> }) => {
      const quotationItemId = Number(params.data?.quotation_item_id ?? 0)
      if (quotationItemId < 1) return undefined
      const selectedId = getWorkItemSelectedQuotationItemId(item)
      if (selectedId > 0 && quotationItemId === selectedId) return 'ag-row-selected-soft'
      const recommendedId = Number(item.recommended_quotation_item_id ?? 0)
      if (recommendedId > 0 && quotationItemId === recommendedId) return 'ag-row-recommended'
      return undefined
    }
  }

  function syncWorkItemMatrixSelection(item: QuotationReviewItemDetail) {
    const state = workItemMatrixById[item.id]
    const api = state?.gridApi
    if (!api || api.isDestroyed() || !workIsEditable.value) return
    const targetId = getWorkItemSelectedQuotationItemId(item)
    state.syncingSelection = true
    try {
      api.forEachNode((node) => {
        const itemId = Number(node.data?.quotation_item_id ?? 0)
        const shouldSelect = targetId > 0 && itemId === targetId
        if (node.isSelected() !== shouldSelect) node.setSelected(shouldSelect)
      })
      api.redrawRows()
    } finally {
      state.syncingSelection = false
    }
  }

  function onWorkItemGridReady(item: QuotationReviewItemDetail, event: GridReadyEvent) {
    const state = ensureWorkItemMatrixState(item.id)
    state.gridApi = event.api
    syncWorkItemMatrixSelection(item)
  }

  watch(
    () => workDetail.value?.items,
    (items) => {
      if (!items?.length) return
      for (const item of items) {
    syncWorkItemMatrixSelection(item)
  }
    },
    { deep: true },
  )

  function applyWorkItemSelection(item: QuotationReviewItemDetail, quotationItemId: number): QuotationReviewItemDetail {
    return { ...item, selected_quotation_item_id: quotationItemId }
  }

  function onWorkItemSelectionChanged(item: QuotationReviewItemDetail, event: SelectionChangedEvent) {
    const state = workItemMatrixById[item.id]
    if (!workIsEditable.value || state?.syncingSelection || workSaving.value || workSubmitting.value) return
    const selected = event.api.getSelectedRows()[0] as Record<string, unknown> | undefined
    const quotationItemId = Number(selected?.quotation_item_id ?? 0)
    if (quotationItemId < 1 || quotationItemId === getWorkItemSelectedQuotationItemId(item)) return
    if (!workDetail.value) return
    const idx = workDetail.value.items.findIndex(i => i.id === item.id)
    if (idx < 0) return
    workDetail.value.items[idx] = applyWorkItemSelection(item, quotationItemId)
  }

  function formatScoreContribution(value: number | null | undefined): string {
    if (value == null) return ''
    return formatNumber(value)
  }

  const comparisonModalOpen = ref(false)
  const comparisonModalItem = ref<QuotationReviewItemDetail | null>(null)
  const comparisonMatrix = ref<QuotationReviewComparisonMatrix | null>(null)
  const comparisonMatrixLoading = ref(false)

  function closeComparisonModal() {
    comparisonModalOpen.value = false
    comparisonModalItem.value = null
    comparisonMatrix.value = null
  }

  async function openComparisonModal(item: QuotationReviewItemDetail) {
    comparisonModalItem.value = item
    comparisonModalOpen.value = true
    comparisonMatrix.value = null
    comparisonMatrixLoading.value = true
    try {
      const res = await reviewApi.getItemComparisonMatrix(item.id)
      comparisonMatrix.value = res.data
    } catch (err: unknown) {
      toast.add({ title: getApiErrorDisplay(err), color: 'error', icon: 'i-lucide-circle-alert' })
    } finally {
      comparisonMatrixLoading.value = false
    }
  }

  function supplierColumnField(index: number): string {
    return `supplier_${index}`
  }

  const comparisonPivotColumnDefs = computed<ColDef[]>(() => {
    const matrix = comparisonMatrix.value
    if (!matrix) return []

    const columns: ColDef[] = [
      {
        field: 'criterion_name',
        headerName: t('quotationReview.scoreBreakdownCriteria'),
        headerTooltip: t('quotationReview.scoreBreakdownCriteria'),
        pinned: 'left',
        minWidth: 160,
        sortable: false,
        filter: false,
        tooltipValueGetter: ({ value }) => String(value ?? '')
      }
    ]

    matrix.suppliers.forEach((supplier, index) => {
      columns.push({
        field: supplierColumnField(index),
        headerName: supplier,
        headerTooltip: supplier,
        minWidth: 110,
        sortable: false,
        filter: false,
        valueFormatter: ({ value }) => formatScoreContribution(value as number | null | undefined),
        tooltipValueGetter: ({ value }) => formatScoreContribution(value as number | null | undefined)
      })
    })

    columns.push(
      {
        field: 'finding_merged',
        headerName: t('quotationReview.scoreBreakdownFinding'),
        headerTooltip: t('quotationReview.scoreBreakdownFinding'),
        flex: 2,
        minWidth: 240,
        wrapText: true,
        autoHeight: true,
        sortable: false,
        filter: false,
        cellClass: 'qrev-wrap-cell-text'
      },
      {
        field: 'reason_merged',
        headerName: t('quotationReview.scoreBreakdownScoreReason'),
        headerTooltip: t('quotationReview.scoreBreakdownScoreReason'),
        flex: 2,
        minWidth: 240,
        wrapText: true,
        autoHeight: true,
        sortable: false,
        filter: false,
        cellClass: 'qrev-wrap-cell-text'
      }
    )

    return columns
  })

  const comparisonPivotRows = computed<Record<string, unknown>[]>(() => {
    const matrix = comparisonMatrix.value
    if (!matrix) return []

    return matrix.criteria.map((criterion, rowIndex) => {
      const row: Record<string, unknown> = {
        id: `criterion-${rowIndex}`,
        criterion_name: criterion.criterion_name
      }
      const findingLines: string[] = []
      const reasonLines: string[] = []

      matrix.suppliers.forEach((supplier, index) => {
        const candidate = criterion.candidates.find(c => c.supplier_quotation === supplier)
        row[supplierColumnField(index)] = candidate?.score_contribution ?? null
        if (candidate?.finding) findingLines.push(`${supplier}: ${candidate.finding}`)
        if (candidate?.score_reason) reasonLines.push(`${supplier}: ${candidate.score_reason}`)
      })

      row.finding_merged = findingLines.join('\n')
      row.reason_merged = reasonLines.join('\n')
      return row
    })
  })

  function getComparisonRowId(params: { data?: { id?: string } }): string {
    return params.data?.id != null ? String(params.data.id) : ''
  }

  const workHeaderFields = computed(() => {
    const review = workReview.value
    if (!review) return []
    return [
      {
        key: 'code',
        label: t('quotationReview.fieldCode'),
        value: review.code,
        icon: 'i-lucide-hash',
        tone: 'sky' as const,
        mono: true,
        emphasis: true
      },
      {
        key: 'rfq',
        label: t('quotationReview.fieldRfqCode'),
        value: review.quotation_request_code,
        icon: 'i-lucide-file-text',
        tone: 'violet' as const
      },
      {
        key: 'qc_doc_no',
        label: t('quotationReview.fieldQcDocNo'),
        value: review.qc_doc_no?.trim() || '—',
        icon: 'i-lucide-badge-check',
        tone: 'primary' as const,
        mono: true,
        emphasis: true
      },
      {
        key: 'person_in_charge',
        label: colLabel('person_in_charge_username'),
        value: review.person_in_charge_username ?? '',
        icon: 'i-lucide-user-cog',
        tone: 'emerald' as const
      },
      {
        key: 'created',
        label: t('common.createdAt'),
        value: formatDate(review.created_at),
        icon: 'i-lucide-calendar',
        tone: 'amber' as const
      }
    ]
  })

  const lifecycleActiveIndex = computed(() => {
    const status = reviewStatus.value
    const idx = REVIEW_LIFECYCLE_STEPS.findIndex(s => s.slug === status)
    if (idx >= 0) return idx
    if (status === 'rejected' || status === 'cancelled') return 3
    return 0
  })

  const workSummary = computed(() => {
    const items = workDetail.value?.items ?? []
    let candidates = 0
    let selected = 0
    for (const item of items) {
      candidates += item.candidates?.length ?? 0
      if (getWorkItemSelectedQuotationItemId(item) > 0) selected += 1
    }
    return {
      items: String(items.length),
      candidates: String(candidates),
      selected: `${selected}/${items.length}`,
      criteria: String(workCriteria.value.length)
    }
  })

  const workSummaryStatFields = [
    { key: 'items' as const, labelKey: 'quotationReview.summaryItems', icon: 'i-lucide-package', card: 'qr-accent-card--amount-sky', iconBox: 'qr-accent-icon-box--sky', iconClass: 'qr-accent-icon--sky', valueClass: 'qr-accent-value--sky' },
    { key: 'candidates' as const, labelKey: 'quotationReview.summaryCandidates', icon: 'i-lucide-building-2', card: 'qr-accent-card--amount-violet', iconBox: 'qr-accent-icon-box--violet', iconClass: 'qr-accent-icon--violet', valueClass: 'qr-accent-value--violet' },
    { key: 'selected' as const, labelKey: 'quotationReview.summarySelected', icon: 'i-lucide-badge-check', card: 'qr-accent-card--amount-emerald', iconBox: 'qr-accent-icon-box--emerald', iconClass: 'qr-accent-icon--emerald', valueClass: 'qr-accent-value--emerald' },
    { key: 'criteria' as const, labelKey: 'common.criteria', icon: 'i-lucide-sparkles', card: 'qr-accent-card--amount-amber', iconBox: 'qr-accent-icon-box--amber', iconClass: 'qr-accent-icon--amber', valueClass: 'qr-accent-value--amber' }
  ]

  function headerFieldAccent(tone: string) {
    return {
      card: `qr-accent-card--${tone}`,
      iconBox: `qr-accent-icon-box--${tone}`,
      icon: `qr-accent-icon--${tone}`
    }
  }

  watch(
    () => [workModalOpen.value, workReviewId.value] as const,
    ([isOpen, id]) => {
      if (isOpen && id) void loadWorkDetail()
      if (!isOpen) {
        stopEvaluatingPoll()
        workDetail.value = null
        workLoading.value = false
        workError.value = null
        clearWorkItemMatrixState()
      }
    }
  )

  function openWorkModal(row: QuotationReviewListRow, mode: QuotationReviewWorkMode) {
    workReviewId.value = row.id
    workMode.value = mode
    workModalOpen.value = true
  }

  function resolveWorkMode(row: QuotationReviewListRow): QuotationReviewWorkMode {
    const status = normalizeReviewStatus(row.status)
    const perms = rowReviewPermissions(row)
    if (perms?.can_approve && reviewCanApprove(status)) return 'approve'
    if (
      (perms?.can_edit === true || perms?.can_update_selection === true)
      && (status === 'pending_evaluation' || status === 'rejected')
    ) return 'edit'
    if (perms?.can_run_evaluation && status === 'draft') return 'edit'
    return 'view'
  }

  function handleUpdated() {
    listGrid.reload()
  }

  const cancelModalOpen = ref(false)
  const cancelReviewId = ref<number | null>(null)
  const cancelReason = ref('')
  const cancelSubmitting = ref(false)

  function openCancelModal(row: QuotationReviewListRow) {
    cancelReviewId.value = row.id
    cancelReason.value = ''
    cancelModalOpen.value = true
  }

  function openCancelModalFromWork() {
    const id = workReviewId.value
    if (!id) return
    cancelReviewId.value = id
    cancelReason.value = ''
    cancelModalOpen.value = true
  }

  function reviewCanCancelOnList(row: QuotationReviewListRow): boolean {
    const perms = rowReviewPermissions(row)
    if (perms?.can_cancel !== true) return false
    return reviewCanCancel(normalizeReviewStatus(row.status))
  }

  async function confirmCancel() {
    const id = cancelReviewId.value
    const reason = cancelReason.value.trim()
    if (!id || !reason || cancelSubmitting.value) return
    cancelSubmitting.value = true
    try {
      const res = await reviewApi.cancel(id, reason)
      toast.add({ title: res.message, color: 'success', icon: 'i-lucide-circle-check' })
      cancelModalOpen.value = false
      cancelReviewId.value = null
      if (workModalOpen.value && workReviewId.value === id) closeWorkModal()
      handleUpdated()
    } catch (err: unknown) {
      toast.add({ title: getApiErrorDisplay(err), color: 'error', icon: 'i-lucide-circle-alert' })
    } finally {
      cancelSubmitting.value = false
    }
  }

  const gridActions = computed<AgGridActionsConfig>(() => ({
    edit: {
      onClick: (row) => openWorkModal(row as QuotationReviewListRow, resolveWorkMode(row as QuotationReviewListRow))
    },
    extraActions: [
      {
        key: 'run-evaluation',
        icon: 'i-lucide-sparkles',
        tooltip: t('quotationReview.actionRunEvaluation'),
        color: 'primary',
        variant: 'soft',
        show: row => rowReviewPermissions(row as QuotationReviewListRow)?.can_run_evaluation === true,
        disabled: row => listRunningEvaluationId.value === (row as QuotationReviewListRow).id,
        onClick: row => { void runEvaluationFromList(row as QuotationReviewListRow) }
      },
      {
        key: 'approve-review',
        icon: 'i-lucide-check-check',
        tooltip: t('quotationReview.actionApprove'),
        color: 'primary',
        variant: 'soft',
        show: row => {
          const r = row as QuotationReviewListRow
          const perms = rowReviewPermissions(r)
          return perms?.can_approve === true && reviewCanApprove(normalizeReviewStatus(r.status))
        },
        disabled: row => listApprovingId.value === (row as QuotationReviewListRow).id,
        onClick: row => { void approveReviewFromList(row as QuotationReviewListRow) }
      },
      {
        key: 'reject-review',
        icon: 'i-lucide-x',
        tooltip: t('quotationReview.actionReject'),
        color: 'error',
        variant: 'soft',
        show: row => {
          const r = row as QuotationReviewListRow
          const perms = rowReviewPermissions(r)
          return perms?.can_reject === true && reviewCanApprove(normalizeReviewStatus(r.status))
        },
        onClick: row => openRejectModalFromList(row as QuotationReviewListRow)
      }
    ],
    delete: {
      icon: 'i-lucide-ban',
      color: 'warning',
      tooltip: t('quotationReview.actionCancel'),
      message: t('quotationReview.cancelListPopoverHint'),
      show: row => reviewCanCancelOnList(row as QuotationReviewListRow),
      onConfirm: row => openCancelModal(row as QuotationReviewListRow)
    }
  }))

  const gridCreate = computed<AgGridCreateConfig>(() => ({
    size: 'lg',
    label: t('quotationReview.createTitle'),
    icon: 'i-lucide-file-plus'
  }))

  const createRfqId = ref<number | undefined>(undefined)
  const createCriteriaIds = ref<number[]>([])
  const createRfqOptions = ref<Array<{ label: string, value: number }>>([])
  const createCriteriaOptions = ref<Array<{ label: string, value: number }>>([])
  const createLoadingOptions = ref(false)
  const createSubmitting = ref(false)

  useAgGridForm({
    formModalFooterVisible: computed(() => Boolean(createRfqId.value) && createCriteriaIds.value.length > 0)
  })

  const criteriaModalOpen = ref(false)
  const criteriaLoading = ref(false)
  const criteriaSaving = ref(false)
  const criteriaDeletingId = ref<number | null>(null)
  const criteriaCatalog = ref<QuotationReviewCriterion[]>([])
  const criterionFormOpen = ref(false)
  const criterionFormMode = ref<'create' | 'edit'>('create')
  const criterionFormId = ref<number | null>(null)
  const criterionForm = reactive({
    name: '',
    prompt: ''
  })
  const criterionFormErrors = ref<Record<string, string>>({})

  const criterionFormCanSave = computed(() =>
    criterionForm.name.trim() !== '' && criterionForm.prompt.trim() !== ''
  )

  function resetCriterionForm() {
    criterionForm.name = ''
    criterionForm.prompt = ''
    criterionFormErrors.value = {}
    criterionFormId.value = null
  }

  function openCriteriaModal() {
    criteriaModalOpen.value = true
    void loadCriteriaCatalog()
  }

  async function loadCriteriaCatalog() {
    criteriaLoading.value = true
    try {
      const res = await reviewApi.listCriteriaManage()
      criteriaCatalog.value = res.data ?? []
    } catch (err: unknown) {
      criteriaCatalog.value = []
      toast.add({ title: getApiErrorDisplay(err), color: 'error', icon: 'i-lucide-circle-alert' })
    } finally {
      criteriaLoading.value = false
    }
  }

  function openCriterionCreateForm() {
    resetCriterionForm()
    criterionFormMode.value = 'create'
    criterionFormOpen.value = true
  }

  function openCriterionEditForm(criterion: QuotationReviewCriterion) {
    resetCriterionForm()
    criterionFormMode.value = 'edit'
    criterionFormId.value = criterion.id ?? null
    criterionForm.name = criterion.name || criterion.criterion_name || ''
    const snapshotPrompt = criterion.criterion_snapshot && typeof criterion.criterion_snapshot.prompt === 'string'
      ? criterion.criterion_snapshot.prompt
      : ''
    criterionForm.prompt = criterion.prompt || snapshotPrompt
    criterionFormOpen.value = true
  }

  async function saveCriterionForm() {
    if (criteriaSaving.value) return
    criteriaSaving.value = true
    criterionFormErrors.value = {}
    const payload = {
      name: criterionForm.name.trim(),
      prompt: criterionForm.prompt.trim()
    }
    try {
      if (criterionFormMode.value === 'create') {
        const res = await reviewApi.createCriterion(payload)
        toast.add({ title: res.message, color: 'success', icon: 'i-lucide-circle-check' })
      } else if (criterionFormId.value) {
        const res = await reviewApi.updateCriterion(criterionFormId.value, payload)
        toast.add({ title: res.message, color: 'success', icon: 'i-lucide-circle-check' })
      }
      criterionFormOpen.value = false
      await Promise.all([loadCriteriaCatalog(), loadCreateOptions()])
    } catch (err: unknown) {
      criterionFormErrors.value = getApiFieldErrors(err)
      toast.add({ title: getApiErrorDisplay(err), color: 'error', icon: 'i-lucide-circle-alert' })
    } finally {
      criteriaSaving.value = false
    }
  }

  async function confirmDeleteCriterion(criterion: QuotationReviewCriterion) {
    const id = criterion.id
    if (!id || criteriaDeletingId.value !== null) return
    criteriaDeletingId.value = id
    try {
      const res = await reviewApi.deleteCriterion(id)
      toast.add({ title: res.message, color: 'success', icon: 'i-lucide-circle-check' })
      await Promise.all([loadCriteriaCatalog(), loadCreateOptions()])
    } catch (err: unknown) {
      toast.add({ title: getApiErrorDisplay(err), color: 'error', icon: 'i-lucide-circle-alert' })
    } finally {
      criteriaDeletingId.value = null
    }
  }

  async function loadCreateOptions() {
    createLoadingOptions.value = true
    try {
      const [rfqRes, criteriaRes] = await Promise.all([
        reviewApi.listEligibleRfqs({ page: 1, per_page: 200 }),
        reviewApi.listCriteria()
      ])
      createRfqOptions.value = (rfqRes.data?.items ?? []).map((row) => {
        const id = Number(row.id)
        const code = String(row.code ?? id)
        return { label: code, value: id }
      })
      createCriteriaOptions.value = (criteriaRes.data ?? [])
        .filter((criterion: QuotationReviewCriterion) => Number(criterion.id) > 0)
        .map((criterion: QuotationReviewCriterion) => ({
          label: criterion.name || criterion.criterion_name || String(criterion.id),
          value: Number(criterion.id)
        }))
    } catch {
      createRfqOptions.value = []
      createCriteriaOptions.value = []
    } finally {
      createLoadingOptions.value = false
    }
  }

  async function submitCreate() {
    const rfqId = createRfqId.value
    const criteriaIds = createCriteriaIds.value
    if (!rfqId || criteriaIds.length === 0 || createSubmitting.value) return
    createSubmitting.value = true
    try {
      const res = await reviewApi.createFromRfq({
        quotation_request_id: rfqId,
        criteria_ids: criteriaIds,
        run_evaluation: false
      })
      toast.add({ title: res.message, color: 'success', icon: 'i-lucide-circle-check' })
      createRfqId.value = undefined
      createCriteriaIds.value = []
      handleUpdated()
      workReviewId.value = res.data.review.id
      workMode.value = 'edit'
      workModalOpen.value = true
    } catch (err: unknown) {
      toast.add({ title: getApiErrorDisplay(err), color: 'error', icon: 'i-lucide-circle-alert' })
    } finally {
      createSubmitting.value = false
    }
  }

  function openReviewFromQuery() {
    const rawId = route.query.reviewId
    const reviewId = Number(Array.isArray(rawId) ? rawId[0] : rawId)
    if (!Number.isInteger(reviewId) || reviewId < 1) return
    const rawMode = route.query.mode
    const mode = String(Array.isArray(rawMode) ? rawMode[0] : rawMode ?? 'view')
    workReviewId.value = reviewId
    workMode.value = mode === 'edit' || mode === 'approve' ? mode : 'view'
    workModalOpen.value = true
  }

  onMounted(() => {
    void loadCreateOptions()
    openReviewFromQuery()
  })

  const isReviewDraft = computed(() => reviewStatus.value === 'draft')

  const canRunReviewEvaluation = computed(
    () => workPermissions.value?.can_run_evaluation === true && isReviewDraft.value
  )
  const canRefreshReviewEvaluation = computed(() => isReviewEvaluating.value)
  const canSubmitReview = computed(
    () =>
      workPermissions.value?.can_submit === true
      && workPermissions.value?.submit_in_progress !== true
      && workAllSuppliersSelected.value
  )

  const canSaveReviewSelections = computed(
    () =>
      workIsEditable.value
      && workPermissions.value?.can_submit !== true
      && workPermissions.value?.submit_in_progress !== true
  )
  const canApproveReview = computed(
    () =>
      workIsApprovable.value
      && workPermissions.value?.can_approve === true
      && workPermissions.value?.approval_in_progress !== true
  )
  const canRejectReview = computed(
    () =>
      workIsApprovable.value
      && workPermissions.value?.can_reject === true
      && workPermissions.value?.approval_in_progress !== true
  )
  const canCancelReview = computed(
    () =>
      workPermissions.value?.can_cancel === true
      && workPermissions.value?.approval_in_progress !== true
      && reviewCanCancel(reviewStatus.value)
  )

  const showWorkModalFooter = computed(() => {
    if (workMode.value === 'approve') {
      return canApproveReview.value || canRejectReview.value || canCancelReview.value
    }
    return canRunReviewEvaluation.value
      || canRefreshReviewEvaluation.value
      || workCanEnterSelectionMode.value
      || canSaveReviewSelections.value
      || canSubmitReview.value
      || canCancelReview.value
  })

  const showCandidateEvaluationDetails = computed(() => {
    const status = reviewStatus.value
    return status !== 'draft' && status !== 'evaluating'
  })

  return {
    t,
    formatNumber,
    formatDate,
    formatQuotationReviewStatus,
    rfqCardUi,
    REVIEW_LIFECYCLE_STEPS,
    loading,
    activeStatusTab,
    statusTabItems,
    selectedStatusItem,
    statusSelectWidthCh,
    columnDefs,
    quickView,
    quickViewColumnDefs,
    getRowId,
    gridActions,
    gridCreate,
    createRfqId,
    createCriteriaIds,
    createRfqOptions,
    createCriteriaOptions,
    createLoadingOptions,
    createSubmitting,
    submitCreate,
    criteriaModalOpen,
    criteriaLoading,
    criteriaSaving,
    criteriaDeletingId,
    criteriaCatalog,
    criterionFormOpen,
    criterionFormMode,
    criterionForm,
    criterionFormErrors,
    criterionFormCanSave,
    openCriteriaModal,
    openCriterionCreateForm,
    openCriterionEditForm,
    saveCriterionForm,
    confirmDeleteCriterion,
    workModalOpen,
    workModalTitle,
    workLoading,
    workError,
    workReview,
    workDetail,
    workCriteria,
    workMode,
    workPermissions,
    workIsEditable,
    workCanEnterSelectionMode,
    enterSupplierSelectionMode,
    workIsApprovable,
    isReviewEvaluating,
    showCandidateEvaluationDetails,
    showWorkModalFooter,
    canRunReviewEvaluation,
    canRefreshReviewEvaluation,
    canSaveReviewSelections,
    canSubmitReview,
    canApproveReview,
    canRejectReview,
    canCancelReview,
    reviewStatus,
    workSaving,
    workSubmitting,
    workApproving,
    workRejecting,
    workEvaluating,
    workAllSuppliersSelected,
    workHeaderFields,
    headerFieldAccent,
    workItemMatrixColumnDefs,
    formatReviewItemTitle,
    formatReviewItemCodeLine,
    createWorkItemCandidatesDatasource,
    getWorkItemRowId,
    getWorkItemMatrixRowClassFor,
    onWorkItemGridReady,
    syncWorkItemMatrixSelection,
    onWorkItemSelectionChanged,
    workItemMatrixActions,
    candidateEvaluationDetailOpen,
    candidateEvaluationDetail,
    closeCandidateEvaluationDetail,
    comparisonModalOpen,
    comparisonModalItem,
    openComparisonModal,
    closeComparisonModal,
    comparisonMatrixLoading,
    comparisonPivotColumnDefs,
    comparisonPivotRows,
    getComparisonRowId,
    getWorkItemRecommendedSupplierName,
    getWorkItemSelectedSupplierName,
    workItemNeedsReason,
    remarkByItemId,
    setRemark,
    reviewStatusBadgeColor,
    saveWorkSelections,
    submitWorkReview,
    openSubmitModal,
    submitModalOpen,
    submitDescription,
    approveWorkReview,
    openRejectModal,
    rejectModalOpen,
    rejectReason,
    confirmReject,
    rerunEvaluation,
    refreshWorkDetail: () => loadWorkDetail(),
    cancelModalOpen,
    cancelReason,
    cancelSubmitting,
    confirmCancel,
    openCancelModalFromWork,
    isReviewCancelled,
    isReviewRejected,
    lifecycleActiveIndex,
    workSummary,
    workSummaryStatFields
  }
}
