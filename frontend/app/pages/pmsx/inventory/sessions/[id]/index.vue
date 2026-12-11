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
const members = ref<MemberRow[]>([])
const selectedMembers = ref<number[]>([])
const userOptions = ref<Array<{ id: number, label: string }>>([])
const memberSearch = ref('')
const activity = ref<ActivityRow[]>([])
const cancelReason = ref('')
const showCancel = ref(false)
const loadFailed = ref('')
const sessionMeta = computed(() => sessionStatusMeta(session.value?.status ?? '', t))
const sessionUnlocked = computed(() => !!session.value && !['completed', 'cancelled'].includes(session.value.status))
const canOpenImport = computed(() => (canImport.value || canImportBook.value) && sessionUnlocked.value)

function openImport() {
  tab.value = 'import'
}

async function onImportDone() {
  listGrid.reload()
  await loadSession().catch(notifyError)
}

useHead(() => ({ title: session.value?.code ?? t('inventory.sessionDetail') }))

const sessionOpen = computed(() => session.value?.status === 'draft' || session.value?.status === 'in_progress')
const lineKind = computed<'chemical' | 'equipment'>(() => tab.value === 'equipment' ? 'equipment' : 'chemical')
const formFields = computed(() => lineKind.value === 'equipment' ? equipmentFormFields() : chemicalFormFields())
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
  return lineKind.value === 'equipment'
    ? equipmentColumns(t, canViewBook.value, warehouseName)
    : chemicalColumns(t, canViewBook.value, warehouseName)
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
  edit: {
    hide: !canAdd.value && !canUpdate.value,
    show: (row) => {
      const line = row as LineRow
      return sessionOpen.value && line.status === 'pending'
    },
    fetch: async id => $api(`/inventory/${lineKind.value === 'equipment' ? 'equipment' : 'chemicals'}/${id}`)
  },
  delete: {
    hide: !canDeleteLine.value,
    show: (row) => {
      const line = row as LineRow
      return sessionOpen.value && line.status === 'pending'
    },
    message: t('inventory.deleteLineQuestion'),
    remove: async id => $api(`/inventory/${lineKind.value === 'equipment' ? 'equipment' : 'chemicals'}/${id}`, { method: 'DELETE' })
  },
  onDeleted: () => loadSession(),
  extraActions: canCount.value
    ? [{
        key: 'count',
        icon: 'i-lucide-clipboard-check',
        tooltip: t('inventory.countAction'),
        show: (row) => {
          const line = row as LineRow
          return session.value?.status === 'in_progress' && ['pending', 'counted', 'recount_required'].includes(line.status)
        },
        onClick: (row) => {
          const line = row as LineRow
          return navigateTo(`/pmsx/inventory/sessions/${sessionId.value}/count?kind=${lineKind.value}&line=${line.id}`)
        }
      }]
    : []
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

async function submitLine() {
  saving.value = true
  fieldErrors.value = {}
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
    const list = getApiFieldErrors(error)
    if (list.length) {
      const next: Record<string, string> = {}
      for (const item of list) next[item.name] = item.message
      fieldErrors.value = next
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
    showCancel.value = false
    cancelReason.value = ''
    await loadSession()
  } catch (error) {
    notifyError(error)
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

async function saveBook(row: BookRow) {
  const key = `${row.kind}-${row.id}`
  const raw = (bookDraft[key] ?? '').trim()
  saving.value = true
  try {
    const response = await $api(`/inventory/${row.kind === 'equipment' ? 'equipment' : 'chemicals'}/${row.id}/book-quantity`, {
      method: 'PATCH',
      body: { book_quantity: raw === '' ? null : raw, version: row.version }
    })
    toast.add({ title: getApiMessage(response), color: 'success', icon: 'i-lucide-check' })
    await loadBook()
  } catch (error) {
    notifyError(error)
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

function countedByMe(row: LineRow) {
  const me = Number(auth.user.value?.id ?? 0)
  return me > 0 && Number(row.counted_by_user_id ?? 0) === me
}

async function transition(row: LineRow & { kind: 'chemical' | 'equipment' }, action: 'submit' | 'approve' | 'reject') {
  const path = row.kind === 'equipment' ? 'equipment' : 'chemicals'
  const key = `${row.kind}-${row.id}`
  confirmBusy.value = key
  let fresh: LineRow | null = null
  try {
    const response = await $api<{ message: string, data: LineRow }>(`/inventory/${path}/${row.id}/${action === 'reject' ? 'request-recount' : action}`, {
      method: 'POST',
      body: action === 'reject'
        ? { version: row.version, reject_reason: rejectReason[key] ?? '' }
        : { version: row.version }
    })
    fresh = response.data
    toast.add({ title: getApiMessage(response), color: 'success', icon: 'i-lucide-check' })
  } catch (error) {
    notifyError(error)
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
  saving.value = true
  try {
    const response = await $api(`/inventory/sessions/${sessionId.value}/members`, {
      method: 'PUT',
      body: { user_ids: [...new Set(selectedMembers.value)] }
    })
    toast.add({ title: getApiMessage(response), color: 'success', icon: 'i-lucide-check' })
    await loadMembers()
  } catch (error) {
    notifyError(error)
  } finally {
    saving.value = false
  }
}

function toggleMember(id: number) {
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

onMounted(async () => {
  if (!canView.value) return
  try {
    await Promise.all([loadSession(), loadLookups()])
    resetForm()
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
            v-if="canOpenImport"
            icon="i-lucide-file-spreadsheet"
            variant="soft"
            @click="openImport"
          >
            {{ t('inventory.importExcel') }}
          </UButton>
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
            :to="`/pmsx/inventory/sessions/${session.id}/review`"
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
            @click="showCancel = !showCancel"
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
          <UButton
            v-if="canCount && session.status === 'in_progress'"
            icon="i-lucide-clipboard-check"
            :to="`/pmsx/inventory/sessions/${session.id}/count`"
          >
            {{ t('inventory.openCount') }}
          </UButton>
        </div>
      </div>

      <div
        v-if="showCancel"
        class="flex flex-wrap items-end gap-3"
      >
        <UFormField
          :label="t('inventory.cancelReason')"
          class="min-w-72 flex-1"
        >
          <UTextarea
            v-model="cancelReason"
            maxlength="4000"
          />
        </UFormField>
        <UButton
          color="error"
          :loading="saving"
          @click="runSessionAction('cancel')"
        >
          {{ t('inventory.cancelSession') }}
        </UButton>
      </div>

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

      <div
        v-if="tab === 'chemicals' || tab === 'equipment'"
        class="flex flex-col gap-3"
      >
        <UButton
          class="lg:hidden"
          icon="i-lucide-clipboard-check"
          variant="soft"
          :to="`/pmsx/inventory/sessions/${session.id}/count?kind=${lineKind}`"
        >
          {{ t('inventory.openCount') }}
        </UButton>
        <div class="hidden lg:block">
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
          >
            <template #form-modal-group>
              <div
                :key="formKey"
                class="grid gap-4 sm:grid-cols-2"
              >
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
                    :inputmode="field.type === 'decimal' || field.type === 'year' ? 'decimal' : 'text'"
                  />
                  <UInput
                    v-else-if="field.type === 'date'"
                    v-model="form[field.key]"
                    type="date"
                  />
                  <USelect
                    v-else-if="field.type === 'lookup'"
                    :model-value="toSelectValue(form[field.key])"
                    :items="lookupItems(field)"
                    value-key="value"
                    class="w-full"
                    @update:model-value="form[field.key] = fromSelectValue($event)"
                  />
                  <UTextarea
                    v-else
                    v-model="form[field.key]"
                    maxlength="4000"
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
                  <UInput
                    v-model="bookDraft[`${row.kind}-${row.id}`]"
                    inputmode="decimal"
                    :disabled="!canUpdateBook || ['completed', 'cancelled'].includes(session.status)"
                  />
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
              <UInput
                v-model="rejectReason[`${row.kind}-${row.id}`]"
                :placeholder="t('inventory.rejectReason')"
              />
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
