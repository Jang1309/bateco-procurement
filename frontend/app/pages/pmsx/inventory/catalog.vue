<script setup lang="ts">
import type { ColDef, IGetRowsParams } from 'ag-grid-community'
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
import { getApiErrorDisplay, getApiFieldErrors, getApiMessage } from '~/utils/response'
import { hasErrors, requiredMessage, serverFieldErrors } from '~/utils/inventoryValidation'

definePageMeta({ layout: 'default', middleware: 'auth' })

type CatalogTab = 'warehouses' | 'lookups'

interface WarehouseRow {
  id: number
  code: string
  name: string
  address: string | null
  is_active: boolean
}

interface LookupRow {
  id: number
  lookup_type_id: number
  code: string
  name_vi: string
  name_en: string | null
  sort_order: number
  is_active: boolean
}

interface LookupTypeRow {
  id: number
  code: string
  name: string
}

const { t } = useTranslation()
const { $api } = useNuxtApp()
const auth = useAuth()
const toast = useToast()

useHead(() => ({ title: t('inventory.catalogTitle') }))

const canView = computed(() => auth.hasModule('INVENTORY_CATALOG'))
const canCreate = computed(() => auth.hasFunction('INVENTORY_CATALOG', 'CREATE'))
const canUpdate = computed(() => auth.hasFunction('INVENTORY_CATALOG', 'UPDATE'))
const canDelete = computed(() => auth.hasFunction('INVENTORY_CATALOG', 'DELETE'))

const tab = ref<CatalogTab>('warehouses')
const lookupType = ref('')
const lookupTypes = ref<LookupTypeRow[]>([])
const loading = ref(false)
const saving = ref(false)
const editingId = ref<number | null>(null)
const fieldErrors = ref<Record<string, string>>({})

const form = reactive({
  code: '',
  name: '',
  address: '',
  name_vi: '',
  name_en: '',
  sort_order: 0,
  is_active: true
})

/** Footer (nút Lưu) chỉ hiện khi người dùng đã nhập/sửa so với lúc mở form, giống các modal khác. */
const formSnapshot = ref('')
const formDirty = computed(() => JSON.stringify(form) !== formSnapshot.value)
function markFormClean() {
  formSnapshot.value = JSON.stringify(form)
}

const lookupTypeOptions = computed(() => lookupTypes.value.map(item => ({
  label: item.name,
  value: item.code
})))

function resetForm() {
  fieldErrors.value = {}
  editingId.value = null
  form.code = ''
  form.name = ''
  form.address = ''
  form.name_vi = ''
  form.name_en = ''
  form.sort_order = 0
  form.is_active = true
  markFormClean()
}

function applyRow(data: unknown) {
  fieldErrors.value = {}
  if (tab.value === 'warehouses') {
    const row = data as WarehouseRow
    editingId.value = row.id
    form.code = row.code ?? ''
    form.name = row.name ?? ''
    form.address = row.address ?? ''
    form.is_active = Boolean(row.is_active)
    markFormClean()
    return
  }
  const row = data as LookupRow
  editingId.value = row.id
  form.code = row.code ?? ''
  form.name_vi = row.name_vi ?? ''
  form.name_en = row.name_en ?? ''
  form.sort_order = Number(row.sort_order ?? 0)
  form.is_active = Boolean(row.is_active)
  markFormClean()
}

const { refreshForm, formKey } = useAgGridForm({
  reset: resetForm,
  onEditLoad: applyRow,
  formModalFooterVisible: formDirty
})

/**
 * The status column shows "Đang dùng"/"Ngừng dùng", so the typed text is
 * matched against those labels here and sent as '1'/'0'.
 */
function activeValuesFor(model: { type?: string, filter?: unknown }) {
  const needle = String(model.filter ?? '').trim().toLocaleLowerCase()
  const values = ([['1', t('inventory.active')], ['0', t('inventory.inactive')]] as const)
    .filter(([, label]) => {
      const text = label.toLocaleLowerCase()
      return model.type === 'equals' ? text === needle : text.includes(needle)
    })
    .map(([value]) => value)
  return values.length ? values : ['__none__']
}

function buildPayload(payload: GridRequestPayload, request: IGetRowsParams): GridRequestPayload {
  const filterModel = { ...(request.filterModel ?? {}) } as Record<string, { type?: string, filter?: unknown }>
  if (filterModel.is_active) {
    filterModel.is_active = { filterType: 'set', values: activeValuesFor(filterModel.is_active) } as never
  }
  return {
    ...payload,
    include_inactive: true,
    filters: Object.keys(filterModel).length > 0 ? filterModel : undefined
  }
}

function createDatasource() {
  return createServerSideDatasource<WarehouseRow | LookupRow>(
    50,
    buildPayload,
    async (payload) => {
      if (tab.value === 'lookups' && !lookupType.value) {
        return { data: { items: [], pagination: { total: 0 } } }
      }
      loading.value = true
      const path = tab.value === 'warehouses'
        ? '/inventory/warehouses'
        : `/inventory/lookups/${encodeURIComponent(lookupType.value)}`
      return $api<GridListResponse<WarehouseRow | LookupRow>>(path, { params: payload })
    },
    () => {
      loading.value = false
    },
    (error) => {
      loading.value = false
      listGrid.loadError.value = getApiErrorDisplay(error)
    }
  )
}

const listGrid = useAgGridInfiniteList({
  createDatasource,
  reloadDeps: [tab, lookupType],
  loadErrorTitle: ''
})

/** Only the conditions the API understands; one condition per column. */
const TEXT_FILTER = { filter: 'agTextColumnFilter', filterParams: { filterOptions: ['contains', 'equals'], maxNumConditions: 1, debounceMs: 400 } }
const NUMBER_FILTER = { filter: 'agNumberColumnFilter', filterParams: { filterOptions: ['equals', 'lessThan', 'greaterThan', 'inRange'], maxNumConditions: 1, debounceMs: 400 } }

const columnDefs = computed<ColDef[]>(() => {
  const active: ColDef = {
    field: 'is_active',
    headerName: t('inventory.colActive'),
    ...TEXT_FILTER,
    valueFormatter: ({ value }) => value ? t('inventory.active') : t('inventory.inactive')
  }
  if (tab.value === 'warehouses') {
    return [
      { field: 'code', headerName: t('inventory.colCode'), ...TEXT_FILTER },
      { field: 'name', headerName: t('inventory.colName'), flex: 1, ...TEXT_FILTER },
      { field: 'address', headerName: t('inventory.colAddress'), flex: 1, sortable: false, ...TEXT_FILTER },
      active
    ]
  }
  return [
    { field: 'code', headerName: t('inventory.colCode'), ...TEXT_FILTER },
    { field: 'name_vi', headerName: t('inventory.colNameVi'), flex: 1, ...TEXT_FILTER },
    { field: 'name_en', headerName: t('inventory.colNameEn'), flex: 1, ...TEXT_FILTER },
    { field: 'sort_order', headerName: t('inventory.colSort'), ...NUMBER_FILTER },
    active
  ]
})

const gridActions = computed<AgGridActionsConfig>(() => ({
  edit: {
    hide: !canUpdate.value,
    fetch: async (id) => {
      const path = tab.value === 'warehouses'
        ? `/inventory/warehouses/${id}`
        : `/inventory/lookup-values/${id}`
      return $api(path)
    }
  },
  delete: {
    hide: !canDelete.value,
    message: t('inventory.deleteQuestion'),
    remove: async (id) => {
      const path = tab.value === 'warehouses'
        ? `/inventory/warehouses/${id}`
        : `/inventory/lookup-values/${id}`
      return $api(path, { method: 'DELETE' })
    }
  }
}))

const gridCreate = computed<AgGridCreateConfig>(() => ({
  hide: !canCreate.value || (tab.value === 'lookups' && !lookupType.value),
  onPrepare: resetForm
}))

async function loadLookupTypes() {
  if (!canView.value) return
  const response = await $api<{ data: LookupTypeRow[] }>('/inventory/lookup-types')
  lookupTypes.value = response.data ?? []
  if (!lookupType.value && lookupTypes.value[0]) {
    lookupType.value = lookupTypes.value[0].code
  }
}

function setTab(next: CatalogTab) {
  tab.value = next
  refreshForm()
}

/** Báo cùng lúc mọi trường thiếu hoặc sai, kèm tên trường, trước khi gửi lên server (cùng quy tắc với backend). */
function validateForm() {
  const errors: Record<string, string> = {}
  const code = form.code.trim()
  if (!code) {
    errors.code = requiredMessage(t, t('inventory.fieldCode'))
  } else if (tab.value === 'warehouses' && code.length > 50) {
    errors.code = t('inventory.validationTooLong', { field: t('inventory.fieldCode'), max: 50 })
  } else if (tab.value === 'lookups' && !/^[a-z0-9_]+$/.test(code.toLowerCase())) {
    errors.code = t('inventory.validationLookupCode')
  }
  if (tab.value === 'warehouses') {
    if (!form.name.trim()) errors.name = requiredMessage(t, t('inventory.fieldName'))
  } else {
    if (!lookupType.value) errors.lookup_type_code = requiredMessage(t, t('inventory.lookupGroup'))
    if (!form.name_vi.trim()) errors.name_vi = requiredMessage(t, t('inventory.fieldNameVi'))
    const order = Number(form.sort_order)
    if (!Number.isInteger(order) || order < 0 || order > 100000) {
      errors.sort_order = t('inventory.validationSortOrder', { field: t('inventory.fieldSort') })
    }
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
    const isCreate = editingId.value == null
    if (tab.value === 'warehouses') {
      const body = {
        code: form.code.trim(),
        name: form.name.trim(),
        address: form.address.trim() || null,
        is_active: form.is_active
      }
      const response = isCreate
        ? await $api('/inventory/warehouses', { method: 'POST', body })
        : await $api(`/inventory/warehouses/${editingId.value}`, { method: 'PUT', body })
      toast.add({ title: getApiMessage(response), color: 'success', icon: 'i-lucide-check' })
    } else {
      const body = {
        lookup_type_code: lookupType.value,
        code: form.code.trim().toLowerCase(),
        name_vi: form.name_vi.trim(),
        name_en: form.name_en.trim() || null,
        sort_order: Number(form.sort_order) || 0,
        is_active: form.is_active
      }
      const response = isCreate
        ? await $api('/inventory/lookup-values', { method: 'POST', body })
        : await $api(`/inventory/lookup-values/${editingId.value}`, { method: 'PUT', body: {
            code: body.code,
            name_vi: body.name_vi,
            name_en: body.name_en,
            sort_order: body.sort_order,
            is_active: body.is_active
          } })
      toast.add({ title: getApiMessage(response), color: 'success', icon: 'i-lucide-check' })
    }
    listGrid.reload()
    if (isCreate) refreshForm()
    else markFormClean()
  } catch (error) {
    if (getApiFieldErrors(error).length) {
      fieldErrors.value = serverFieldErrors(error)
    } else {
      toast.add({ title: getApiErrorDisplay(error), color: 'error', icon: 'i-lucide-circle-alert' })
    }
  } finally {
    saving.value = false
  }
}

onMounted(() => {
  loadLookupTypes().catch((error) => {
    toast.add({ title: getApiErrorDisplay(error), color: 'error', icon: 'i-lucide-circle-alert' })
  })
})
</script>

<template>
  <div class="flex flex-col gap-4">
    <div>
      <h1 class="text-2xl font-semibold text-highlighted">
        {{ t('inventory.catalogTitle') }}
      </h1>
      <p class="mt-1 text-sm text-muted">
        {{ t('inventory.catalogDescription') }}
      </p>
    </div>

    <UAlert
      v-if="!canView"
      color="warning"
      variant="soft"
      icon="i-lucide-shield-off"
      :description="t('inventory.noPermission')"
    />

    <template v-else>
      <div
        class="flex gap-2 border-b border-default"
        role="tablist"
      >
        <button
          type="button"
          role="tab"
          class="border-b-2 px-3 py-2 text-sm"
          :class="tab === 'warehouses' ? 'border-primary text-primary' : 'border-transparent text-muted'"
          :aria-selected="tab === 'warehouses'"
          @click="setTab('warehouses')"
        >
          {{ t('inventory.tabWarehouses') }}
        </button>
        <button
          type="button"
          role="tab"
          class="border-b-2 px-3 py-2 text-sm"
          :class="tab === 'lookups' ? 'border-primary text-primary' : 'border-transparent text-muted'"
          :aria-selected="tab === 'lookups'"
          @click="setTab('lookups')"
        >
          {{ t('inventory.tabLookups') }}
        </button>
      </div>

      <UFormField
        v-if="tab === 'lookups'"
        :label="t('inventory.lookupGroup')"
        class="max-w-sm"
      >
        <USelect
          v-model="lookupType"
          :items="lookupTypeOptions"
          value-key="value"
          class="w-full"
        />
      </UFormField>

      <CommonAgGrid
        :key="tab"
        :loading="loading"
        :pagination="true"
        :filters="true"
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
            <p class="text-xs text-muted sm:col-span-2">
              {{ t('inventory.requiredHint') }}
            </p>
            <UAlert
              v-if="fieldErrors.lookup_type_code"
              class="sm:col-span-2"
              color="error"
              variant="soft"
              icon="i-lucide-circle-alert"
              :description="fieldErrors.lookup_type_code"
            />
            <UFormField
              :label="t('inventory.fieldCode')"
              :error="fieldErrors.code"
              :help="tab === 'lookups' ? t('inventory.lookupCodeHelp') : undefined"
              required
            >
              <UInput
                v-model="form.code"
                :maxlength="tab === 'warehouses' ? 50 : 100"
                class="w-full"
                @update:model-value="clearFieldError('code')"
              />
            </UFormField>
            <UFormField
              v-if="tab === 'warehouses'"
              :label="t('inventory.fieldName')"
              :error="fieldErrors.name"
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
              v-if="tab === 'warehouses'"
              :label="t('inventory.fieldAddress')"
              :error="fieldErrors.address"
              class="sm:col-span-2"
            >
              <UTextarea
                v-model="form.address"
                maxlength="500"
                class="w-full"
                @update:model-value="clearFieldError('address')"
              />
            </UFormField>
            <UFormField
              v-if="tab === 'lookups'"
              :label="t('inventory.fieldNameVi')"
              :error="fieldErrors.name_vi"
              required
            >
              <UInput
                v-model="form.name_vi"
                maxlength="255"
                class="w-full"
                @update:model-value="clearFieldError('name_vi')"
              />
            </UFormField>
            <UFormField
              v-if="tab === 'lookups'"
              :label="t('inventory.fieldNameEn')"
              :error="fieldErrors.name_en"
            >
              <UInput
                v-model="form.name_en"
                maxlength="255"
                class="w-full"
                @update:model-value="clearFieldError('name_en')"
              />
            </UFormField>
            <UFormField
              v-if="tab === 'lookups'"
              :label="t('inventory.fieldSort')"
              :error="fieldErrors.sort_order"
            >
              <UInput
                v-model.number="form.sort_order"
                type="number"
                min="0"
                max="100000"
                class="w-full"
                @update:model-value="clearFieldError('sort_order')"
              />
            </UFormField>
            <UFormField :label="t('inventory.fieldActive')">
              <USwitch v-model="form.is_active" />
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
