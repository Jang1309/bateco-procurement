<script setup lang="ts">
import { computed, ref } from 'vue'
import { useTranslation } from 'i18next-vue'
import { getApiErrorDisplay, getApiFieldErrors, getApiMessage } from '~/utils/response'
import { hasSingleFileExtension } from '~/utils/uploadName'

const props = defineProps<{
  sessionId: number
  mode: 'items' | 'book'
  allowCount: boolean
  /** Session is draft or in progress; otherwise the backend rejects the import. */
  open: boolean
}>()

const emit = defineEmits<{ done: [] }>()

interface ImportSummary {
  uuid: string
  import_type: string
  inventory_session_id: number
  status: string
  total_rows: number
  valid_rows: number
  error_rows: number
  warning_rows: number
  image_notice?: string
}

interface ImportError {
  sheet: string | null
  row_number: number | null
  column: string | null
  field: string | null
  message: string
}

const RUNNING = ['queued', 'processing', 'confirming']

const { t } = useTranslation()
const { $api } = useNuxtApp()
const auth = useAuth()
const toast = useToast()
const config = useRuntimeConfig()

const fileInput = ref<HTMLInputElement | null>(null)
const file = ref<File | null>(null)
/** Lỗi chọn file, hiện ngay dưới ô chọn file. */
const fileError = ref('')
const includeCount = ref(false)
const progress = ref(0)
const busy = ref(false)
const summary = ref<ImportSummary | null>(null)
const errors = ref<ImportError[]>([])
const step = ref<'choose' | 'preview' | 'result'>('choose')

const canSeeStatus = computed(() => auth.hasFunction('INVENTORY_SESSION', 'VIEW_IMPORT_STATUS'))
const canSeeErrors = computed(() => auth.hasFunction('INVENTORY_SESSION', 'VIEW_IMPORT_ERRORS'))
const title = computed(() => props.mode === 'book' ? t('inventory.importBook') : t('inventory.importItems'))
const steps = computed(() => [
  { id: 'choose', label: t('inventory.importStepChoose') },
  { id: 'preview', label: t('inventory.importStepPreview') },
  { id: 'result', label: t('inventory.importStepResult') }
])
const stepIndex = computed(() => steps.value.findIndex(item => item.id === step.value))
const statusText = computed(() => summary.value ? importStatusLabel(summary.value.status) : '')
const statusColor = computed(() => {
  const status = summary.value?.status ?? ''
  if (status === 'completed' || status === 'preview_ready') return 'success'
  if (status === 'completed_with_errors') return 'warning'
  if (status === 'failed') return 'error'
  return 'info'
})

function importStatusLabel(status: string) {
  const labels: Record<string, string> = {
    queued: t('inventory.importStateQueued'),
    processing: t('inventory.importStateProcessing'),
    preview_ready: t('inventory.importStatePreviewReady'),
    confirming: t('inventory.importStateConfirming'),
    completed: t('inventory.importStateCompleted'),
    completed_with_errors: t('inventory.importStateCompletedWithErrors'),
    failed: t('inventory.importStateFailed')
  }
  return labels[status] ?? status
}

function pickFile() {
  fileInput.value?.click()
}

function importFileNameError(name: string) {
  if (!hasSingleFileExtension(name)) return t('uploads.invalidName')
  return name.toLowerCase().endsWith('.xlsx') ? '' : t('inventory.validationFileType')
}

function onFile(event: Event) {
  const input = event.target as HTMLInputElement
  file.value = input.files?.[0] ?? null
  fileError.value = file.value ? importFileNameError(file.value.name) : ''
  summary.value = null
  errors.value = []
  step.value = 'choose'
}

function restart() {
  file.value = null
  fileError.value = ''
  summary.value = null
  errors.value = []
  step.value = 'choose'
  includeCount.value = false
  if (fileInput.value) fileInput.value.value = ''
}

async function upload() {
  if (busy.value) return
  if (!file.value) {
    fileError.value = t('inventory.validationFileRequired')
    return
  }
  fileError.value = importFileNameError(file.value.name)
  if (fileError.value) return
  busy.value = true
  progress.value = 0
  try {
    const body = new FormData()
    body.append('file', file.value)
    if (props.mode === 'items' && props.allowCount && includeCount.value) {
      body.append('include_count', '1')
    }
    const path = props.mode === 'book'
      ? `/inventory/sessions/${props.sessionId}/book-quantities/import/preview`
      : `/inventory/sessions/${props.sessionId}/import/preview`
    const response = await postForm(`${config.public.apiBase}${path}`, body)
    summary.value = response.data
    await settle()
    step.value = 'preview'
  } catch (error) {
    const fieldError = getApiFieldErrors(error).find(item => item.name === 'file')
    if (fieldError) fileError.value = fieldError.message
    else toast.add({ title: messageOf(error), color: 'error', icon: 'i-lucide-circle-alert' })
  } finally {
    busy.value = false
    progress.value = 0
  }
}

async function confirmImport() {
  if (!summary.value || busy.value) return
  busy.value = true
  try {
    const path = props.mode === 'book'
      ? `/inventory/sessions/${props.sessionId}/book-quantities/import/confirm`
      : `/inventory/sessions/${props.sessionId}/import/confirm`
    const response = await $api<{ message: string, data: ImportSummary }>(path, {
      method: 'POST',
      body: { uuid: summary.value.uuid }
    })
    summary.value = response.data
    await settle()
    step.value = 'result'
    toast.add({ title: getApiMessage(response), color: 'success', icon: 'i-lucide-check' })
    emit('done')
  } catch (error) {
    toast.add({ title: messageOf(error), color: 'error', icon: 'i-lucide-circle-alert' })
  } finally {
    busy.value = false
  }
}

/**
 * Preview and confirm run synchronously on the server, so the first response is
 * normally final. Poll only if it is still running and the user may read status.
 */
async function settle() {
  const current = summary.value
  if (!current) return
  if (RUNNING.includes(current.status) && canSeeStatus.value) {
    for (let attempt = 0; attempt < 60; attempt++) {
      await new Promise(resolve => setTimeout(resolve, 1000))
      const response = await $api<{ data: ImportSummary }>(`/inventory/imports/${current.uuid}`)
      summary.value = response.data
      if (!RUNNING.includes(response.data.status)) break
    }
  }
  const latest = summary.value
  errors.value = latest && canSeeErrors.value && (latest.error_rows > 0 || latest.warning_rows > 0)
    ? ((await $api<{ data: ImportError[] }>(`/inventory/imports/${latest.uuid}/errors`)).data ?? [])
    : []
}

function postForm(url: string, body: FormData) {
  return new Promise<{ data: ImportSummary }>((resolve, reject) => {
    const xhr = new XMLHttpRequest()
    xhr.open('POST', url)
    xhr.withCredentials = true
    xhr.setRequestHeader('Accept', 'application/json')
    if (auth.accessToken.value) {
      xhr.setRequestHeader('Authorization', `Bearer ${auth.accessToken.value}`)
    }
    xhr.upload.onprogress = (event) => {
      if (event.lengthComputable) progress.value = Math.round((event.loaded / event.total) * 100)
    }
    xhr.onload = () => {
      let payload: unknown = null
      try {
        payload = xhr.responseText ? JSON.parse(xhr.responseText) : null
      } catch {
        payload = { message: t('inventory.importFailed') }
      }
      if (xhr.status >= 200 && xhr.status < 300 && payload && typeof payload === 'object' && 'data' in payload) {
        resolve(payload as { data: ImportSummary })
      } else {
        reject(payload ?? new Error(t('inventory.importFailed')))
      }
    }
    xhr.onerror = () => reject(new Error(t('inventory.importFailed')))
    xhr.send(body)
  })
}

function messageOf(error: unknown) {
  if (error && typeof error === 'object' && 'message' in error && typeof error.message === 'string' && error.message) {
    return error.message
  }
  return getApiErrorDisplay(error)
}
</script>

<template>
  <section class="flex flex-col gap-4 rounded-lg border border-default bg-default p-4">
    <header class="flex flex-wrap items-start justify-between gap-2">
      <div class="flex items-start gap-3">
        <div class="flex size-9 shrink-0 items-center justify-center rounded-md bg-primary/10 text-primary">
          <UIcon
            :name="mode === 'book' ? 'i-lucide-book-open-check' : 'i-lucide-file-spreadsheet'"
            class="size-5"
          />
        </div>
        <div>
          <h2 class="text-base font-semibold text-highlighted">
            {{ title }}
          </h2>
          <p class="text-sm text-muted">
            {{ mode === 'book' ? t('inventory.importBookHint') : t('inventory.importItemsHint') }}
          </p>
        </div>
      </div>
      <UBadge
        v-if="summary"
        :color="statusColor"
        variant="subtle"
      >
        {{ statusText }}
      </UBadge>
    </header>

    <ol class="flex items-center gap-2 text-xs">
      <li
        v-for="(item, index) in steps"
        :key="item.id"
        class="flex items-center gap-2"
      >
        <span
          class="flex size-5 items-center justify-center rounded-full font-semibold"
          :class="index <= stepIndex ? 'bg-primary text-inverted' : 'bg-elevated text-muted'"
        >{{ index + 1 }}</span>
        <span :class="index === stepIndex ? 'font-medium text-highlighted' : 'text-muted'">{{ item.label }}</span>
        <UIcon
          v-if="index < steps.length - 1"
          name="i-lucide-chevron-right"
          class="size-3 text-dimmed"
        />
      </li>
    </ol>

    <UAlert
      v-if="!open"
      color="warning"
      variant="soft"
      icon="i-lucide-lock"
      :description="t('inventory.importSessionLocked')"
    />

    <template v-else-if="step === 'choose'">
      <input
        ref="fileInput"
        type="file"
        class="hidden"
        accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
        @change="onFile"
      >
      <button
        type="button"
        class="flex w-full flex-col items-center gap-1 rounded-lg border border-dashed px-4 py-6 text-center transition hover:border-primary hover:bg-primary/5 focus-visible:outline-2 focus-visible:outline-primary"
        :class="fileError ? 'border-error' : 'border-accented'"
        :disabled="busy"
        :aria-invalid="fileError ? 'true' : undefined"
        @click="pickFile"
      >
        <UIcon
          name="i-lucide-upload-cloud"
          class="size-6 text-primary"
        />
        <span class="text-sm font-medium text-highlighted">
          {{ file ? file.name : t('inventory.importPickFile') }}
        </span>
        <span class="text-xs text-muted">{{ t('inventory.importFileRule') }}</span>
      </button>
      <p
        v-if="fileError"
        class="text-sm text-error"
        role="alert"
      >
        {{ fileError }}
      </p>
      <UCheckbox
        v-if="mode === 'items' && allowCount"
        v-model="includeCount"
        :label="t('inventory.importIncludeCount')"
      />
      <UProgress
        v-if="busy && progress > 0"
        :model-value="progress"
      />
      <div class="flex justify-end">
        <UButton
          :loading="busy"
          icon="i-lucide-scan-search"
          @click="upload"
        >
          {{ t('inventory.importUpload') }}
        </UButton>
      </div>
    </template>

    <template v-if="summary && step !== 'choose'">
      <dl class="grid grid-cols-2 gap-2 sm:grid-cols-4">
        <div class="rounded-md bg-elevated/60 px-3 py-2">
          <dt class="text-xs text-muted">
            {{ t('inventory.importTotal') }}
          </dt>
          <dd class="text-lg font-semibold text-highlighted tabular-nums">
            {{ summary.total_rows }}
          </dd>
        </div>
        <div class="rounded-md bg-elevated/60 px-3 py-2">
          <dt class="text-xs text-muted">
            {{ t('inventory.importValid') }}
          </dt>
          <dd class="text-lg font-semibold text-success tabular-nums">
            {{ summary.valid_rows }}
          </dd>
        </div>
        <div class="rounded-md bg-elevated/60 px-3 py-2">
          <dt class="text-xs text-muted">
            {{ t('inventory.importErrors') }}
          </dt>
          <dd
            class="text-lg font-semibold tabular-nums"
            :class="summary.error_rows ? 'text-error' : 'text-highlighted'"
          >
            {{ summary.error_rows }}
          </dd>
        </div>
        <div class="rounded-md bg-elevated/60 px-3 py-2">
          <dt class="text-xs text-muted">
            {{ t('inventory.importWarnings') }}
          </dt>
          <dd
            class="text-lg font-semibold tabular-nums"
            :class="summary.warning_rows ? 'text-warning' : 'text-highlighted'"
          >
            {{ summary.warning_rows }}
          </dd>
        </div>
      </dl>
      <p
        v-if="summary.image_notice"
        class="text-xs text-muted"
      >
        {{ summary.image_notice }}
      </p>

      <div
        v-if="errors.length"
        class="max-h-64 overflow-auto rounded-md border border-default"
      >
        <table class="min-w-full text-xs">
          <thead class="sticky top-0 bg-elevated text-left text-muted">
            <tr>
              <th class="px-2 py-1.5">
                {{ t('inventory.importErrorSheet') }}
              </th>
              <th class="px-2 py-1.5">
                {{ t('inventory.importErrorRow') }}
              </th>
              <th class="px-2 py-1.5">
                {{ t('inventory.importErrorColumn') }}
              </th>
              <th class="px-2 py-1.5">
                {{ t('inventory.importErrorMessage') }}
              </th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="(issue, index) in errors"
              :key="`${issue.sheet}-${issue.row_number}-${index}`"
              class="border-t border-default"
            >
              <td class="px-2 py-1.5">
                {{ issue.sheet ?? '—' }}
              </td>
              <td class="px-2 py-1.5 tabular-nums">
                {{ issue.row_number ?? '—' }}
              </td>
              <td class="px-2 py-1.5">
                {{ issue.column ?? '—' }}
              </td>
              <td class="px-2 py-1.5">
                {{ issue.message }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <p
        v-else-if="(summary.error_rows || summary.warning_rows) && !canSeeErrors"
        class="text-xs text-muted"
      >
        {{ t('inventory.importErrorsHidden') }}
      </p>

      <div class="flex flex-wrap justify-end gap-2">
        <UButton
          color="neutral"
          variant="ghost"
          icon="i-lucide-rotate-ccw"
          :disabled="busy"
          @click="restart"
        >
          {{ t('inventory.importAnother') }}
        </UButton>
        <UButton
          v-if="step === 'preview' && summary.status === 'preview_ready'"
          :loading="busy"
          :disabled="summary.valid_rows === 0"
          icon="i-lucide-check"
          @click="confirmImport"
        >
          {{ t('inventory.importConfirm') }} ({{ summary.valid_rows }})
        </UButton>
      </div>
    </template>
  </section>
</template>
