<script setup lang="ts">
import { SELECT_EMPTY, fromSelectValue, toSelectValue } from '~/utils/selectEmpty'
import { useTranslation } from 'i18next-vue'
import { computed, onMounted, reactive, ref } from 'vue'
import { getApiErrorDisplay } from '~/utils/response'
import { INVENTORY_EXPIRY_CODES, expiryMeta, lineStatusMeta } from '~/utils/inventoryStatus'

definePageMeta({ layout: 'default', middleware: 'auth' })

interface ReportRow {
  id: number
  item_type: 'chemical' | 'equipment'
  item_name: string
  bravo_item_code: string | null
  batch_no: string | null
  serial_no: string | null
  status: string
  counting_date: string | null
  expiry_date: string | null
  expiry_status: string | null
  proposed_action: string | null
  quantity: string | number | null
  unit: string | null
  session_id: number
  session_code: string
  warehouse_name: string | null
  book_quantity?: string | number | null
}

interface Option {
  id: number
  label: string
}

const PER_PAGE = 50

const { t } = useTranslation()
const { $api } = useNuxtApp()
const auth = useAuth()
const config = useRuntimeConfig()

const canView = computed(() => auth.hasFunction('INVENTORY_REPORT', 'VIEW'))
const canExport = computed(() => auth.hasFunction('INVENTORY_REPORT', 'EXPORT'))
const canOpenSession = computed(() => auth.hasFunction('INVENTORY_SESSION', 'VIEW'))

function emptyFilters() {
  return {
    warehouse_id: '',
    session_id: '',
    item_group: '',
    status: '',
    expiry: '',
    proposed_action_id: '',
    date_from: '',
    date_to: '',
    bravo: '',
    item_name: '',
    batch: '',
    serial: ''
  }
}

type FilterKey = keyof ReturnType<typeof emptyFilters>

const filters = reactive(emptyFilters())
/** Filters of the last search; export uses these so the file matches the table. */
const applied = ref(emptyFilters())
const warehouses = ref<Option[]>([])
const sessions = ref<Option[]>([])
const actions = ref<Option[]>([])
const rows = ref<ReportRow[]>([])
const page = ref(1)
const lastPage = ref(1)
const total = ref(0)
const loading = ref(false)
const loadError = ref('')
const searched = ref(false)

const showBook = computed(() => rows.value.some(row => Object.prototype.hasOwnProperty.call(row, 'book_quantity')))
const activeFilterCount = computed(() => Object.values(applied.value).filter(value => value !== '').length)

const selectFilters = computed(() => [
  {
    key: 'warehouse_id' as FilterKey,
    label: t('inventory.reportWarehouse'),
    items: warehouses.value.map(item => ({ label: item.label, value: String(item.id) }))
  },
  {
    key: 'session_id' as FilterKey,
    label: t('inventory.reportSession'),
    items: sessions.value.map(item => ({ label: item.label, value: String(item.id) }))
  },
  {
    key: 'item_group' as FilterKey,
    label: t('inventory.reportGroup'),
    items: [
      { label: t('inventory.groupChemical'), value: 'chemical' },
      { label: t('inventory.groupEquipment'), value: 'equipment' }
    ]
  },
  {
    key: 'status' as FilterKey,
    label: t('inventory.reportStatus'),
    items: ['pending', 'counted', 'pending_review', 'approved', 'recount_required']
      .map(code => ({ label: lineStatusMeta(code, t).label, value: code }))
  },
  {
    key: 'expiry' as FilterKey,
    label: t('inventory.reportExpiry'),
    items: INVENTORY_EXPIRY_CODES.map(code => ({ label: expiryMeta(code, t).label, value: code }))
  },
  {
    key: 'proposed_action_id' as FilterKey,
    label: t('inventory.reportProposed'),
    items: actions.value.map(item => ({ label: item.label, value: String(item.id) }))
  }
])

const textFilters = computed(() => [
  { key: 'bravo' as FilterKey, label: t('inventory.reportBravo') },
  { key: 'item_name' as FilterKey, label: t('inventory.reportName') },
  { key: 'batch' as FilterKey, label: t('inventory.reportBatch') },
  { key: 'serial' as FilterKey, label: t('inventory.reportSerial') }
])

const exportHref = computed(() => {
  const params = new URLSearchParams()
  for (const [key, value] of Object.entries(applied.value)) {
    if (value !== '') params.set(key, value)
  }
  const query = params.toString()
  return `${config.public.apiBase}/inventory/reports/export${query ? `?${query}` : ''}`
})

const rangeText = computed(() => {
  if (total.value === 0) return ''
  const from = (page.value - 1) * PER_PAGE + 1
  const to = Math.min(total.value, page.value * PER_PAGE)
  return t('inventory.reportRange', { from, to, total: total.value })
})

useHead(() => ({ title: t('nav.pmsxInventoryReports') }))

function formatQuantity(value: string | number | null | undefined) {
  if (value === null || value === undefined || value === '') return '—'
  const number = Number(value)
  if (!Number.isFinite(number)) return String(value)
  return number.toLocaleString(undefined, { maximumFractionDigits: 6 })
}

async function loadRows() {
  loading.value = true
  loadError.value = ''
  try {
    const params: Record<string, string | number> = { page: page.value, per_page: PER_PAGE }
    for (const [key, value] of Object.entries(applied.value)) {
      if (value !== '') params[key] = value
    }
    const response = await $api<{ data: { items: ReportRow[], pagination: { last_page: number, total: number } } }>('/inventory/reports', { params })
    rows.value = response.data.items ?? []
    lastPage.value = response.data.pagination?.last_page ?? 1
    total.value = response.data.pagination?.total ?? rows.value.length
    searched.value = true
  } catch (error) {
    rows.value = []
    total.value = 0
    loadError.value = getApiErrorDisplay(error)
  } finally {
    loading.value = false
  }
}

function search() {
  applied.value = { ...filters }
  page.value = 1
  loadRows()
}

function resetFilters() {
  Object.assign(filters, emptyFilters())
  search()
}

function goTo(next: number) {
  page.value = Math.min(Math.max(1, next), lastPage.value)
  loadRows()
}

onMounted(async () => {
  if (!canView.value) return
  const [warehouseResponse, sessionResponse, actionResponse] = await Promise.all([
    $api<{ data: { items: Array<{ id: number, code: string, name: string }> } }>('/inventory/warehouses', { params: { per_page: 200 } }).catch(() => null),
    canOpenSession.value
      ? $api<{ data: { items: Array<{ id: number, code: string, name: string }> } }>('/inventory/sessions', { params: { per_page: 200 } }).catch(() => null)
      : Promise.resolve(null),
    $api<{ data: { items: Array<{ id: number, name: string }> } }>('/inventory/lookups/PROPOSED_ACTION', { params: { per_page: 200 } }).catch(() => null)
  ])
  warehouses.value = (warehouseResponse?.data.items ?? []).map(item => ({ id: item.id, label: `${item.code} — ${item.name}` }))
  sessions.value = (sessionResponse?.data.items ?? []).map(item => ({ id: item.id, label: `${item.code} — ${item.name}` }))
  actions.value = (actionResponse?.data.items ?? []).map(item => ({ id: item.id, label: item.name }))
  await loadRows()
})
</script>

<template>
  <div class="flex flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 class="text-2xl font-semibold text-highlighted">
          {{ t('nav.pmsxInventoryReports') }}
        </h1>
        <p class="mt-1 text-sm text-muted">
          {{ t('inventory.reportDescription') }}
        </p>
      </div>
      <UButton
        v-if="canView && canExport"
        icon="i-lucide-download"
        :to="exportHref"
        external
        :disabled="loading || total === 0"
      >
        {{ t('inventory.reportExport') }}
      </UButton>
    </header>

    <UAlert
      v-if="!canView"
      color="warning"
      variant="soft"
      icon="i-lucide-lock"
      :description="t('inventory.noPermission')"
    />

    <template v-else>
      <form
        class="flex flex-col gap-4 rounded-lg border border-default bg-default p-4"
        @submit.prevent="search"
      >
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-6">
          <UFormField
            v-for="field in selectFilters"
            :key="field.key"
            :label="field.label"
          >
            <USelect
              :model-value="toSelectValue(filters[field.key])"
              :items="[{ label: t('inventory.reportAll'), value: SELECT_EMPTY }, ...field.items]"
              value-key="value"
              class="w-full"
              @update:model-value="filters[field.key] = fromSelectValue($event)"
            />
          </UFormField>
          <UFormField
            v-for="field in textFilters"
            :key="field.key"
            :label="field.label"
          >
            <UInput
              v-model="filters[field.key]"
              class="w-full"
              icon="i-lucide-search"
            />
          </UFormField>
          <UFormField :label="t('inventory.reportFrom')">
            <UInput
              v-model="filters.date_from"
              type="date"
              class="w-full"
            />
          </UFormField>
          <UFormField :label="t('inventory.reportTo')">
            <UInput
              v-model="filters.date_to"
              type="date"
              class="w-full"
            />
          </UFormField>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-default pt-3">
          <p class="text-xs text-muted">
            {{ t('inventory.reportScopeNote') }}
          </p>
          <div class="flex gap-2">
            <UButton
              type="button"
              color="neutral"
              variant="ghost"
              icon="i-lucide-rotate-ccw"
              @click="resetFilters"
            >
              {{ t('inventory.resetFilters') }}
            </UButton>
            <UButton
              type="submit"
              icon="i-lucide-search"
              :loading="loading"
            >
              {{ t('inventory.reportSearch') }}
            </UButton>
          </div>
        </div>
      </form>

      <section class="flex flex-col gap-3 rounded-lg border border-default bg-default p-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <h2 class="font-semibold text-highlighted">
            {{ t('inventory.reportResults') }}
            <span
              v-if="searched && !loadError"
              class="ms-1 text-sm font-normal text-muted tabular-nums"
            >({{ total }})</span>
          </h2>
          <span
            v-if="activeFilterCount"
            class="text-xs text-muted"
          >{{ t('inventory.reportActiveFilters', { count: activeFilterCount }) }}</span>
        </div>

        <UAlert
          v-if="loadError"
          color="error"
          variant="soft"
          icon="i-lucide-circle-alert"
          :title="t('inventory.loadFailed')"
          :description="loadError"
          :actions="[{ label: t('inventory.retry'), color: 'neutral', variant: 'soft', onClick: loadRows }]"
        />
        <div
          v-else-if="loading && rows.length === 0"
          class="flex flex-col gap-2"
        >
          <USkeleton
            v-for="n in 6"
            :key="n"
            class="h-9 w-full"
          />
        </div>
        <div
          v-else-if="rows.length === 0"
          class="flex flex-col items-center gap-2 py-10 text-center"
        >
          <UIcon
            name="i-lucide-search-x"
            class="size-8 text-dimmed"
          />
          <p class="text-sm text-muted">
            {{ t('inventory.reportEmpty') }}
          </p>
        </div>
        <div
          v-else
          class="overflow-x-auto rounded-md border border-default transition-opacity"
          :class="loading ? 'opacity-60' : ''"
        >
          <table class="w-full min-w-[72rem] text-sm">
            <thead class="bg-elevated/60 text-left text-xs text-muted">
              <tr>
                <th class="px-3 py-2 font-medium">
                  {{ t('inventory.reportWarehouse') }} / {{ t('inventory.reportSession') }}
                </th>
                <th class="px-3 py-2 font-medium">
                  {{ t('inventory.reportGroup') }}
                </th>
                <th class="px-3 py-2 font-medium">
                  {{ t('inventory.reportName') }}
                </th>
                <th class="px-3 py-2 font-medium">
                  {{ t('inventory.reportStatus') }}
                </th>
                <th class="px-3 py-2 font-medium">
                  {{ t('inventory.colCountingDate') }}
                </th>
                <th class="px-3 py-2 font-medium">
                  {{ t('inventory.reportExpiry') }}
                </th>
                <th class="px-3 py-2 font-medium">
                  {{ t('inventory.reportProposed') }}
                </th>
                <th class="px-3 py-2 text-end font-medium">
                  {{ t('inventory.actualResult') }}
                </th>
                <th
                  v-if="showBook"
                  class="px-3 py-2 text-end font-medium"
                >
                  {{ t('inventory.colBookQuantity') }}
                </th>
                <th
                  v-if="canOpenSession"
                  class="px-3 py-2"
                />
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="row in rows"
                :key="`${row.item_type}-${row.id}`"
                class="border-t border-default align-top hover:bg-elevated/40"
              >
                <td class="px-3 py-2">
                  <span class="block">{{ row.warehouse_name ?? '—' }}</span>
                  <span class="block font-mono text-xs text-muted">{{ row.session_code }}</span>
                </td>
                <td class="px-3 py-2 whitespace-nowrap">
                  {{ row.item_type === 'equipment' ? t('inventory.groupEquipment') : t('inventory.groupChemical') }}
                </td>
                <td class="max-w-80 px-3 py-2">
                  <span
                    class="block truncate font-medium text-highlighted"
                    :title="row.item_name"
                  >{{ row.item_name }}</span>
                  <span class="block text-xs text-muted">
                    {{ row.bravo_item_code || '—' }}
                    <template v-if="row.batch_no || row.serial_no"> · {{ row.item_type === 'equipment' ? 'S/N' : 'Lot' }} {{ row.batch_no || row.serial_no }}</template>
                  </span>
                </td>
                <td class="px-3 py-2">
                  <UBadge
                    :color="lineStatusMeta(row.status, t).color"
                    variant="subtle"
                  >
                    {{ lineStatusMeta(row.status, t).label }}
                  </UBadge>
                </td>
                <td class="px-3 py-2 whitespace-nowrap tabular-nums">
                  {{ row.counting_date ?? '—' }}
                </td>
                <td class="px-3 py-2 whitespace-nowrap">
                  <template v-if="row.item_type === 'chemical'">
                    <span class="block tabular-nums">{{ row.expiry_date ?? '—' }}</span>
                    <UBadge
                      v-if="row.expiry_status"
                      :color="expiryMeta(row.expiry_status, t).color"
                      variant="subtle"
                      size="sm"
                    >
                      {{ expiryMeta(row.expiry_status, t).label }}
                    </UBadge>
                  </template>
                  <span
                    v-else
                    class="text-muted"
                  >—</span>
                </td>
                <td class="px-3 py-2">
                  {{ row.proposed_action ?? '—' }}
                </td>
                <td class="px-3 py-2 text-end whitespace-nowrap tabular-nums">
                  {{ formatQuantity(row.quantity) }}
                  <span class="text-xs text-muted">{{ row.unit ?? '' }}</span>
                </td>
                <td
                  v-if="showBook"
                  class="px-3 py-2 text-end tabular-nums"
                >
                  {{ formatQuantity(row.book_quantity) }}
                </td>
                <td
                  v-if="canOpenSession"
                  class="px-3 py-2 text-end"
                >
                  <UButton
                    :to="`/pmsx/inventory/sessions/${row.session_id}`"
                    size="xs"
                    color="neutral"
                    variant="ghost"
                    icon="i-lucide-arrow-up-right"
                    :aria-label="t('inventory.openDetail')"
                  />
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <div
          v-if="rows.length && !loadError"
          class="flex flex-wrap items-center justify-between gap-2"
        >
          <span class="text-xs text-muted tabular-nums">{{ rangeText }}</span>
          <div
            v-if="lastPage > 1"
            class="flex items-center gap-2"
          >
            <UButton
              icon="i-lucide-chevron-left"
              color="neutral"
              variant="soft"
              size="sm"
              :disabled="page <= 1 || loading"
              :aria-label="t('inventory.previousPage')"
              @click="goTo(page - 1)"
            />
            <span class="text-sm text-muted tabular-nums">{{ page }} / {{ lastPage }}</span>
            <UButton
              icon="i-lucide-chevron-right"
              color="neutral"
              variant="soft"
              size="sm"
              :disabled="page >= lastPage || loading"
              :aria-label="t('inventory.nextPage')"
              @click="goTo(page + 1)"
            />
          </div>
        </div>
      </section>
    </template>
  </div>
</template>
