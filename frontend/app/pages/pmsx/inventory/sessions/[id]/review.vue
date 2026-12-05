<script setup lang="ts">
import { useTranslation } from 'i18next-vue'
import { computed, onMounted, reactive, ref } from 'vue'
import { stripBookFields } from '~/utils/inventoryLines'
import { getApiErrorDisplay, getApiMessage } from '~/utils/response'

definePageMeta({ layout: 'default', middleware: 'auth' })

interface Photo {
  id: number
  original_name: string
}

interface ReviewLine {
  id: number
  kind: 'chemical' | 'equipment'
  status: string
  version: number
  item_name: string
  bravo_item_code?: string | null
  batch_no?: string | null
  serial_no?: string | null
  counted_by_user_id?: number | null
  counted_at?: string | null
  full_package_quantity?: string | number | null
  partial_package_quantity?: string | number | null
  partial_net_weight?: string | number | null
  total_quantity?: string | number | null
  total_net_weight?: string | number | null
  actual_quantity?: string | number | null
  packaging_status_name?: string | null
  label_status_name?: string | null
  appearance_status_name?: string | null
  usage_status_name?: string | null
  completeness_status_name?: string | null
  attachments?: Photo[]
}

interface RecountLog {
  subject_type: string
  subject_id: number
  user_name: string | null
  created_at: string | null
  new_values: { reject_reason?: string } | null
}

const { t } = useTranslation()
const { $api } = useNuxtApp()
const auth = useAuth()
const toast = useToast()
const route = useRoute()
const config = useRuntimeConfig()

const sessionId = computed(() => Number(route.params.id))
const canView = computed(() => auth.hasFunction('INVENTORY_SESSION', 'VIEW'))
const canApprove = computed(() => auth.hasFunction('INVENTORY_SESSION', 'APPROVE'))
const canReject = computed(() => auth.hasFunction('INVENTORY_SESSION', 'REJECT'))
const canViewBook = computed(() => auth.hasFunction('INVENTORY_SESSION', 'VIEW_BOOK_QUANTITY') && !auth.hasFunction('INVENTORY_SESSION', 'COUNT'))
const lines = ref<ReviewLine[]>([])
const names = ref<Record<number, string>>({})
const logs = ref<RecountLog[]>([])
const reasons = reactive<Record<string, string>>({})
const saving = ref(false)

const chemicals = computed(() => lines.value.filter(line => line.kind === 'chemical'))
const equipment = computed(() => lines.value.filter(line => line.kind === 'equipment'))

useHead(() => ({ title: t('inventory.reviewTitle') }))

function notifyError(error: unknown) {
  toast.add({ title: getApiErrorDisplay(error), color: 'error', icon: 'i-lucide-circle-alert' })
}

function conditions(line: ReviewLine) {
  return [
    line.packaging_status_name,
    line.label_status_name,
    line.appearance_status_name,
    line.usage_status_name,
    line.completeness_status_name
  ].filter((value): value is string => Boolean(value))
}

function history(line: ReviewLine) {
  return logs.value.filter(log => log.subject_id === line.id && log.subject_type === line.kind)
}

async function loadKind(kind: 'chemicals' | 'equipment') {
  const rows: ReviewLine[] = []
  let page = 1
  let last = 1
  do {
    const response = await $api<{ data: { items?: ReviewLine[], pagination?: { last_page?: number } } }>(`/inventory/sessions/${sessionId.value}/${kind}`, {
      params: { page, per_page: 100, status: 'pending_review' }
    })
    for (const row of response.data.items ?? []) {
      if (!canViewBook.value) stripBookFields(row)
      rows.push({ ...row, kind: kind === 'equipment' ? 'equipment' : 'chemical' })
    }
    last = response.data.pagination?.last_page ?? 1
    page += 1
  } while (page <= last && page <= 20)
  return rows
}

async function load() {
  const [chemicalRows, equipmentRows, memberResponse, logResponse] = await Promise.all([
    loadKind('chemicals'),
    loadKind('equipment'),
    $api<{ data: Array<{ user_id: number, name: string }> }>(`/inventory/sessions/${sessionId.value}/members`),
    $api<{ data: { items: RecountLog[] } }>(`/inventory/sessions/${sessionId.value}/activity-logs`, {
      params: { q: 'item_recount_requested', per_page: 200 }
    })
  ])
  lines.value = [...chemicalRows, ...equipmentRows]
  names.value = Object.fromEntries((memberResponse.data ?? []).map(member => [member.user_id, member.name]))
  logs.value = logResponse.data.items ?? []
}

async function act(line: ReviewLine, action: 'approve' | 'request-recount') {
  const key = `${line.kind}-${line.id}`
  saving.value = true
  try {
    const path = line.kind === 'equipment' ? 'equipment' : 'chemicals'
    const response = await $api(`/inventory/${path}/${line.id}/${action}`, {
      method: 'POST',
      body: action === 'request-recount'
        ? { version: line.version, reject_reason: reasons[key] ?? '' }
        : { version: line.version }
    })
    toast.add({ title: getApiMessage(response), color: 'success', icon: 'i-lucide-check' })
    reasons[key] = ''
    await load()
  } catch (error) {
    notifyError(error)
  } finally {
    saving.value = false
  }
}

onMounted(async () => {
  if (!canView.value) return
  try {
    await load()
  } catch (error) {
    notifyError(error)
  }
})
</script>

<template>
  <div class="flex flex-col gap-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h1 class="text-2xl font-semibold text-highlighted">
        {{ t('inventory.reviewTitle') }}
      </h1>
      <UButton
        color="neutral"
        variant="soft"
        :to="`/pmsx/inventory/sessions/${sessionId}`"
      >
        {{ t('inventory.openSession') }}
      </UButton>
    </div>
    <UAlert
      v-if="!canView"
      color="warning"
      variant="soft"
      icon="i-lucide-lock"
      :description="t('inventory.noPermission')"
    />
    <p
      v-else-if="lines.length === 0"
      class="text-sm text-muted"
    >
      {{ t('inventory.reviewEmpty') }}
    </p>
    <template v-else>
      <section
        v-for="group in [
          { title: t('inventory.reviewChemicals'), rows: chemicals },
          { title: t('inventory.reviewEquipment'), rows: equipment }
        ]"
        :key="group.title"
        class="flex flex-col gap-3"
      >
        <h2 class="font-medium">
          {{ group.title }}
        </h2>
        <article
          v-for="line in group.rows"
          :key="`${line.kind}-${line.id}`"
          class="flex flex-col gap-3 rounded-lg border border-default p-4"
        >
          <div>
            <p class="font-medium">
              {{ line.item_name }}
            </p>
            <p class="text-sm text-muted">
              {{ line.bravo_item_code }} · {{ line.kind === 'chemical' ? line.batch_no : line.serial_no }}
            </p>
          </div>
          <p class="text-sm">
            <span class="text-muted">{{ t('inventory.actualResult') }}: </span>
            <template v-if="line.kind === 'chemical'">
              {{ line.full_package_quantity ?? '—' }} / {{ line.partial_package_quantity ?? '—' }} / {{ line.partial_net_weight ?? '—' }}
              · {{ line.total_quantity ?? '—' }} / {{ line.total_net_weight ?? '—' }}
            </template>
            <template v-else>
              {{ line.actual_quantity ?? '—' }}
            </template>
          </p>
          <p class="text-sm">
            <span class="text-muted">{{ t('inventory.condition') }}: </span>
            {{ conditions(line).join(' · ') || '—' }}
          </p>
          <p class="text-sm">
            <span class="text-muted">{{ t('inventory.countedBy') }}: </span>
            {{ line.counted_by_user_id ? (names[line.counted_by_user_id] ?? line.counted_by_user_id) : '—' }}
            <span class="text-muted"> · {{ t('inventory.countedAt') }}: {{ line.counted_at ?? '—' }}</span>
          </p>
          <div
            v-if="line.attachments?.length"
            class="flex flex-wrap gap-2"
          >
            <a
              v-for="photo in line.attachments"
              :key="photo.id"
              class="text-sm text-primary"
              :href="`${config.public.apiBase}/inventory/attachments/${photo.id}/download`"
              target="_blank"
              rel="noopener"
            >
              {{ photo.original_name }}
            </a>
          </div>
          <div>
            <p class="mb-1 text-sm text-muted">
              {{ t('inventory.recountHistory') }}
            </p>
            <p
              v-if="history(line).length === 0"
              class="text-sm"
            >
              {{ t('inventory.noRecount') }}
            </p>
            <ul
              v-else
              class="flex flex-col gap-1 text-sm"
            >
              <li
                v-for="(log, index) in history(line)"
                :key="`${line.id}-${index}`"
              >
                {{ log.created_at }} · {{ log.user_name }} · {{ log.new_values?.reject_reason }}
              </li>
            </ul>
          </div>
          <div
            v-if="canApprove || canReject"
            class="flex flex-wrap items-end gap-2"
          >
            <UButton
              v-if="canApprove"
              size="sm"
              :loading="saving"
              @click="act(line, 'approve')"
            >
              {{ t('inventory.approveLine') }}
            </UButton>
            <template v-if="canReject">
              <UInput
                v-model="reasons[`${line.kind}-${line.id}`]"
                :placeholder="t('inventory.rejectReason')"
              />
              <UButton
                size="sm"
                color="neutral"
                variant="soft"
                :loading="saving"
                @click="act(line, 'request-recount')"
              >
                {{ t('inventory.rejectLine') }}
              </UButton>
            </template>
          </div>
        </article>
      </section>
    </template>
  </div>
</template>
