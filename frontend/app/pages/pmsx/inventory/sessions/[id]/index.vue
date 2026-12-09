<script setup lang="ts">
import { SELECT_EMPTY, fromSelectValue, toSelectValue } from '~/utils/selectEmpty'
import type { ColDef, ColGroupDef } from 'ag-grid-community'
import { useTranslation } from 'i18next-vue'
import { computed, onMounted, reactive, ref, watch } from 'vue'
import {
  type AgGridActionsConfig,
  type AgGridCreateConfig,
  createServerSideDatasource,
  type GridListResponse,
  type GridRequestPayload,
  useAgGridForm,
  useAgGridInfiniteList
} from '~/composables/useAgGrid'
import {
  chemicalColumns,
  chemicalFormFields,
  equipmentColumns,
  equipmentFormFields,
  type LineField,
  linePayload,
  stripBookFields
} from '~/utils/inventoryLines'
import { getApiErrorDisplay, getApiFieldErrors, getApiMessage, getApiStatus } from '~/utils/response'
import { activityLabel, sessionStatusMeta } from '~/utils/inventoryStatus'
import { fetchAllPages, INVENTORY_RENDER_STEP } from '~/utils/inventoryPaging'
import { hasErrors, requiredMessage, serverFieldErrors, validateLineForm } from '~/utils/inventoryValidation'

definePageMeta({ layout: 'default', middleware: 'auth' })

interface SessionDetail {
  id: number
  code: string
  name: string
  warehouse: { id: number, code: string, name: string } | null
  start_date: string
  end_date: string
  status: string
  description: string | null
  created_by: { id: number, name: string }
  line_count: number
  progress: { total: number, approved: number, percent: number, by_status?: Record<string, number> }
  cancel_reason?: string | null
}

interface LineRow {
  id: number
  status: string
  version: number
  item_name: string
  bravo_item_code?: string | null
  batch_no?: string | null
  serial_no?: string | null
  counted_by_user_id?: number | null
  warnings?: Array<{ message: string }>
  [key: string]: unknown
}

interface BookRow {
  id: number
  kind: 'chemical' | 'equipment'
  bravo_item_code: string | null
  item_name: string
  batch_no: string | null
  serial_no: string | null
  unit_name: string | null
  book_quantity: string | null
  book_entered: boolean
  version: number
  status: string
}

interface MemberRow {
  user_id: number
  name: string
  is_creator: boolean
}

interface ActivityRow {
  id: number
  action: string
  user_name: string | null
  created_at: string | null
}

interface LookupOption {
  id: number
  name: string
  code?: string
}

type TabId = 'chemicals' | 'equipment' | 'book' | 'confirmation' | 'members' | 'history' | 'import'

const { t } = useTranslation()
const { $api } = useNuxtApp()
const config = useRuntimeConfig()
const auth = useAuth()
const toast = useToast()
const route = useRoute()
const lookup = useLookup()

const sessionId = computed(() => Number(route.params.id))
const canView = computed(() => auth.hasFunction('INVENTORY_SESSION', 'VIEW'))
const canCount = computed(() => auth.hasFunction('INVENTORY_SESSION', 'COUNT'))
const canViewBook = computed(() => auth.hasFunction('INVENTORY_SESSION', 'VIEW_BOOK_QUANTITY') && !canCount.value)
const canUpdateBook = computed(() => auth.hasFunction('INVENTORY_SESSION', 'UPDATE_BOOK_QUANTITY') && !canCount.value)
const canAdd = computed(() => auth.hasFunction('INVENTORY_SESSION', 'ADD_LINE'))
const canUpdate = computed(() => auth.hasFunction('INVENTORY_SESSION', 'UPDATE'))
const canDeleteLine = computed(() => auth.hasFunction('INVENTORY_SESSION', 'DELETE_LINE'))
const canStart = computed(() => auth.hasFunction('INVENTORY_SESSION', 'START'))
const canComplete = computed(() => auth.hasFunction('INVENTORY_SESSION', 'COMPLETE'))
const canCancel = computed(() => auth.hasFunction('INVENTORY_SESSION', 'CANCEL'))
const canSubmit = computed(() => auth.hasFunction('INVENTORY_SESSION', 'SUBMIT'))
const canApprove = computed(() => auth.hasFunction('INVENTORY_SESSION', 'APPROVE'))
const canReject = computed(() => auth.hasFunction('INVENTORY_SESSION', 'REJECT'))
const canManageMembers = computed(() => auth.hasFunction('INVENTORY_SESSION', 'MANAGE_MEMBERS'))
const canImport = computed(() => auth.hasFunction('INVENTORY_SESSION', 'IMPORT'))
const canImportBook = computed(() => auth.hasFunction('INVENTORY_SESSION', 'IMPORT_BOOK_QUANTITY') && !canCount.value)
const canExport = computed(() => auth.hasFunction('INVENTORY_SESSION', 'EXPORT') || auth.hasFunction('INVENTORY_REPORT', 'EXPORT'))

const session = ref<SessionDetail | null>(null)
const tab = ref<TabId>('chemicals')
const loading = ref(false)
const saving = ref(false)
const editingId = ref<number | null>(null)
const editingVersion = ref(1)
const fieldErrors = ref<Record<string, string>>({})
const form = reactive<Record<string, string>>({})
const lookups = ref<Record<string, LookupOption[]>>({})
const bookKind = ref<'chemical' | 'equipment'>('chemical')
const bookPage = ref(1)
const bookLastPage = ref(1)
const bookRows = ref<BookRow[]>([])
const bookDraft = reactive<Record<string, string>>({})
const confirmRows = ref<Array<LineRow & { kind: 'chemical' | 'equipment' }>>([])
const confirmLoading = ref(false)
const confirmBusy = ref('')
const confirmVisible = ref(INVENTORY_RENDER_STEP)
const confirmShown = computed(() => confirmRows.value.slice(0, confirmVisible.value))
const rejectReason = reactive<Record<string, string>>({})
/** Lỗi lý do đếm lại theo dòng: bắt buộc nhập trước khi gửi. */
const rejectErrors = reactive<Record<string, string>>({})
const members = ref<MemberRow[]>([])
const selectedMembers = ref<number[]>([])
const userOptions = ref<Array<{ id: number, label: string }>>([])
const memberSearch = ref('')
const activity = ref<ActivityRow[]>([])
const cancelReason = ref('')
const cancelError = ref('')
const cancelOpen = ref(false)
const reviewModalOpen = ref(false)
/** Lỗi số sổ sách theo dòng (`${kind}-${id}`), hiện ngay dưới ô nhập. */
const bookErrors = reactive<Record<string, string>>({})
const membersError = ref('')
const loadFailed = ref('')
const sessionMeta = computed(() => sessionStatusMeta(session.value?.status ?? '', t))
const sessionUnlocked = computed(() => !!session.value && !['completed', 'cancelled'].includes(session.value.status))

/** Modal kiểm đếm hoặc màn xác nhận đã đổi dữ liệu: tải lại lưới, tiến độ và tab đang mở. */
async function onLinesChanged() {
  listGrid.reload()
  if (tab.value === 'confirmation') loadConfirmation().catch(notifyError)
  await loadSession().catch(notifyError)
}

function openCancel() {
  cancelReason.value = ''
  cancelError.value = ''
  cancelOpen.value = true
}

async function confirmCancel() {
  if (!cancelReason.value.trim()) {
    cancelError.value = requiredMessage(t, t('inventory.cancelReason'))
    return
  }
  await runSessionAction('cancel')
}

async function onImportDone() {
  listGrid.reload()
  await loadSession().catch(notifyError)
}

useHead(() => ({ title: session.value?.code ?? t('inventory.sessionDetail') }))

const sessionOpen = computed(() => session.value?.status === 'draft' || session.value?.status === 'in_progress')
const lineKind = computed<'chemical' | 'equipment'>(() => tab.value === 'equipment' ? 'equipment' : 'chemical')
const formFields = computed(() => lineKind.value === 'equipment' ? equipmentFormFields() : chemicalFormFields())

/** Kiểm đếm và sửa thông tin mặt hàng trực tiếp trên lưới (nút Chỉnh sửa trên từng dòng). */
const inline = useInventoryInlineEdit({
  kind: lineKind,
  sessionStatus: computed(() => session.value?.status),
  lookups,
  canCount,
  canEditInfo: computed(() => canAdd.value || canUpdate.value),
  canSubmit,
  canViewBook,
  onChanged: () => loadSession().catch(notifyError)
})
const photoCanEdit = computed(() => !!inline.photoLine.value && inline.canCountRow(inline.photoLine.value))
const tabs = computed(() => {
  const items: Array<{ id: TabId, label: string }> = [
    { id: 'chemicals', label: t('inventory.tabChemicals') },
    { id: 'equipment', label: t('inventory.tabEquipment') }
  ]
  if (canViewBook.value) items.push({ id: 'book', label: t('inventory.tabBook') })
  if (canImport.value || canImportBook.value) items.push({ id: 'import', label: t('inventory.tabImport') })
  items.push(
    { id: 'confirmation', label: t('inventory.tabConfirmation') },
    { id: 'members', label: t('inventory.tabMembers') },
    { id: 'history', label: t('inventory.tabHistory') }
  )
  return items
})

const columnDefs = computed<Array<ColDef | ColGroupDef>>(() => {
  const warehouseName = session.value?.warehouse?.name ?? ''
  return inline.decorateColumns(lineKind.value === 'equipment'
    ? equipmentColumns(t, canViewBook.value, warehouseName)
    : chemicalColumns(t, canViewBook.value, warehouseName))
})

const filteredUsers = computed(() => {
  const needle = memberSearch.value.trim().toLowerCase()
  if (!needle) return userOptions.value
  return userOptions.value.filter(item => item.label.toLowerCase().includes(needle))
})

function statusLabel(value: string) {
  const labels: Record<string, string> = {
    draft: t('inventory.statusDraft'),
    in_progress: t('inventory.statusInProgress'),
    pending_review: t('inventory.statusPendingReview'),
    completed: t('inventory.statusCompleted'),
    cancelled: t('inventory.statusCancelled'),
    pending: t('inventory.linePending'),
    counted: t('inventory.lineCounted'),
    recount_required: t('inventory.lineRecount'),
    approved: t('inventory.lineApproved')
  }
  return labels[value] ?? value
}

function progressLabel() {
  const progress = session.value?.progress
  if (!progress) return ''
  return `${progress.approved}/${progress.total} (${progress.percent}%)`
}

function notifyError(error: unknown) {
  toast.add({
    title: getApiStatus(error) === 409 ? t('inventory.versionConflict') : getApiErrorDisplay(error),
    color: 'error',
    icon: 'i-lucide-circle-alert'
  })
}

function resetForm() {
  fieldErrors.value = {}
  editingId.value = null
  editingVersion.value = 1
  for (const key of Object.keys(form)) Reflect.deleteProperty(form, key)
  for (const field of formFields.value) form[field.key] = ''
}

function applyRow(data: unknown) {
  const row = data as LineRow
  resetForm()
  editingId.value = row.id
  editingVersion.value = Number(row.version ?? 1)
  for (const field of formFields.value) {
    const value = row[field.key]
    form[field.key] = value == null ? '' : String(value)
  }
}

const { refreshForm, formKey } = useAgGridForm({ reset: resetForm, onEditLoad: applyRow })

function createDatasource() {
  return createServerSideDatasource<LineRow>(
    50,
    (payload: GridRequestPayload) => payload,
    async (payload) => {
      loading.value = true
      const response = await $api<GridListResponse<LineRow>>(`/inventory/sessions/${sessionId.value}/${lineKind.value === 'equipment' ? 'equipment' : 'chemicals'}`, { params: payload })
      if (!canViewBook.value) {
        for (const item of response.data.items ?? []) stripBookFields(item)
      }
      return response
    },
    () => {
      loading.value = false
    },
    (error) => {
      loading.value = false
      listGrid.loadError.value = getApiStatus(error) === 409 ? t('inventory.versionConflict') : getApiErrorDisplay(error)
    }
  )
}

const listGrid = useAgGridInfiniteList({
  createDatasource,
  reloadDeps: [tab, sessionId],
  loadErrorTitle: ''
})

const gridActions = computed<AgGridActionsConfig>(() => ({
  // Sửa trên lưới thay cho form Sửa: nút Chỉnh sửa/Lưu/Hủy nằm trong extraActions.
  edit: { hide: true },
  delete: {
    hide: !canDeleteLine.value,
    show: (row) => {
      const line = row as LineRow
      return sessionOpen.value && line.status === 'pending' && !inline.isEditing(line)
    },
    message: t('inventory.deleteLineQuestion'),
    remove: async id => $api(`/inventory/${lineKind.value === 'equipment' ? 'equipment' : 'chemicals'}/${id}`, { method: 'DELETE' })
  },
  onDeleted: () => loadSession(),
  extraActions: inline.rowActions.value
}))

const gridCreate = computed<AgGridCreateConfig>(() => ({
  hide: !canAdd.value || !sessionOpen.value,
  size: 'xl',
  onPrepare: resetForm
}))

function lookupItems(field: LineField) {
  const excluded = new Set(field.excludeCodes ?? [])
  const rows = (lookups.value[field.lookup ?? ''] ?? []).filter(item => item.code == null || !excluded.has(item.code))
  return [{ label: '—', value: SELECT_EMPTY }, ...rows.map(item => ({ label: item.name, value: String(item.id) }))]
}

async function loadLookups() {
  const codes = ['UNIT', 'PACKAGING_STATUS', 'LABEL_STATUS', 'CHEMICAL_APPEARANCE', 'EQUIPMENT_APPEARANCE', 'USAGE_STATUS', 'COMPLETENESS_STATUS', 'PROPOSED_ACTION', 'EQUIPMENT_CATEGORY']
  // Một request cho mọi nhóm: mỗi request đều phải qua xác thực và phân quyền.
  const response = await $api<{ data: Record<string, LookupOption[]> }>('/inventory/lookups', { params: { types: codes.join(',') } })
  lookups.value = Object.fromEntries(codes.map(code => [code, response.data?.[code] ?? []]))
}

async function loadSession() {
  const response = await $api<{ data: SessionDetail }>(`/inventory/sessions/${sessionId.value}`)
  session.value = response.data
}

function clearFieldError(key: string) {
  if (!fieldErrors.value[key]) return
  const next = { ...fieldErrors.value }
  Reflect.deleteProperty(next, key)
  fieldErrors.value = next
}

async function submitLine() {
  // Báo cùng lúc mọi trường thiếu hoặc sai, kèm tên trường, trước khi gửi lên server.
  fieldErrors.value = validateLineForm(formFields.value, form, t)
  if (hasErrors(fieldErrors.value)) return
  saving.value = true
  try {
    const body = linePayload(formFields.value, form)
    const path = lineKind.value === 'equipment' ? 'equipment' : 'chemicals'
    const response = editingId.value == null
      ? await $api<{ message: string, data: LineRow }>(`/inventory/sessions/${sessionId.value}/${path}`, { method: 'POST', body })
      : await $api<{ message: string, data: LineRow }>(`/inventory/${path}/${editingId.value}`, {
          method: 'PUT',
          body: { ...body, version: editingVersion.value }
        })
    toast.add({ title: getApiMessage(response), color: 'success', icon: 'i-lucide-check' })
    if (response.data.warnings?.length) {
      toast.add({ title: t('inventory.duplicateWarning'), description: response.data.warnings[0]?.message, color: 'warning' })
    }
    listGrid.reload()
    await loadSession()
    if (editingId.value == null) refreshForm()
  } catch (error) {
    if (getApiFieldErrors(error).length) {
      fieldErrors.value = serverFieldErrors(error)
    } else {
      notifyError(error)
    }
  } finally {
    saving.value = false
  }
}

async function runSessionAction(action: 'start' | 'submit' | 'complete' | 'cancel') {
  saving.value = true
  try {
    const response = await $api<{ data?: { warnings?: Array<{ message: string }> } }>(`/inventory/sessions/${sessionId.value}/${action}`, {
      method: 'POST',
      body: action === 'cancel' ? { cancel_reason: cancelReason.value.trim() } : undefined
    })
    toast.add({ title: getApiMessage(response), color: 'success', icon: 'i-lucide-check' })
    for (const warning of response.data?.warnings ?? []) {
      toast.add({ title: warning.message, color: 'warning', icon: 'i-lucide-triangle-alert' })
    }
    if (action === 'cancel') {
      cancelOpen.value = false
      cancelReason.value = ''
    }
    await loadSession()
  } catch (error) {
    const reasonError = action === 'cancel' ? getApiFieldErrors(error).find(item => item.name === 'cancel_reason') : undefined
    if (reasonError) cancelError.value = reasonError.message
    else notifyError(error)
  } finally {
    saving.value = false
  }
}

async function loadBook() {
  const response = await $api<GridListResponse<BookRow>>(`/inventory/sessions/${sessionId.value}/book-quantities`, {
    params: { page: bookPage.value, per_page: 50, kind: bookKind.value }
  })
  bookRows.value = response.data.items ?? []
  const total = response.data.pagination?.total ?? bookRows.value.length
  bookLastPage.value = Math.max(1, Math.ceil(total / 50))
  for (const row of bookRows.value) {
    bookDraft[`${row.kind}-${row.id}`] = row.book_quantity ?? ''
  }
}

function clearBookError(key: string) {
  Reflect.deleteProperty(bookErrors, key)
}

async function saveBook(row: BookRow) {
  const key = `${row.kind}-${row.id}`
  const raw = (bookDraft[key] ?? '').trim()
  const label = t('inventory.colBookQuantity')
  if (raw !== '' && !/^(?:0|[1-9]\d{0,11})(?:\.\d{1,6})?$/.test(raw)) {
    bookErrors[key] = t('inventory.validationDecimal', { field: label })
    return
  }
  Reflect.deleteProperty(bookErrors, key)
  saving.value = true
  try {
    const response = await $api(`/inventory/${row.kind === 'equipment' ? 'equipment' : 'chemicals'}/${row.id}/book-quantity`, {
      method: 'PATCH',
      body: { book_quantity: raw === '' ? null : raw, version: row.version }
    })
    toast.add({ title: getApiMessage(response), color: 'success', icon: 'i-lucide-check' })
    await loadBook()
  } catch (error) {
    const fieldError = getApiFieldErrors(error).find(item => item.name === 'book_quantity')
    if (fieldError) bookErrors[key] = fieldError.message
    else notifyError(error)
  } finally {
    saving.value = false
  }
}

async function loadConfirmationKind(kind: 'chemical' | 'equipment') {
  const path = kind === 'equipment' ? 'equipment' : 'chemicals'
  const rows = await fetchAllPages<LineRow>(async (page, perPage) => {
    const response = await $api<GridListResponse<LineRow>>(`/inventory/sessions/${sessionId.value}/${path}`, {
      params: { page, per_page: perPage }
    })
    const items = response.data.items ?? []
    return { items, total: response.data.pagination?.total ?? items.length }
  })
  return rows.map(row => ({ ...row, kind }))
}

let confirmToken = 0

async function loadConfirmation() {
  const token = ++confirmToken
  confirmLoading.value = true
  try {
    const [chemicals, equipment] = await Promise.all([
      loadConfirmationKind('chemical'),
      loadConfirmationKind('equipment')
    ])
    // Một lần tải mới hơn đã bắt đầu: bỏ kết quả cũ để không ghi đè dữ liệu mới.
    if (token !== confirmToken) return
    const rows = [...chemicals, ...equipment]
    if (!canViewBook.value) rows.forEach(stripBookFields)
    confirmRows.value = rows
  } finally {
    if (token === confirmToken) confirmLoading.value = false
  }
}

function clearRejectError(key: string) {
  Reflect.deleteProperty(rejectErrors, key)
}

function countedByMe(row: LineRow) {
  const me = Number(auth.user.value?.id ?? 0)
  return me > 0 && Number(row.counted_by_user_id ?? 0) === me
}

async function transition(row: LineRow & { kind: 'chemical' | 'equipment' }, action: 'submit' | 'approve' | 'reject') {
  const path = row.kind === 'equipment' ? 'equipment' : 'chemicals'
  const key = `${row.kind}-${row.id}`
  if (action === 'reject' && !(rejectReason[key] ?? '').trim()) {
    rejectErrors[key] = requiredMessage(t, t('inventory.rejectReason'))
    return
  }
  Reflect.deleteProperty(rejectErrors, key)
  confirmBusy.value = key
  let fresh: LineRow | null = null
  try {
    const response = await $api<{ message: string, data: LineRow }>(`/inventory/${path}/${row.id}/${action === 'reject' ? 'request-recount' : action}`, {
      method: 'POST',
      body: action === 'reject'
        ? { version: row.version, reject_reason: (rejectReason[key] ?? '').trim() }
        : { version: row.version }
    })
    fresh = response.data
    if (action === 'reject') rejectReason[key] = ''
    toast.add({ title: getApiMessage(response), color: 'success', icon: 'i-lucide-check' })
  } catch (error) {
    const reasonError = getApiFieldErrors(error).find(item => item.name === 'reject_reason')
    if (reasonError) rejectErrors[key] = reasonError.message
    else notifyError(error)
    // Lỗi (vd. 409 do người khác vừa sửa): đọc lại riêng dòng này để nút và version khớp dữ liệu mới nhất.
    fresh = await $api<{ data: LineRow }>(`/inventory/${path}/${row.id}`).then(result => result.data).catch(() => null)
  } finally {
    confirmBusy.value = ''
  }
  // Chỉ thay dòng vừa thao tác: tải lại cả đợt sau mỗi lần bấm làm đợt lớn (hàng nghìn dòng) rất chậm.
  replaceConfirmRow(row, fresh)
  await loadSession().catch(notifyError)
}

function replaceConfirmRow(row: LineRow & { kind: 'chemical' | 'equipment' }, fresh: LineRow | null) {
  const index = confirmRows.value.findIndex(item => item.kind === row.kind && item.id === row.id)
  if (index < 0) return
  if (!fresh) {
    // Dòng không còn đọc được (đã bị xóa hoặc mất quyền): bỏ khỏi danh sách.
    confirmRows.value.splice(index, 1)
    return
  }
  const next = { ...fresh, kind: row.kind }
  if (!canViewBook.value) stripBookFields(next)
  confirmRows.value.splice(index, 1, next)
}

async function loadMembers() {
  const [memberResponse, users] = await Promise.all([
    $api<{ data: MemberRow[] }>(`/inventory/sessions/${sessionId.value}/members`),
    lookup.getInternalUsers()
  ])
  members.value = memberResponse.data ?? []
  selectedMembers.value = members.value.map(item => item.user_id)
  userOptions.value = (users.data ?? []).map(item => ({ id: item.id, label: item.label }))
}

async function saveMembers() {
  membersError.value = ''
  if (selectedMembers.value.length === 0) {
    membersError.value = t('inventory.validationMembersRequired')
    return
  }
  saving.value = true
  try {
    const response = await $api(`/inventory/sessions/${sessionId.value}/members`, {
      method: 'PUT',
      body: { user_ids: [...new Set(selectedMembers.value)] }
    })
    toast.add({ title: getApiMessage(response), color: 'success', icon: 'i-lucide-check' })
    await loadMembers()
  } catch (error) {
    const fieldError = getApiFieldErrors(error).find(item => item.name === 'user_ids')
    if (fieldError) membersError.value = fieldError.message
    else notifyError(error)
  } finally {
    saving.value = false
  }
}

function toggleMember(id: number) {
  membersError.value = ''
  selectedMembers.value = selectedMembers.value.includes(id)
    ? selectedMembers.value.filter(item => item !== id)
    : [...selectedMembers.value, id]
}

async function loadActivity() {
  const response = await $api<{ data: ActivityRow[] }>(`/inventory/sessions/${sessionId.value}/activity`)
  activity.value = response.data ?? []
}

watch(tab, (next) => {
  if (next === 'book' && canViewBook.value) loadBook().catch(notifyError)
  if (next === 'confirmation') loadConfirmation().catch(notifyError)
  if (next === 'members') loadMembers().catch(notifyError)
  if (next === 'history') loadActivity().catch(notifyError)
})

watch(bookKind, () => {
  bookPage.value = 1
  if (tab.value === 'book') loadBook().catch(notifyError)
})

watch(bookPage, () => {
  if (tab.value === 'book') loadBook().catch(notifyError)
})

/** Link cũ tới trang /review và /count chuyển về đây kèm query: mở màn xác nhận hoặc đúng tab kiểm đếm. */
function openFromQuery() {
  if (route.query.review === '1' && (canApprove.value || canReject.value || canSubmit.value)) {
    reviewModalOpen.value = true
  }
  if (Number(route.query.count ?? 0) > 0 && route.query.kind === 'equipment') tab.value = 'equipment'
}

onMounted(async () => {
  if (!canView.value) return
  try {
    await Promise.all([loadSession(), loadLookups()])
    resetForm()
    openFromQuery()
  } catch (error) {
    loadFailed.value = getApiErrorDisplay(error)
    notifyError(error)
  }
})
</script>

<template>
  <div class="flex flex-col gap-4">
    <UAlert
      v-if="!canView"
      color="warning"
      variant="soft"
      icon="i-lucide-shield-off"
      :description="t('inventory.noSessionPermission')"
    />

    <template v-else-if="session">
      <div class="flex flex-wrap items-start justify-between gap-4 rounded-lg border border-default bg-default p-4">
        <div class="min-w-0 flex-1">
          <div class="flex flex-wrap items-center gap-2">
            <span class="font-mono text-sm text-muted">{{ session.code }}</span>
            <UBadge
              :color="sessionMeta.color"
              variant="subtle"
              :icon="sessionMeta.icon"
            >
              {{ sessionMeta.label }}
            </UBadge>
          </div>
          <h1 class="mt-1 truncate text-2xl font-semibold text-highlighted">
            {{ session.name }}
          </h1>
          <p class="mt-1 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-muted">
            <span class="inline-flex items-center gap-1"><UIcon
              name="i-lucide-warehouse"
              class="size-4"
            />{{ session.warehouse?.name ?? '—' }}</span>
            <span class="inline-flex items-center gap-1"><UIcon
              name="i-lucide-calendar-range"
              class="size-4"
            />{{ session.start_date }} – {{ session.end_date }}</span>
            <span class="inline-flex items-center gap-1"><UIcon
              name="i-lucide-list"
              class="size-4"
            />{{ t('inventory.lineCount') }}: {{ session.progress?.total ?? session.line_count ?? 0 }}</span>
          </p>
          <div
            v-if="session.progress"
            class="mt-3 max-w-md"
          >
            <div class="mb-1 flex justify-between text-xs text-muted">
              <span>{{ t('inventory.approvalProgress') }}</span>
              <span class="tabular-nums">{{ progressLabel() }}</span>
            </div>
            <UProgress
              :model-value="session.progress.percent"
              size="sm"
            />
          </div>
        </div>
        <div class="flex flex-wrap gap-2">
          <UButton
            v-if="canStart && session.status === 'draft'"
            icon="i-lucide-play"
            :loading="saving"
            @click="runSessionAction('start')"
          >
            {{ t('inventory.startSession') }}
          </UButton>
          <UButton
            v-if="canSubmit && session.status === 'in_progress'"
            icon="i-lucide-send"
            :loading="saving"
            @click="runSessionAction('submit')"
          >
            {{ t('inventory.submitSession') }}
          </UButton>
          <UButton
            v-if="canApprove || canReject"
            color="neutral"
            variant="soft"
            icon="i-lucide-clipboard-check"
            @click="reviewModalOpen = true"
          >
            {{ t('inventory.openReview') }}
          </UButton>
          <UButton
            v-if="canComplete && session.status === 'pending_review'"
            icon="i-lucide-check"
            :loading="saving"
            @click="runSessionAction('complete')"
          >
            {{ t('inventory.completeSession') }}
          </UButton>
          <UButton
            v-if="canCancel && ['draft', 'in_progress'].includes(session.status)"
            color="neutral"
            variant="soft"
            icon="i-lucide-ban"
            @click="openCancel"
          >
            {{ t('inventory.cancelSession') }}
          </UButton>
          <UButton
            v-if="canExport"
            color="neutral"
            variant="soft"
            icon="i-lucide-download"
            :to="`${config.public.apiBase}/inventory/sessions/${session.id}/export`"
            external
          >
            {{ t('inventory.exportWorkbook') }}
          </UButton>
        </div>
      </div>

      <CommonModal
        v-model:open="cancelOpen"
        size="md"
        :title="t('inventory.cancelTitle')"
        :dismissible="!saving"
      >
        <template #body>
          <div class="flex flex-col gap-3">
            <p class="text-sm text-muted">
              {{ t('inventory.cancelHint') }}
            </p>
            <UFormField
              :label="t('inventory.cancelReason')"
              required
              :error="cancelError"
            >
              <UTextarea
                v-model="cancelReason"
                :rows="4"
                maxlength="4000"
                class="w-full"
                @update:model-value="cancelError = ''"
              />
            </UFormField>
          </div>
        </template>
        <template v-if="cancelReason.trim()" #footer>
          <UButton
            color="error"
            icon="i-lucide-ban"
            :loading="saving"
            @click="confirmCancel"
          >
            {{ t('inventory.cancelConfirm') }}
          </UButton>
        </template>
      </CommonModal>

      <InventoryReviewModal
        v-model:open="reviewModalOpen"
        :session-id="session.id"
        @changed="onLinesChanged"
      />

      <div
        class="flex gap-2 overflow-x-auto border-b border-default"
        role="tablist"
      >
        <button
          v-for="item in tabs"
          :key="item.id"
          type="button"
          role="tab"
          class="border-b-2 px-3 py-2 text-sm whitespace-nowrap"
          :class="tab === item.id ? 'border-primary text-primary' : 'border-transparent text-muted'"
          :aria-selected="tab === item.id"
          @click="tab = item.id"
        >
          {{ item.label }}
        </button>
      </div>

      <div
        v-if="tab === 'import'"
        class="grid gap-4 lg:grid-cols-2"
      >
        <InventoryImportWizard
          v-if="canImport"
          :session-id="session.id"
          mode="items"
          :allow-count="canCount"
          :open="sessionUnlocked"
          @done="onImportDone"
        />
        <InventoryImportWizard
          v-if="canImportBook"
          :session-id="session.id"
          mode="book"
          :allow-count="false"
          :open="sessionUnlocked"
          @done="onImportDone"
        />
      </div>

      <!-- Đặt ngoài chuỗi v-if/v-else-if của các tab để không làm gãy chuỗi đó. -->
      <InventoryPhotoModal
        v-model:open="inline.photoOpen.value"
        :kind="lineKind"
        :line="inline.photoLine.value"
        :can-edit="photoCanEdit"
        @changed="inline.onPhotosChanged"
      />

      <div
        v-if="tab === 'chemicals' || tab === 'equipment'"
        class="flex flex-col gap-3"
      >
        <!-- Kiểm đếm và sửa trực tiếp trên lưới: bấm Chỉnh sửa ở từng dòng, nhập vào ô rồi bấm Lưu. -->
        <div class="inv-line-grid">
          <CommonAgGrid
            :key="lineKind"
            :loading="loading"
            :pagination="true"
            :filters="false"
            :sortable="true"
            :actions="gridActions"
            :create="gridCreate"
            :refresh="true"
            :column-defs="columnDefs"
            :stop-editing-when-cells-lose-focus="true"
            :tooltip-show-delay="200"
            @grid-ready="inline.onGridReady"
          >
            <template #form-modal-group>
              <div
                :key="formKey"
                class="grid gap-4 sm:grid-cols-2"
              >
                <p class="text-xs text-muted sm:col-span-2">
                  {{ t('inventory.requiredHint') }}
                </p>
                <UAlert
                  v-if="hasErrors(fieldErrors)"
                  class="sm:col-span-2"
                  color="error"
                  variant="soft"
                  icon="i-lucide-circle-alert"
                  :title="t('inventory.validationCheckFields')"
                />
                <UFormField
                  v-for="field in formFields"
                  :key="field.key"
                  :label="t(field.labelKey)"
                  :error="fieldErrors[field.key]"
                  :required="field.required"
                  :class="field.type === 'textarea' ? 'sm:col-span-2' : ''"
                >
                  <UInput
                    v-if="field.type === 'text' || field.type === 'decimal' || field.type === 'year'"
                    v-model="form[field.key]"
                    class="w-full"
                    :maxlength="field.max"
                    :inputmode="field.type === 'decimal' || field.type === 'year' ? 'decimal' : 'text'"
                    @update:model-value="clearFieldError(field.key)"
                  />
                  <UInput
                    v-else-if="field.type === 'date'"
                    v-model="form[field.key]"
                    type="date"
                    class="w-full"
                    @update:model-value="clearFieldError(field.key)"
                  />
                  <USelect
                    v-else-if="field.type === 'lookup'"
                    :model-value="toSelectValue(form[field.key])"
                    :items="lookupItems(field)"
                    value-key="value"
                    class="w-full"
                    @update:model-value="form[field.key] = fromSelectValue($event); clearFieldError(field.key)"
                  />
                  <UTextarea
                    v-else
                    v-model="form[field.key]"
                    class="w-full"
                    :maxlength="field.max ?? 4000"
                    @update:model-value="clearFieldError(field.key)"
                  />
                </UFormField>
              </div>
            </template>
            <template #form-modal-group-footer>
              <UButton
                :loading="saving"
                icon="i-lucide-save"
                @click="submitLine"
              >
                {{ t('common.save') }}
              </UButton>
            </template>
          </CommonAgGrid>
        </div>
      </div>

      <div
        v-else-if="tab === 'book'"
        class="flex flex-col gap-3"
      >
        <UFormField
          :label="t('inventory.bookKind')"
          class="max-w-xs"
        >
          <USelect
            v-model="bookKind"
            :items="[
              { label: t('inventory.tabChemicals'), value: 'chemical' },
              { label: t('inventory.tabEquipment'), value: 'equipment' }
            ]"
            value-key="value"
          />
        </UFormField>
        <div class="overflow-x-auto">
          <table class="min-w-full text-sm">
            <thead>
              <tr class="border-b border-default text-left text-muted">
                <th class="px-2 py-2">
                  {{ t('inventory.colBravo') }}
                </th>
                <th class="px-2 py-2">
                  {{ t('inventory.colItemName') }}
                </th>
                <th class="px-2 py-2">
                  {{ bookKind === 'chemical' ? t('inventory.colBatch') : t('inventory.colSerial') }}
                </th>
                <th class="px-2 py-2">
                  {{ t('inventory.colUnit') }}
                </th>
                <th class="px-2 py-2">
                  {{ t('inventory.colBookQuantity') }}
                </th>
                <th class="px-2 py-2">
                  {{ t('inventory.colStatus') }}
                </th>
                <th class="px-2 py-2" />
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="row in bookRows"
                :key="`${row.kind}-${row.id}`"
                class="border-b border-default"
              >
                <td class="px-2 py-2">
                  {{ row.bravo_item_code }}
                </td>
                <td class="px-2 py-2">
                  {{ row.item_name }}
                </td>
                <td class="px-2 py-2">
                  {{ bookKind === 'chemical' ? row.batch_no : row.serial_no }}
                </td>
                <td class="px-2 py-2">
                  {{ row.unit_name }}
                </td>
                <td class="px-2 py-2">
                  <UFormField :error="bookErrors[`${row.kind}-${row.id}`]">
                    <UInput
                      v-model="bookDraft[`${row.kind}-${row.id}`]"
                      inputmode="decimal"
                      :aria-label="t('inventory.colBookQuantity')"
                      :disabled="!canUpdateBook || ['completed', 'cancelled'].includes(session.status)"
                      @update:model-value="clearBookError(`${row.kind}-${row.id}`)"
                    />
                  </UFormField>
                </td>
                <td class="px-2 py-2">
                  {{ row.book_entered ? t('inventory.bookEntered') : t('inventory.bookMissing') }}
                </td>
                <td class="px-2 py-2">
                  <UButton
                    size="sm"
                    :disabled="!canUpdateBook || ['completed', 'cancelled'].includes(session.status)"
                    :loading="saving"
                    @click="saveBook(row)"
                  >
                    {{ t('inventory.bookSave') }}
                  </UButton>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div
          v-if="bookLastPage > 1"
          class="flex items-center gap-2"
        >
          <UButton
            icon="i-lucide-chevron-left"
            variant="soft"
            :disabled="bookPage <= 1"
            @click="bookPage -= 1"
          />
          <span class="text-sm text-muted">{{ bookPage }} / {{ bookLastPage }}</span>
          <UButton
            icon="i-lucide-chevron-right"
            variant="soft"
            :disabled="bookPage >= bookLastPage"
            @click="bookPage += 1"
          />
        </div>
      </div>

      <div
        v-else-if="tab === 'confirmation'"
        class="flex flex-col gap-3"
      >
        <template v-if="confirmLoading && confirmRows.length === 0">
          <USkeleton class="h-16 w-full" />
          <USkeleton class="h-16 w-full" />
        </template>
        <p
          v-else-if="confirmRows.length === 0"
          class="text-sm text-muted"
        >
          {{ t('inventory.reviewEmpty') }}
        </p>
        <article
          v-for="row in confirmShown"
          :key="`${row.kind}-${row.id}`"
          class="flex flex-wrap items-end justify-between gap-3 rounded-lg border border-default p-3"
        >
          <div>
            <p class="font-medium">
              {{ row.item_name }}
            </p>
            <p class="text-sm text-muted">
              {{ row.bravo_item_code }}
              · {{ row.kind === 'chemical' ? row.batch_no : row.serial_no }}
              · {{ statusLabel(row.status) }}
            </p>
          </div>
          <div class="flex flex-wrap items-end gap-2">
            <UButton
              v-if="canSubmit && session.status === 'in_progress' && row.status === 'counted'"
              size="sm"
              icon="i-lucide-send"
              :loading="confirmBusy === `${row.kind}-${row.id}`"
              :disabled="confirmBusy !== '' && confirmBusy !== `${row.kind}-${row.id}`"
              @click="transition(row, 'submit')"
            >
              {{ t('inventory.submitLine') }}
            </UButton>
            <UButton
              v-if="canApprove && row.status === 'pending_review' && !countedByMe(row)"
              size="sm"
              :loading="confirmBusy === `${row.kind}-${row.id}`"
              :disabled="confirmBusy !== '' && confirmBusy !== `${row.kind}-${row.id}`"
              @click="transition(row, 'approve')"
            >
              {{ t('inventory.approveLine') }}
            </UButton>
            <span
              v-else-if="canApprove && row.status === 'pending_review'"
              class="text-sm text-muted"
            >
              {{ t('inventory.reviewOwnLine') }}
            </span>
            <template v-if="canReject && row.status === 'pending_review'">
              <UFormField
                :label="t('inventory.rejectReason')"
                required
                :error="rejectErrors[`${row.kind}-${row.id}`]"
              >
                <UInput
                  v-model="rejectReason[`${row.kind}-${row.id}`]"
                  maxlength="1000"
                  @update:model-value="clearRejectError(`${row.kind}-${row.id}`)"
                />
              </UFormField>
              <UButton
                size="sm"
                color="neutral"
                variant="soft"
                :loading="confirmBusy === `${row.kind}-${row.id}`"
                :disabled="confirmBusy !== '' && confirmBusy !== `${row.kind}-${row.id}`"
                @click="transition(row, 'reject')"
              >
                {{ t('inventory.rejectLine') }}
              </UButton>
            </template>
          </div>
        </article>
        <div
          v-if="confirmRows.length > confirmShown.length"
          class="flex flex-wrap items-center gap-3"
        >
          <span class="text-sm text-muted">{{ t('inventory.showingCount', { shown: confirmShown.length, total: confirmRows.length }) }}</span>
          <UButton
            size="sm"
            color="neutral"
            variant="soft"
            @click="confirmVisible += INVENTORY_RENDER_STEP"
          >
            {{ t('inventory.showMore') }}
          </UButton>
        </div>
      </div>

      <div
        v-else-if="tab === 'members'"
        class="flex max-w-xl flex-col gap-3"
      >
        <p class="text-sm text-muted">
          {{ t('inventory.membersHint') }}
        </p>
        <UInput
          v-model="memberSearch"
          icon="i-lucide-search"
          :placeholder="t('inventory.search')"
        />
        <label
          v-for="user in filteredUsers"
          :key="user.id"
          class="flex items-center gap-2 text-sm"
        >
          <input
            type="checkbox"
            :checked="selectedMembers.includes(user.id)"
            :disabled="!canManageMembers || ['completed', 'cancelled'].includes(session.status)"
            @change="toggleMember(user.id)"
          >
          {{ user.label }}
        </label>
        <p
          v-if="membersError"
          class="text-sm text-error"
          role="alert"
        >
          {{ membersError }}
        </p>
        <UButton
          v-if="canManageMembers && !['completed', 'cancelled'].includes(session.status)"
          class="self-start"
          :loading="saving"
          @click="saveMembers"
        >
          {{ t('inventory.saveMembers') }}
        </UButton>
      </div>

      <ol
        v-else
        class="flex flex-col gap-2"
      >
        <li
          v-for="row in activity"
          :key="row.id"
          class="rounded-lg border border-default px-3 py-2 text-sm"
        >
          <span class="font-medium">{{ activityLabel(row.action, t) }}</span>
          <span class="text-muted"> · {{ row.user_name }} · {{ row.created_at }}</span>
        </li>
      </ol>
    </template>

    <UAlert
      v-else-if="loadFailed"
      color="error"
      variant="soft"
      icon="i-lucide-circle-alert"
      :title="t('inventory.loadFailed')"
      :description="loadFailed"
      :actions="[{ label: t('inventory.backToSessions'), to: '/pmsx/inventory/sessions', color: 'neutral', variant: 'soft' }]"
    />
    <div
      v-else
      class="flex flex-col gap-3"
    >
      <USkeleton class="h-28 w-full" />
      <USkeleton class="h-10 w-2/3" />
      <USkeleton class="h-80 w-full" />
    </div>
  </div>
</template>

<style scoped>
/* Ô đang được sửa trên lưới: nền nhẹ để biết ô nào nhập được; ô sai viền đỏ (rê chuột xem lỗi). */
.inv-line-grid :deep(.inv-cell-editable) {
  background-color: color-mix(in srgb, var(--ui-primary) 8%, transparent);
  box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--ui-primary) 35%, transparent);
  cursor: text;
}

.inv-line-grid :deep(.inv-cell-error) {
  background-color: color-mix(in srgb, var(--ui-error) 10%, transparent);
  box-shadow: inset 0 0 0 1px var(--ui-error);
}
</style>
