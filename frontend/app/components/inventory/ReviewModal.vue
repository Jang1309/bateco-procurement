<script setup lang="ts">
import { useTranslation } from 'i18next-vue'
import { computed, reactive, ref, watch } from 'vue'
import { stripBookFields } from '~/utils/inventoryLines'
import { lineStatusMeta } from '~/utils/inventoryStatus'
import { fetchAllPages, INVENTORY_RENDER_STEP } from '~/utils/inventoryPaging'
import { getApiErrorDisplay, getApiFieldErrors, getApiMessage, getApiStatus } from '~/utils/response'
import { requiredMessage } from '~/utils/inventoryValidation'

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

interface SessionState {
  id: number
  status: string
  progress?: { total: number, approved: number, by_status?: Record<string, number> }
}

/**
 * Màn xác nhận dạng modal, mở từ trang chi tiết đợt.
 * Liệt kê dòng chờ xác nhận, và dòng đã đếm khi có quyền gửi. Tải khi mở; thao tác từng dòng chỉ cập nhật dòng đó.
 */
const open = defineModel<boolean>('open', { required: true })
const props = defineProps<{ sessionId: number }>()
const emit = defineEmits<{
  /** Có thay đổi (duyệt, đếm lại, gửi): trang cha tải lại lưới và tiến độ khi đóng. */
  changed: []
}>()

const { t } = useTranslation()
const { $api } = useNuxtApp()
const auth = useAuth()
const toast = useToast()

const currentUserId = computed(() => Number(auth.user.value?.id ?? 0))
const canSubmit = computed(() => auth.hasFunction('INVENTORY_SESSION', 'SUBMIT'))
const canApprove = computed(() => auth.hasFunction('INVENTORY_SESSION', 'APPROVE'))
const canReject = computed(() => auth.hasFunction('INVENTORY_SESSION', 'REJECT'))
const canViewBook = computed(() => auth.hasFunction('INVENTORY_SESSION', 'VIEW_BOOK_QUANTITY') && !auth.hasFunction('INVENTORY_SESSION', 'COUNT'))
const session = ref<SessionState | null>(null)
const lines = ref<ReviewLine[]>([])
const names = ref<Record<number, string>>({})
const logs = ref<RecountLog[]>([])
const reasons = reactive<Record<string, string>>({})
/** Lỗi lý do đếm lại theo dòng: bắt buộc nhập trước khi gửi. */
const reasonErrors = reactive<Record<string, string>>({})
const loading = ref(false)
const loadError = ref('')
/** Khóa của thao tác đang chạy ('session' hoặc `${kind}-${id}`): chỉ nút đó quay, các nút khác bị khóa. */
const busyKey = ref('')
const dirty = ref(false)

const visible = ref(INVENTORY_RENDER_STEP)
const shownLines = computed(() => lines.value.slice(0, visible.value))
const groups = computed(() => [
  { title: t('inventory.reviewChemicals'), rows: shownLines.value.filter(line => line.kind === 'chemical') },
  { title: t('inventory.reviewEquipment'), rows: shownLines.value.filter(line => line.kind === 'equipment') }
])
const sessionInProgress = computed(() => session.value?.status === 'in_progress')
const reviewOpen = computed(() => ['in_progress', 'pending_review'].includes(session.value?.status ?? ''))
/** Đủ điều kiện gửi xác nhận đợt: đang kiểm kê, có dòng, và mọi dòng đã chờ xác nhận hoặc đã xác nhận (cùng điều kiện với backend). */
const canSubmitSession = computed(() => {
  const progress = session.value?.progress
  if (!canSubmit.value || !sessionInProgress.value || !progress || progress.total < 1) return false
  const byStatus = progress.by_status ?? {}
  const ready = (byStatus.pending_review ?? 0) + (byStatus.approved ?? 0)
  return ready === progress.total
})

function notifyError(error: unknown) {
  toast.add({
    title: getApiStatus(error) === 409 ? t('inventory.versionConflict') : getApiErrorDisplay(error),
    color: 'error',
    icon: 'i-lucide-circle-alert'
  })
}

function lineKey(line: ReviewLine) {
  return `${line.kind}-${line.id}`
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

function countedByMe(line: ReviewLine) {
  return currentUserId.value > 0 && Number(line.counted_by_user_id ?? 0) === currentUserId.value
}

async function loadKind(kind: 'chemicals' | 'equipment', status: string) {
  const rows = await fetchAllPages<ReviewLine>(async (page, perPage) => {
    const response = await $api<{ data: { items?: ReviewLine[], pagination?: { total?: number } } }>(`/inventory/sessions/${props.sessionId}/${kind}`, {
      params: { page, per_page: perPage, status }
    })
    const items = response.data.items ?? []
    return { items, total: response.data.pagination?.total ?? items.length }
  })
  return rows.map((row) => {
    if (!canViewBook.value) stripBookFields(row)
    return { ...row, kind: kind === 'equipment' ? 'equipment' as const : 'chemical' as const }
  })
}

/** Dòng chờ xác nhận luôn tải; dòng đã đếm chỉ tải khi người dùng có quyền gửi xác nhận. */
async function loadLines(kind: 'chemicals' | 'equipment') {
  const [pending, counted] = await Promise.all([
    loadKind(kind, 'pending_review'),
    canSubmit.value ? loadKind(kind, 'counted') : Promise.resolve([] as ReviewLine[])
  ])
  return [...counted, ...pending]
}

let loadToken = 0

async function load() {
  const token = ++loadToken
  loading.value = true
  loadError.value = ''
  try {
    const [sessionResponse, chemicalRows, equipmentRows, memberResponse, logResponse] = await Promise.all([
      $api<{ data: SessionState }>(`/inventory/sessions/${props.sessionId}`),
      loadLines('chemicals'),
      loadLines('equipment'),
      $api<{ data: Array<{ user_id: number, name: string }> }>(`/inventory/sessions/${props.sessionId}/members`),
      $api<{ data: { items: RecountLog[] } }>(`/inventory/sessions/${props.sessionId}/activity-logs`, {
        params: { q: 'item_recount_requested', per_page: 200 }
      })
    ])
    // Một lần tải mới hơn đã bắt đầu: bỏ kết quả cũ để không ghi đè dữ liệu mới.
    if (token !== loadToken) return
    session.value = sessionResponse.data
    lines.value = [...chemicalRows, ...equipmentRows]
    names.value = Object.fromEntries((memberResponse.data ?? []).map(member => [member.user_id, member.name]))
    logs.value = logResponse.data?.items ?? []
  } catch (error) {
    if (token === loadToken) loadError.value = getApiErrorDisplay(error)
  } finally {
    if (token === loadToken) loading.value = false
  }
}

function setReason(key: string, value: string) {
  reasons[key] = value
  if (value.trim()) Reflect.deleteProperty(reasonErrors, key)
}

async function act(line: ReviewLine, action: 'submit' | 'approve' | 'request-recount') {
  const key = lineKey(line)
  if (action === 'request-recount' && !(reasons[key] ?? '').trim()) {
    reasonErrors[key] = requiredMessage(t, t('inventory.rejectReason'))
    return
  }
  const path = line.kind === 'equipment' ? 'equipment' : 'chemicals'
  busyKey.value = key
  let fresh: ReviewLine | null = null
  try {
    const response = await $api<{ message: string, data: ReviewLine }>(`/inventory/${path}/${line.id}/${action}`, {
      method: 'POST',
      body: action === 'request-recount'
        ? { version: line.version, reject_reason: (reasons[key] ?? '').trim() }
        : { version: line.version }
    })
    fresh = response.data
    dirty.value = true
    toast.add({ title: getApiMessage(response), color: 'success', icon: 'i-lucide-check' })
    reasons[key] = ''
    Reflect.deleteProperty(reasonErrors, key)
  } catch (error) {
    const fieldError = getApiFieldErrors(error).find(item => item.name === 'reject_reason')
    if (fieldError) reasonErrors[key] = fieldError.message
    else notifyError(error)
    // Lỗi (vd. 409 do người khác vừa sửa): đọc lại riêng dòng này để nút và version khớp dữ liệu mới nhất.
    fresh = await $api<{ data: ReviewLine }>(`/inventory/${path}/${line.id}`).then(result => result.data).catch(() => null)
  } finally {
    busyKey.value = ''
  }
  // Chỉ cập nhật dòng vừa thao tác và trạng thái đợt; tải lại cả đợt sau mỗi lần bấm làm đợt lớn rất chậm.
  replaceLine(line, fresh)
  await $api<{ data: SessionState }>(`/inventory/sessions/${props.sessionId}`)
    .then((response) => { session.value = response.data })
    .catch(notifyError)
}

/** Màn này chỉ liệt kê dòng chờ xác nhận, và dòng đã đếm khi có quyền gửi; dòng ra khỏi các trạng thái đó thì bỏ đi. */
function replaceLine(line: ReviewLine, fresh: ReviewLine | null) {
  const index = lines.value.findIndex(item => item.kind === line.kind && item.id === line.id)
  if (index < 0) return
  const listed = fresh !== null && (fresh.status === 'pending_review' || (fresh.status === 'counted' && canSubmit.value))
  if (!listed) {
    lines.value.splice(index, 1)
    return
  }
  const next = { ...fresh, kind: line.kind }
  if (!canViewBook.value) stripBookFields(next)
  lines.value.splice(index, 1, next)
}

async function submitSession() {
  busyKey.value = 'session'
  try {
    const response = await $api(`/inventory/sessions/${props.sessionId}/submit`, { method: 'POST' })
    dirty.value = true
    toast.add({ title: getApiMessage(response), color: 'success', icon: 'i-lucide-check' })
  } catch (error) {
    notifyError(error)
  } finally {
    busyKey.value = ''
  }
  await load()
}

watch(open, (value) => {
  if (value) {
    dirty.value = false
    visible.value = INVENTORY_RENDER_STEP
    void load()
    return
  }
  // Đóng modal: bỏ kết quả tải dở và báo trang cha một lần nếu đã có thay đổi.
  loadToken++
  if (dirty.value) emit('changed')
  dirty.value = false
}, { immediate: true })
</script>

<template>
  <CommonModal
    v-model:open="open"
    :title="t('inventory.reviewTitle')"
    size="full"
    :dismissible="busyKey === ''"
  >
    <template #body>
      <div
        v-if="loading && lines.length === 0"
        class="flex flex-col gap-3"
        role="status"
        :aria-label="t('inventory.reviewLoading')"
      >
        <USkeleton class="h-24 w-full" />
        <USkeleton class="h-24 w-full" />
      </div>
      <UAlert
        v-else-if="loadError"
        color="error"
        variant="soft"
        icon="i-lucide-circle-alert"
        :title="t('inventory.loadFailed')"
        :description="loadError"
        :actions="[{ label: t('inventory.retry'), color: 'neutral', variant: 'soft', onClick: () => { load() } }]"
      />
      <div
        v-else
        class="flex flex-col gap-6"
      >
        <UAlert
          v-if="canSubmitSession"
          color="info"
          variant="soft"
          icon="i-lucide-send"
          :description="t('inventory.reviewReadyToSubmit')"
        />
        <p
          v-if="lines.length === 0"
          class="text-sm text-muted"
        >
          {{ t('inventory.reviewEmpty') }}
        </p>
        <template v-else>
          <section
            v-for="group in groups"
            :key="group.title"
            class="flex flex-col gap-3"
          >
            <h3 class="font-medium">
              {{ group.title }}
            </h3>
            <article
              v-for="line in group.rows"
              :key="lineKey(line)"
              class="flex flex-col gap-3 rounded-lg border border-default p-4"
            >
              <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                  <p class="font-medium">
                    {{ line.item_name }}
                  </p>
                  <p class="text-sm text-muted">
                    {{ line.bravo_item_code }} · {{ line.kind === 'chemical' ? line.batch_no : line.serial_no }}
                  </p>
                </div>
                <UBadge
                  :color="lineStatusMeta(line.status, t).color"
                  variant="subtle"
                >
                  {{ lineStatusMeta(line.status, t).label }}
                </UBadge>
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
              <div>
                <p class="mb-1 text-sm text-muted">
                  {{ t('inventory.photoSection') }} ({{ line.attachments?.length ?? 0 }})
                </p>
                <InventoryPhotoStrip
                  v-if="line.attachments?.length"
                  :photos="line.attachments"
                />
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
                v-if="line.status === 'counted' && canSubmit && sessionInProgress"
                class="flex flex-wrap items-end gap-2"
              >
                <UButton
                  size="sm"
                  icon="i-lucide-send"
                  :loading="busyKey === lineKey(line)"
                  :disabled="busyKey !== '' && busyKey !== lineKey(line)"
                  @click="act(line, 'submit')"
                >
                  {{ t('inventory.submitLine') }}
                </UButton>
              </div>
              <div
                v-else-if="line.status === 'pending_review' && reviewOpen && (canApprove || canReject)"
                class="flex flex-wrap items-start gap-2"
              >
                <UButton
                  v-if="canApprove && !countedByMe(line)"
                  size="sm"
                  :loading="busyKey === lineKey(line)"
                  :disabled="busyKey !== '' && busyKey !== lineKey(line)"
                  @click="act(line, 'approve')"
                >
                  {{ t('inventory.approveLine') }}
                </UButton>
                <p
                  v-else-if="canApprove"
                  class="text-sm text-muted"
                >
                  {{ t('inventory.reviewOwnLine') }}
                </p>
                <template v-if="canReject">
                  <UFormField
                    :label="t('inventory.rejectReason')"
                    required
                    :error="reasonErrors[lineKey(line)]"
                    class="min-w-64 flex-1"
                  >
                    <UInput
                      :model-value="reasons[lineKey(line)] ?? ''"
                      maxlength="1000"
                      class="w-full"
                      @update:model-value="setReason(lineKey(line), String($event ?? ''))"
                    />
                  </UFormField>
                  <UButton
                    size="sm"
                    color="neutral"
                    variant="soft"
                    class="mt-6"
                    :loading="busyKey === lineKey(line)"
                    :disabled="busyKey !== '' && busyKey !== lineKey(line)"
                    @click="act(line, 'request-recount')"
                  >
                    {{ t('inventory.rejectLine') }}
                  </UButton>
                </template>
              </div>
            </article>
          </section>
          <div
            v-if="lines.length > shownLines.length"
            class="flex flex-wrap items-center gap-3"
          >
            <span class="text-sm text-muted">{{ t('inventory.showingCount', { shown: shownLines.length, total: lines.length }) }}</span>
            <UButton
              size="sm"
              color="neutral"
              variant="soft"
              @click="visible += INVENTORY_RENDER_STEP"
            >
              {{ t('inventory.showMore') }}
            </UButton>
          </div>
        </template>
      </div>
    </template>

    <template v-if="canSubmitSession" #footer>
      <UButton
        icon="i-lucide-send"
        :loading="busyKey === 'session'"
        :disabled="busyKey !== '' && busyKey !== 'session'"
        @click="submitSession"
      >
        {{ t('inventory.submitSession') }}
      </UButton>
    </template>
  </CommonModal>
</template>
