<script setup lang="ts">
import { useTranslation } from 'i18next-vue'
import { computed, onMounted, ref, watch } from 'vue'
import { getApiErrorDisplay } from '~/utils/response'
import { SELECT_EMPTY, fromSelectValue, toSelectValue } from '~/utils/selectEmpty'
import { INVENTORY_EXPIRY_CODES, STATUS_FILL, expiryMeta, lineStatusMeta, sessionStatusMeta } from '~/utils/inventoryStatus'
import type { StatusColor } from '~/utils/inventoryStatus'

definePageMeta({ layout: 'default', middleware: 'auth' })

interface ActiveSession {
  id: number
  code: string
  name: string
  status: string
  warehouse_name: string | null
  start_date: string | null
  end_date: string | null
  line_total: number
  recount_required: number
  count_percent: number
  approval_percent: number
  overdue: boolean
}

interface Summary {
  sessions: { total: number, in_progress: number, pending_review: number, completed: number, draft: number, cancelled: number, overdue: number }
  lines: { chemicals: number, equipment: number, pending: number, counted: number, pending_review: number, approved: number, recount_required: number, total: number }
  progress: { count_percent: number, approval_percent: number, no_data: boolean }
  expiry: Array<{ code: string, count: number }>
  proposed_actions: Array<{ id: number | null, name: string | null, count: number }>
  active_sessions: ActiveSession[]
  alerts: Array<{ code: string, count: number }>
  book_progress?: { entered: number, total: number, percent: number }
  filter_options: {
    warehouses: Array<{ id: number, code: string, name: string }>
    sessions: Array<{ id: number, code: string, name: string, warehouse_id: number }>
  }
  generated_at: string
}

const { t } = useTranslation()
const { $api } = useNuxtApp()
const auth = useAuth()

const canView = computed(() => auth.hasFunction('INVENTORY_DASHBOARD', 'VIEW'))
const canSessions = computed(() => auth.hasFunction('INVENTORY_SESSION', 'VIEW'))
const canCreate = computed(() => auth.hasFunction('INVENTORY_SESSION', 'CREATE'))
const canReports = computed(() => auth.hasFunction('INVENTORY_REPORT', 'VIEW'))

const summary = ref<Summary | null>(null)
const loading = ref(false)
const loadError = ref('')
const warehouseId = ref('')
const sessionId = ref('')
let requestSeq = 0

useHead(() => ({ title: t('inventory.dashboardTitle') }))

const filtered = computed(() => warehouseId.value !== '' || sessionId.value !== '')

const warehouseItems = computed(() => [
  { label: t('inventory.reportAll'), value: SELECT_EMPTY },
  ...(summary.value?.filter_options.warehouses ?? []).map(item => ({ label: item.name, value: String(item.id) }))
])

const sessionItems = computed(() => [
  { label: t('inventory.reportAll'), value: SELECT_EMPTY },
  ...(summary.value?.filter_options.sessions ?? [])
    .filter(item => warehouseId.value === '' || String(item.warehouse_id) === warehouseId.value)
    .map(item => ({ label: `${item.code} · ${item.name}`, value: String(item.id) }))
])

const updatedAt = computed(() => {
  if (!summary.value?.generated_at) return ''
  const date = new Date(summary.value.generated_at)
  return Number.isNaN(date.getTime()) ? '' : date.toLocaleString()
})

const primaryCards = computed(() => {
  const data = summary.value?.sessions
  if (!data) return []
  return [
    { key: 'total', label: t('inventory.dashboardSessions'), value: data.total, icon: 'i-lucide-clipboard-list', color: 'neutral' as StatusColor, status: '' },
    { key: 'in_progress', label: t('inventory.dashboardInProgress'), value: data.in_progress, icon: 'i-lucide-clipboard-pen', color: 'info' as StatusColor, status: 'in_progress' },
    { key: 'pending_review', label: t('inventory.dashboardPendingReview'), value: data.pending_review, icon: 'i-lucide-hourglass', color: 'warning' as StatusColor, status: 'pending_review' },
    { key: 'completed', label: t('inventory.dashboardCompleted'), value: data.completed, icon: 'i-lucide-circle-check', color: 'success' as StatusColor, status: 'completed' }
  ]
})

const ICON_TONE: Record<StatusColor, string> = {
  neutral: 'bg-elevated text-muted',
  info: 'bg-sky-500/10 text-sky-600 dark:text-sky-400',
  warning: 'bg-amber-500/10 text-amber-600 dark:text-amber-400',
  success: 'bg-primary/10 text-primary',
  error: 'bg-red-500/10 text-red-600 dark:text-red-400'
}

const lineStatuses = computed(() => {
  const lines = summary.value?.lines
  if (!lines) return []
  return (['pending', 'counted', 'pending_review', 'approved', 'recount_required'] as const).map((code) => {
    const meta = lineStatusMeta(code, t)
    const value = lines[code]
    return { code, label: meta.label, color: meta.color, value, percent: lines.total ? (value / lines.total) * 100 : 0 }
  })
})

const expiryRows = computed(() => {
  const counts = new Map((summary.value?.expiry ?? []).map(row => [row.code, row.count]))
  const rows = INVENTORY_EXPIRY_CODES.map((code) => {
    const meta = expiryMeta(code, t)
    return { code, label: meta.label, color: meta.color, value: counts.get(code) ?? 0 }
  })
  const max = Math.max(1, ...rows.map(row => row.value))
  return rows.map(row => ({ ...row, width: (row.value / max) * 100 }))
})
const expiryTotal = computed(() => expiryRows.value.reduce((sum, row) => sum + row.value, 0))

const proposedRows = computed(() => {
  const rows = [...(summary.value?.proposed_actions ?? [])]
    .map(row => ({ key: row.id === null ? 'none' : String(row.id), label: row.id === null ? t('inventory.proposedNone') : (row.name ?? `#${row.id}`), value: row.count, none: row.id === null }))
    .sort((a, b) => Number(a.none) - Number(b.none) || b.value - a.value)
  const max = Math.max(1, ...rows.map(row => row.value))
  return rows.map(row => ({ ...row, width: (row.value / max) * 100 }))
})

const alerts = computed(() => {
  const meta: Record<string, { label: string, icon: string, color: StatusColor, to?: string }> = {
    overdue_sessions: { label: t('inventory.alertOverdue'), icon: 'i-lucide-calendar-x', color: 'error' },
    pending_review_sessions: { label: t('inventory.alertPendingReview'), icon: 'i-lucide-hourglass', color: 'warning', to: '/pmsx/inventory/sessions?status=pending_review' },
    recount_lines: { label: t('inventory.alertRecount'), icon: 'i-lucide-rotate-ccw', color: 'error' },
    expired_chemicals: { label: t('inventory.alertExpired'), icon: 'i-lucide-flask-conical-off', color: 'error' },
    urgent_chemicals: { label: t('inventory.alertUrgent'), icon: 'i-lucide-triangle-alert', color: 'warning' }
  }
  return (summary.value?.alerts ?? [])
    .filter(row => row.count > 0 && meta[row.code])
    .map(row => ({ ...row, ...meta[row.code]! }))
})

function sessionLink(status: string) {
  if (!canSessions.value) return undefined
  return status ? `/pmsx/inventory/sessions?status=${status}` : '/pmsx/inventory/sessions'
}

function percentText(value: number) {
  return `${Number.isInteger(value) ? value : value.toFixed(1)}%`
}

async function load() {
  if (!canView.value) return
  const seq = ++requestSeq
  loading.value = true
  loadError.value = ''
  try {
    const params: Record<string, string> = {}
    if (warehouseId.value) params.warehouse_id = warehouseId.value
    if (sessionId.value) params.session_id = sessionId.value
    const response = await $api<{ data: Summary }>('/inventory/dashboard/summary', { params })
    if (seq !== requestSeq) return
    summary.value = response.data
  } catch (error) {
    if (seq !== requestSeq) return
    loadError.value = getApiErrorDisplay(error)
  } finally {
    if (seq === requestSeq) loading.value = false
  }
}

function resetFilters() {
  warehouseId.value = ''
  sessionId.value = ''
}

watch(warehouseId, (value) => {
  const chosen = summary.value?.filter_options.sessions.find(item => String(item.id) === sessionId.value)
  if (value && chosen && String(chosen.warehouse_id) !== value) sessionId.value = ''
})
watch([warehouseId, sessionId], () => {
  load()
})

onMounted(load)
</script>

<template>
  <div class="flex flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
      <div class="min-w-0">
        <h1 class="text-2xl font-semibold text-highlighted">
          {{ t('inventory.dashboardTitle') }}
        </h1>
        <p class="mt-1 text-sm text-muted">
          {{ t('inventory.dashboardDescription') }}
          <span
            v-if="updatedAt"
            class="whitespace-nowrap"
          > · {{ t('inventory.dashboardUpdatedAt') }} {{ updatedAt }}</span>
        </p>
      </div>
      <div
        v-if="canView"
        class="flex flex-wrap gap-2"
      >
        <UButton
          color="neutral"
          variant="soft"
          icon="i-lucide-refresh-cw"
          :loading="loading"
          @click="load"
        >
          {{ t('inventory.refresh') }}
        </UButton>
        <UButton
          v-if="canReports"
          color="neutral"
          variant="soft"
          icon="i-lucide-file-bar-chart"
          to="/pmsx/inventory/reports"
        >
          {{ t('nav.pmsxInventoryReports') }}
        </UButton>
        <UButton
          v-if="canSessions && canCreate"
          icon="i-lucide-plus"
          to="/pmsx/inventory/sessions?create=1"
        >
          {{ t('inventory.createSession') }}
        </UButton>
      </div>
    </header>

    <UAlert
      v-if="!canView"
      color="warning"
      variant="soft"
      icon="i-lucide-lock"
      :description="t('inventory.noPermission')"
    />

    <template v-else>
      <div class="flex flex-wrap items-end gap-3 rounded-lg border border-default bg-default p-3">
        <UFormField
          :label="t('inventory.reportWarehouse')"
          class="w-full sm:w-64"
        >
          <USelect
            :model-value="toSelectValue(warehouseId)"
            :items="warehouseItems"
            value-key="value"
            class="w-full"
            :disabled="!summary"
            @update:model-value="warehouseId = fromSelectValue($event)"
          />
        </UFormField>
        <UFormField
          :label="t('inventory.reportSession')"
          class="w-full sm:w-80"
        >
          <USelect
            :model-value="toSelectValue(sessionId)"
            :items="sessionItems"
            value-key="value"
            class="w-full"
            :disabled="!summary"
            @update:model-value="sessionId = fromSelectValue($event)"
          />
        </UFormField>
        <UButton
          v-if="filtered"
          color="neutral"
          variant="ghost"
          icon="i-lucide-rotate-ccw"
          @click="resetFilters"
        >
          {{ t('inventory.resetFilters') }}
        </UButton>
        <p class="ms-auto text-xs text-muted">
          {{ t('inventory.dashboardScopeNote') }}
        </p>
      </div>

      <UAlert
        v-if="loadError"
        color="error"
        variant="soft"
        icon="i-lucide-circle-alert"
        :title="t('inventory.loadFailed')"
        :description="loadError"
        :actions="[{ label: t('inventory.retry'), color: 'neutral', variant: 'soft', onClick: load }]"
      />

      <div
        v-if="!summary && loading"
        class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4"
      >
        <USkeleton
          v-for="n in 8"
          :key="n"
          class="h-28"
        />
      </div>

      <template v-if="summary">
        <div
          class="flex flex-col gap-5 transition-opacity"
          :class="loading ? 'opacity-60' : ''"
          :aria-busy="loading"
        >
          <!-- Primary KPI: sessions -->
          <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <component
              :is="sessionLink(card.status) ? 'NuxtLink' : 'div'"
              v-for="card in primaryCards"
              :key="card.key"
              :to="sessionLink(card.status)"
              class="group flex items-center gap-4 rounded-lg border border-default bg-default p-4 transition hover:border-primary/50 focus-visible:outline-2 focus-visible:outline-primary"
            >
              <span
                class="flex size-11 shrink-0 items-center justify-center rounded-lg"
                :class="ICON_TONE[card.color]"
              >
                <UIcon
                  :name="card.icon"
                  class="size-5"
                />
              </span>
              <span class="min-w-0 flex-1">
                <span class="block truncate text-sm text-muted">{{ card.label }}</span>
                <span class="block text-3xl font-semibold text-highlighted tabular-nums">{{ card.value }}</span>
              </span>
              <UIcon
                v-if="sessionLink(card.status)"
                name="i-lucide-arrow-up-right"
                class="size-4 text-dimmed opacity-0 transition group-hover:opacity-100"
              />
            </component>
          </section>
          <p
            v-if="summary.sessions.draft || summary.sessions.cancelled"
            class="-mt-2 text-xs text-muted"
          >
            {{ t('inventory.dashboardOtherSessions', { draft: summary.sessions.draft, cancelled: summary.sessions.cancelled }) }}
          </p>

          <!-- Alerts -->
          <section
            v-if="alerts.length"
            class="flex flex-wrap gap-2"
            :aria-label="t('inventory.alertsTitle')"
          >
            <component
              :is="row.to && canSessions ? 'NuxtLink' : 'div'"
              v-for="row in alerts"
              :key="row.code"
              :to="row.to && canSessions ? row.to : undefined"
              class="inline-flex items-center gap-2 rounded-md border px-3 py-2 text-sm"
              :class="row.color === 'error' ? 'border-red-500/30 bg-red-500/5 text-red-700 dark:text-red-300' : 'border-amber-500/30 bg-amber-500/5 text-amber-700 dark:text-amber-300'"
            >
              <UIcon
                :name="row.icon"
                class="size-4"
              />
              <span>{{ row.label }}</span>
              <span class="font-semibold tabular-nums">{{ row.count }}</span>
            </component>
          </section>

          <!-- Progress + line status -->
          <section class="grid gap-4 xl:grid-cols-3">
            <article class="flex flex-col gap-4 rounded-lg border border-default bg-default p-4">
              <h2 class="font-semibold text-highlighted">
                {{ t('inventory.dashboardProgressTitle') }}
              </h2>
              <p
                v-if="summary.progress.no_data"
                class="text-sm text-muted"
              >
                {{ t('inventory.noLineData') }}
              </p>
              <template v-else>
                <div
                  v-for="bar in [
                    { key: 'count', label: t('inventory.countProgress'), percent: summary.progress.count_percent, done: summary.lines.counted + summary.lines.pending_review + summary.lines.approved },
                    { key: 'approval', label: t('inventory.approvalProgress'), percent: summary.progress.approval_percent, done: summary.lines.approved }
                  ]"
                  :key="bar.key"
                >
                  <div class="mb-1 flex items-baseline justify-between gap-2">
                    <span class="text-sm text-default">{{ bar.label }}</span>
                    <span class="text-xl font-semibold text-highlighted tabular-nums">{{ percentText(bar.percent) }}</span>
                  </div>
                  <UProgress :model-value="bar.percent" />
                  <p class="mt-1 text-xs text-muted tabular-nums">
                    {{ t('inventory.dashboardDoneOf', { done: bar.done, total: summary.lines.total, left: summary.lines.total - bar.done }) }}
                  </p>
                </div>
                <div
                  v-if="summary.book_progress"
                  class="border-t border-default pt-3"
                >
                  <div class="mb-1 flex items-baseline justify-between gap-2">
                    <span class="text-sm text-default">{{ t('inventory.bookProgress') }}</span>
                    <span class="font-semibold text-highlighted tabular-nums">{{ percentText(summary.book_progress.percent) }}</span>
                  </div>
                  <UProgress
                    :model-value="summary.book_progress.percent"
                    color="neutral"
                    size="sm"
                  />
                  <p class="mt-1 text-xs text-muted tabular-nums">
                    {{ summary.book_progress.entered }} / {{ summary.book_progress.total }}
                  </p>
                </div>
              </template>
            </article>

            <article class="flex flex-col gap-4 rounded-lg border border-default bg-default p-4 xl:col-span-2">
              <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="font-semibold text-highlighted">
                  {{ t('inventory.dashboardLineStatusTitle') }}
                </h2>
                <p class="text-sm text-muted tabular-nums">
                  {{ t('inventory.dashboardLinesSplit', { total: summary.lines.total, chemicals: summary.lines.chemicals, equipment: summary.lines.equipment }) }}
                </p>
              </div>
              <p
                v-if="summary.progress.no_data"
                class="text-sm text-muted"
              >
                {{ t('inventory.noLineData') }}
              </p>
              <template v-else>
                <div
                  class="flex h-4 w-full overflow-hidden rounded-full bg-elevated"
                  role="img"
                  :aria-label="lineStatuses.map(row => `${row.label}: ${row.value}`).join(', ')"
                >
                  <div
                    v-for="row in lineStatuses.filter(item => item.value > 0)"
                    :key="row.code"
                    :class="STATUS_FILL[row.color]"
                    :style="{ width: `${row.percent}%` }"
                    :title="`${row.label}: ${row.value}`"
                  />
                </div>
                <ul class="grid gap-2 sm:grid-cols-2 lg:grid-cols-5">
                  <li
                    v-for="row in lineStatuses"
                    :key="row.code"
                    class="rounded-md border border-default px-3 py-2"
                  >
                    <span class="flex items-center gap-2 text-xs text-muted">
                      <span
                        class="size-2.5 rounded-full"
                        :class="STATUS_FILL[row.color]"
                      />{{ row.label }}
                    </span>
                    <span class="mt-1 block text-xl font-semibold text-highlighted tabular-nums">{{ row.value }}</span>
                    <span class="text-xs text-muted tabular-nums">{{ percentText(Math.round(row.percent * 10) / 10) }}</span>
                  </li>
                </ul>
              </template>
            </article>
          </section>

          <!-- Expiry + proposed actions -->
          <section class="grid gap-4 lg:grid-cols-2">
            <article class="flex flex-col gap-3 rounded-lg border border-default bg-default p-4">
              <div class="flex items-baseline justify-between gap-2">
                <h2 class="font-semibold text-highlighted">
                  {{ t('inventory.expiryTitle') }}
                </h2>
                <span class="text-xs text-muted">{{ t('inventory.expiryBasis') }}</span>
              </div>
              <p
                v-if="expiryTotal === 0"
                class="text-sm text-muted"
              >
                {{ t('inventory.noChemicalData') }}
              </p>
              <ul
                v-else
                class="flex flex-col gap-2"
              >
                <li
                  v-for="row in expiryRows"
                  :key="row.code"
                  class="grid grid-cols-[minmax(7rem,11rem)_1fr_3rem] items-center gap-3 text-sm"
                  :title="`${row.label}: ${row.value}`"
                >
                  <span class="truncate text-default">{{ row.label }}</span>
                  <span class="h-2.5 overflow-hidden rounded-full bg-elevated">
                    <span
                      class="block h-full rounded-full"
                      :class="STATUS_FILL[row.color]"
                      :style="{ width: `${row.width}%` }"
                    />
                  </span>
                  <span class="text-end font-medium tabular-nums">{{ row.value }}</span>
                </li>
              </ul>
            </article>

            <article class="flex flex-col gap-3 rounded-lg border border-default bg-default p-4">
              <h2 class="font-semibold text-highlighted">
                {{ t('inventory.proposedTitle') }}
              </h2>
              <p
                v-if="proposedRows.length === 0"
                class="text-sm text-muted"
              >
                {{ t('inventory.noLineData') }}
              </p>
              <ul
                v-else
                class="flex flex-col gap-2"
              >
                <li
                  v-for="row in proposedRows"
                  :key="row.key"
                  class="grid grid-cols-[minmax(7rem,14rem)_1fr_3rem] items-center gap-3 text-sm"
                  :title="`${row.label}: ${row.value}`"
                >
                  <span
                    class="truncate"
                    :class="row.none ? 'italic text-muted' : 'text-default'"
                  >{{ row.label }}</span>
                  <span class="h-2.5 overflow-hidden rounded-full bg-elevated">
                    <span
                      class="block h-full rounded-full"
                      :class="row.none ? STATUS_FILL.neutral : STATUS_FILL.success"
                      :style="{ width: `${row.width}%` }"
                    />
                  </span>
                  <span class="text-end font-medium tabular-nums">{{ row.value }}</span>
                </li>
              </ul>
            </article>
          </section>

          <!-- Active sessions -->
          <section class="flex flex-col gap-3 rounded-lg border border-default bg-default p-4">
            <div class="flex items-center justify-between gap-2">
              <h2 class="font-semibold text-highlighted">
                {{ t('inventory.activeSessions') }}
              </h2>
              <UButton
                v-if="canSessions"
                to="/pmsx/inventory/sessions"
                variant="link"
                trailing-icon="i-lucide-arrow-right"
                size="sm"
              >
                {{ t('inventory.viewAll') }}
              </UButton>
            </div>
            <div
              v-if="summary.active_sessions.length === 0"
              class="flex flex-col items-center gap-2 py-8 text-center"
            >
              <UIcon
                name="i-lucide-clipboard-list"
                class="size-8 text-dimmed"
              />
              <p class="text-sm text-muted">
                {{ t('inventory.noActiveSessions') }}
              </p>
              <UButton
                v-if="canSessions && canCreate"
                icon="i-lucide-plus"
                size="sm"
                to="/pmsx/inventory/sessions?create=1"
              >
                {{ t('inventory.createSession') }}
              </UButton>
            </div>
            <div
              v-else
              class="overflow-x-auto"
            >
              <table class="min-w-[56rem] w-full text-sm">
                <thead class="text-left text-xs text-muted">
                  <tr class="border-b border-default">
                    <th class="py-2 pe-3 font-medium">
                      {{ t('inventory.sessionCode') }}
                    </th>
                    <th class="py-2 pe-3 font-medium">
                      {{ t('inventory.reportWarehouse') }}
                    </th>
                    <th class="py-2 pe-3 font-medium">
                      {{ t('inventory.sessionPeriod') }}
                    </th>
                    <th class="py-2 pe-3 text-end font-medium">
                      {{ t('inventory.lineCount') }}
                    </th>
                    <th class="w-40 py-2 pe-3 font-medium">
                      {{ t('inventory.countProgress') }}
                    </th>
                    <th class="w-40 py-2 pe-3 font-medium">
                      {{ t('inventory.approvalProgress') }}
                    </th>
                    <th class="py-2 pe-3 font-medium">
                      {{ t('inventory.reportStatus') }}
                    </th>
                    <th class="py-2" />
                  </tr>
                </thead>
                <tbody>
                  <tr
                    v-for="row in summary.active_sessions"
                    :key="row.id"
                    class="border-b border-default last:border-0"
                  >
                    <td class="py-2.5 pe-3">
                      <span class="block font-mono text-xs text-muted">{{ row.code }}</span>
                      <span class="block max-w-64 truncate font-medium text-highlighted">{{ row.name }}</span>
                    </td>
                    <td class="py-2.5 pe-3">
                      {{ row.warehouse_name ?? '—' }}
                    </td>
                    <td class="py-2.5 pe-3 whitespace-nowrap tabular-nums">
                      {{ row.start_date }} – {{ row.end_date }}
                      <UBadge
                        v-if="row.overdue"
                        color="error"
                        variant="subtle"
                        size="sm"
                        class="ms-1"
                      >
                        {{ t('inventory.overdue') }}
                      </UBadge>
                    </td>
                    <td class="py-2.5 pe-3 text-end tabular-nums">
                      {{ row.line_total }}
                      <span
                        v-if="row.recount_required"
                        class="block text-xs text-red-600 dark:text-red-400"
                      >{{ t('inventory.lineRecount') }}: {{ row.recount_required }}</span>
                    </td>
                    <td class="py-2.5 pe-3">
                      <UProgress
                        :model-value="row.count_percent"
                        size="sm"
                      />
                      <span class="text-xs text-muted tabular-nums">{{ percentText(row.count_percent) }}</span>
                    </td>
                    <td class="py-2.5 pe-3">
                      <UProgress
                        :model-value="row.approval_percent"
                        size="sm"
                      />
                      <span class="text-xs text-muted tabular-nums">{{ percentText(row.approval_percent) }}</span>
                    </td>
                    <td class="py-2.5 pe-3">
                      <UBadge
                        :color="sessionStatusMeta(row.status, t).color"
                        variant="subtle"
                      >
                        {{ sessionStatusMeta(row.status, t).label }}
                      </UBadge>
                    </td>
                    <td class="py-2.5 text-end">
                      <UButton
                        v-if="canSessions"
                        :to="`/pmsx/inventory/sessions/${row.id}`"
                        size="sm"
                        variant="soft"
                        color="neutral"
                        icon="i-lucide-arrow-right"
                        :aria-label="t('inventory.openDetail')"
                      />
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </section>
        </div>
      </template>
    </template>
  </div>
</template>
