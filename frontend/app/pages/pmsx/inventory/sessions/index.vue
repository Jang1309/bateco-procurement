<script setup lang="ts">
import type { ColDef, GridReadyEvent, IGetRowsParams } from 'ag-grid-community'
import { useTranslation } from 'i18next-vue'
import { computed, onMounted, reactive, ref } from 'vue'
import {
  type AgGridActionsConfig,
  type AgGridCreateConfig,
  createServerSideDatasource,
  type GridListResponse,
  type GridRequestPayload,
  useAgGridForm,
  useAgGridInfiniteList
} from '~/composables/useAgGrid'
import { getApiErrorDisplay, getApiFieldErrors, getApiMessage, getApiStatus } from '~/utils/response'
import { hasErrors, requiredMessage, serverFieldErrors } from '~/utils/inventoryValidation'

definePageMeta({ layout: 'default', middleware: 'auth' })

interface SessionRow {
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
  progress: { total: number, approved: number, percent: number }
}

interface WarehouseOption {
  id: number
  code: string
  name: string
  is_active: boolean
}

const { t } = useTranslation()
const { $api } = useNuxtApp()
const auth = useAuth()
const toast = useToast()
const router = useRouter()
const route = useRoute()
const gridRef = ref<{ openFormModal: (mode: 'create' | 'edit', row?: unknown) => void } | null>(null)

useHead(() => ({ title: t('inventory.sessionsTitle') }))

const canView = computed(() => auth.hasFunction('INVENTORY_SESSION', 'VIEW'))
const canCreate = computed(() => auth.hasFunction('INVENTORY_SESSION', 'CREATE'))
const canUpdate = computed(() => auth.hasFunction('INVENTORY_SESSION', 'UPDATE'))
const canDelete = computed(() => auth.hasFunction('INVENTORY_SESSION', 'DELETE'))

const SESSION_STATUSES = ['draft', 'in_progress', 'pending_review', 'completed', 'cancelled']
/** Dashboard KPI links open this page with ?status=; it becomes the status column filter. */
const initialStatus = typeof route.query.status === 'string' && SESSION_STATUSES.includes(route.query.status) ? route.query.status : ''
const warehouses = ref<WarehouseOption[]>([])
const loading = ref(false)
const saving = ref(false)
const editingId = ref<number | null>(null)
const fieldErrors = ref<Record<string, string>>({})
const form = reactive({
  name: '',
  warehouse_id: null as number | null,
  start_date: '',
  end_date: '',
  description: ''
})

/** Footer (nút Lưu) chỉ hiện khi người dùng đã nhập/sửa so với lúc mở form, giống các modal khác. */
const formSnapshot = ref('')
const formDirty = computed(() => JSON.stringify(form) !== formSnapshot.value)
function markFormClean() {
  formSnapshot.value = JSON.stringify(form)
}

const activeWarehouseOptions = computed(() => warehouses.value
  .filter(item => item.is_active)
  .map(item => ({ label: `${item.code} — ${item.name}`, value: item.id })))

function statusLabel(value: string) {
  const labels: Record<string, string> = {
    draft: t('inventory.statusDraft'),
    in_progress: t('inventory.statusInProgress'),
    pending_review: t('inventory.statusPendingReview'),
    completed: t('inventory.statusCompleted'),
    cancelled: t('inventory.statusCancelled')
  }
  return labels[value] ?? value
}

function progressLabel(row: SessionRow) {
  const progress = row.progress
  if (!progress) return ''
  return `${progress.approved}/${progress.total} (${progress.percent}%)`
}

function resetForm() {
  fieldErrors.value = {}
  editingId.value = null
  form.name = ''
  form.warehouse_id = null
  form.start_date = ''
  form.end_date = ''
  form.description = ''
  markFormClean()
}

function applyRow(data: unknown) {
  const row = data as SessionRow
  fieldErrors.value = {}
  editingId.value = row.id
  form.name = row.name ?? ''
  form.warehouse_id = row.warehouse?.id ?? null
  form.start_date = row.start_date ?? ''
  form.end_date = row.end_date ?? ''
  form.description = row.description ?? ''
  markFormClean()
}

const { refreshForm, formKey } = useAgGridForm({
  reset: resetForm,
  onEditLoad: applyRow,
  formModalFooterVisible: formDirty
})

function notifyError(error: unknown) {
  const message = getApiStatus(error) === 409
    ? t('inventory.versionConflict')
    : getApiErrorDisplay(error)
  toast.add({ title: message, color: 'error', icon: 'i-lucide-circle-alert' })
}

/**
 * The status column shows translated labels, so the text the user typed is
 * matched against the labels here and sent to the API as status codes.
 */
function statusCodesFor(model: { type?: string, filter?: unknown }) {
  const needle = String(model.filter ?? '').trim().toLocaleLowerCase()
  const codes = SESSION_STATUSES.filter((code) => {
    const label = statusLabel(code).toLocaleLowerCase()
    return model.type === 'equals'
      ? label === needle || code === needle
      : label.includes(needle) || code.includes(needle)
  })
  return codes.length ? codes : ['__none__']
}

function buildPayload(payload: GridRequestPayload, request: IGetRowsParams): GridRequestPayload {
  const filterModel = { ...(request.filterModel ?? {}) } as Record<string, { type?: string, filter?: unknown }>
  if (filterModel.status) {
    filterModel.status = { filterType: 'set', values: statusCodesFor(filterModel.status) } as never
  }
  return {
    ...payload,
    filters: Object.keys(filterModel).length > 0 ? filterModel : undefined
  }
}

function onGridReady(event: GridReadyEvent) {
  if (!initialStatus) return
  event.api.setFilterModel({ status: { filterType: 'text', type: 'equals', filter: statusLabel(initialStatus) } })
  router.replace({ query: { ...route.query, status: undefined } })
}

function createDatasource() {
  return createServerSideDatasource<SessionRow>(
    50,
    buildPayload,
    async (payload) => {
      loading.value = true
      return $api<GridListResponse<SessionRow>>('/inventory/sessions', { params: payload })
    },
    () => {
      loading.value = false
    },
    (error) => {
      loading.value = false
      listGrid.loadError.value = getApiStatus(error) === 409
        ? t('inventory.versionConflict')
        : getApiErrorDisplay(error)
    }
  )
}

const listGrid = useAgGridInfiniteList({
  createDatasource,
  loadErrorTitle: ''
})

/** Only the conditions the API understands; one condition per column. */
const TEXT_FILTER = { filter: 'agTextColumnFilter', filterParams: { filterOptions: ['contains', 'equals'], maxNumConditions: 1, debounceMs: 400 } }
const DATE_FILTER = { filter: 'agDateColumnFilter', filterParams: { filterOptions: ['equals', 'lessThan', 'greaterThan', 'inRange'], maxNumConditions: 1, inRangeInclusive: true } }
/** Computed on the server per page; the API can neither filter nor sort them. */
const NO_FILTER = { filter: false, sortable: false }

const columnDefs = computed<ColDef[]>(() => [
  { field: 'code', headerName: t('inventory.colSessionCode'), pinned: 'left', minWidth: 180, ...TEXT_FILTER },
  { field: 'name', headerName: t('inventory.colSessionName'), flex: 1, minWidth: 180, ...TEXT_FILTER },
  {
    colId: 'warehouse',
    headerName: t('inventory.colWarehouse'),
    minWidth: 160,
    sortable: false,
    ...TEXT_FILTER,
    valueGetter: ({ data }) => (data as SessionRow | undefined)?.warehouse?.name ?? ''
  },
  { field: 'start_date', headerName: t('inventory.colStart'), minWidth: 130, ...DATE_FILTER },
  { field: 'end_date', headerName: t('inventory.colEnd'), minWidth: 130, ...DATE_FILTER },
  {
    field: 'status',
    headerName: t('inventory.colStatus'),
    minWidth: 140,
    ...TEXT_FILTER,
    valueFormatter: ({ value }) => statusLabel(String(value ?? ''))
  },
  { field: 'line_count', headerName: t('inventory.colLineCount'), minWidth: 120, ...NO_FILTER },
  {
    colId: 'progress',
    headerName: t('inventory.colProgress'),
    minWidth: 140,
    ...NO_FILTER,
    valueGetter: ({ data }) => data ? progressLabel(data as SessionRow) : ''
  },
  {
    colId: 'creator',
    headerName: t('inventory.colCreator'),
    minWidth: 140,
    sortable: false,
    ...TEXT_FILTER,
    valueGetter: ({ data }) => (data as SessionRow | undefined)?.created_by?.name ?? ''
  }
])

const gridActions = computed<AgGridActionsConfig>(() => ({
  edit: {
    hide: !canUpdate.value,
    show: (row) => {
      return (row as SessionRow).status === 'draft'
    },
    fetch: async id => $api(`/inventory/sessions/${id}`)
  },
  delete: {
    hide: !canDelete.value,
    show: (row) => {
      const line = row as SessionRow
      return line.status === 'draft' && line.line_count === 0
    },
    message: t('inventory.deleteSessionQuestion'),
    remove: async id => $api(`/inventory/sessions/${id}`, { method: 'DELETE' })
  },
  extraActions: [{
    key: 'open',
    icon: 'i-lucide-arrow-right',
    tooltip: t('inventory.openSession'),
    onClick: (row) => {
      return router.push(`/pmsx/inventory/sessions/${(row as SessionRow).id}`)
    }
  }]
}))

const gridCreate = computed<AgGridCreateConfig>(() => ({
  hide: !canCreate.value,
  onPrepare: resetForm
}))

async function loadWarehouses() {
  const response = await $api<GridListResponse<WarehouseOption>>('/inventory/warehouses', {
    params: { page: 1, per_page: 200, include_inactive: true }
  })
  warehouses.value = response.data.items ?? []
}

/** Báo cùng lúc mọi trường thiếu hoặc sai, kèm tên trường, trước khi gửi lên server. */
function validateForm() {
  const errors: Record<string, string> = {}
  if (!form.name.trim()) errors.name = requiredMessage(t, t('inventory.fieldSessionName'))
  if (form.warehouse_id == null) errors.warehouse_id = requiredMessage(t, t('inventory.colWarehouse'))
  if (!form.start_date) errors.start_date = requiredMessage(t, t('inventory.fieldStart'))
  if (!form.end_date) errors.end_date = requiredMessage(t, t('inventory.fieldEnd'))
  if (form.start_date && form.end_date && form.end_date < form.start_date) {
    errors.end_date = t('inventory.validationEndDateOrder')
  }
  return errors
}

function clearFieldError(key: string) {
  if (!fieldErrors.value[key]) return
  const next = { ...fieldErrors.value }
  Reflect.deleteProperty(next, key)
  fieldErrors.value = next
}

async function submitForm() {
  fieldErrors.value = validateForm()
  if (hasErrors(fieldErrors.value)) return
  saving.value = true
  try {
    const body = {
      name: form.name.trim(),
      warehouse_id: form.warehouse_id,
      start_date: form.start_date,
      end_date: form.end_date,
      description: form.description.trim() || null
    }
    const response = editingId.value == null
      ? await $api('/inventory/sessions', { method: 'POST', body })
      : await $api(`/inventory/sessions/${editingId.value}`, { method: 'PUT', body })
    toast.add({ title: getApiMessage(response), color: 'success', icon: 'i-lucide-check' })
    listGrid.reload()
    if (editingId.value == null) refreshForm()
    else markFormClean()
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

onMounted(() => {
  if (!canView.value) return
  if (route.query.create === '1' && canCreate.value) {
    resetForm()
    gridRef.value?.openFormModal('create')
    router.replace({ query: { ...route.query, create: undefined } })
  }
  loadWarehouses().catch(notifyError)
})
</script>

<template>
  <div class="flex flex-col gap-4">
    <div>
      <h1 class="text-2xl font-semibold text-highlighted">
        {{ t('inventory.sessionsTitle') }}
      </h1>
      <p class="mt-1 text-sm text-muted">
        {{ t('inventory.sessionsDescription') }}
      </p>
    </div>

    <UAlert
      v-if="!canView"
      color="warning"
      variant="soft"
      icon="i-lucide-shield-off"
      :description="t('inventory.noSessionPermission')"
    />

    <template v-else>
      <CommonAgGrid
        ref="gridRef"
        :loading="loading"
        :pagination="true"
        :filters="true"
        :sortable="true"
        :actions="gridActions"
        :create="gridCreate"
        :refresh="true"
        :column-defs="columnDefs"
        @grid-ready="onGridReady"
      >
        <template #form-modal-group>
          <div
            :key="formKey"
            class="grid gap-4 sm:grid-cols-2"
          >
            <p class="text-xs text-muted sm:col-span-2">
              {{ t('inventory.requiredHint') }}
            </p>
            <UFormField
              :label="t('inventory.fieldSessionName')"
              :error="fieldErrors.name"
              class="sm:col-span-2"
              required
            >
              <UInput
                v-model="form.name"
                maxlength="255"
                class="w-full"
                @update:model-value="clearFieldError('name')"
              />
            </UFormField>
            <UFormField
              :label="t('inventory.colWarehouse')"
              :error="fieldErrors.warehouse_id"
              required
            >
              <USelect
                :model-value="form.warehouse_id ?? undefined"
                :items="activeWarehouseOptions"
                value-key="value"
                class="w-full"
                @update:model-value="form.warehouse_id = typeof $event === 'number' ? $event : null; clearFieldError('warehouse_id')"
              />
            </UFormField>
            <UFormField
              :label="t('inventory.fieldStart')"
              :error="fieldErrors.start_date"
              required
            >
              <UInput
                v-model="form.start_date"
                type="date"
                class="w-full"
                @update:model-value="clearFieldError('start_date')"
              />
            </UFormField>
            <UFormField
              :label="t('inventory.fieldEnd')"
              :error="fieldErrors.end_date"
              required
            >
              <UInput
                v-model="form.end_date"
                type="date"
                class="w-full"
                @update:model-value="clearFieldError('end_date')"
              />
            </UFormField>
            <UFormField
              :label="t('inventory.fieldDescription')"
              :error="fieldErrors.description"
              class="sm:col-span-2"
            >
              <UTextarea
                v-model="form.description"
                maxlength="4000"
                class="w-full"
                @update:model-value="clearFieldError('description')"
              />
            </UFormField>
          </div>
        </template>
        <template #form-modal-group-footer>
          <UButton
            :loading="saving"
            icon="i-lucide-save"
            @click="submitForm"
          >
            {{ t('common.save') }}
          </UButton>
        </template>
      </CommonAgGrid>
    </template>
  </div>
</template>
