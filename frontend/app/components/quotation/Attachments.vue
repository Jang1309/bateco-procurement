<script setup lang="ts">
import { useTranslation } from 'i18next-vue'
import { computed, ref, watch } from 'vue'
import type { QuotationAttachment } from '~/composables/useQuotationManagement'
import { getApiErrorDisplay } from '~/utils/response'
import { hasSingleFileExtension } from '~/utils/uploadName'

const props = defineProps<{
  quotationId: number
  /** Which API the viewer may call. */
  scope: 'supplier' | 'internal'
  /** The server still checks that the quotation can be answered. */
  editable?: boolean
}>()

// Keep in sync with QuotationAttachmentService and the upload route.
const MAX_FILES = 10
const MAX_BYTES = 20 * 1024 * 1024
const EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'xls', 'xlsx']
const VIEWABLE = ['pdf', 'jpg', 'jpeg', 'png', 'webp']

const { t } = useTranslation()
const toast = useToast()
const api = useQuotationManagement()
const files = ref<QuotationAttachment[]>([])
const loading = ref(false)
const loadError = ref<string | null>(null)
const errors = ref<string[]>([])
const progress = ref<{ current: number, total: number } | null>(null)
const busyId = ref<number | null>(null)
const dragOver = ref(false)
const input = ref<HTMLInputElement | null>(null)
const canAdd = computed(() => props.editable && !loading.value && !loadError.value && progress.value === null && files.value.length < MAX_FILES)

function extensionOf(name: string) {
  return name.split('.').at(-1)?.toLowerCase() ?? ''
}

function iconOf(name: string) {
  const extension = extensionOf(name)
  if (extension.startsWith('xls')) return 'i-lucide-file-spreadsheet'
  return VIEWABLE.includes(extension) && extension !== 'pdf' ? 'i-lucide-image' : 'i-lucide-file-text'
}

function sizeOf(bytes: number) {
  return bytes < 1024 * 1024 ? `${Math.ceil(bytes / 1024)} KB` : `${(bytes / 1024 / 1024).toFixed(1)} MB`
}

async function load() {
  const id = props.quotationId
  loading.value = true
  loadError.value = null
  try {
    const res = await api.listQuotationAttachments(props.scope, id)
    if (id === props.quotationId) files.value = res.data
  } catch (err) {
    if (id === props.quotationId) loadError.value = getApiErrorDisplay(err) || t('quotationAttachments.loadFailed')
  } finally {
    if (id === props.quotationId) loading.value = false
  }
}

function rejectReason(file: File) {
  if (!hasSingleFileExtension(file.name)) return t('uploads.invalidName')
  if (!EXTENSIONS.includes(extensionOf(file.name))) return t('quotationAttachments.invalidType')
  if (file.size > MAX_BYTES) return t('quotationAttachments.tooLarge')
  return file.size === 0 ? t('quotationAttachments.empty') : null
}

async function upload(selected: File[]) {
  if (!canAdd.value || selected.length === 0) return
  const id = props.quotationId
  errors.value = []
  const room = MAX_FILES - files.value.length
  if (selected.length > room) errors.value.push(t('quotationAttachments.limit', { max: MAX_FILES }))
  const batch = selected.slice(0, room)
  for (const [index, file] of batch.entries()) {
    const reason = rejectReason(file)
    if (reason) {
      errors.value.push(`${file.name}: ${reason}`)
      continue
    }
    progress.value = { current: index + 1, total: batch.length }
    try {
      const res = await api.uploadQuotationAttachment(id, file)
      if (id !== props.quotationId) break
      files.value.push(res.data)
    } catch (err) {
      if (id !== props.quotationId) break
      errors.value.push(`${file.name}: ${getApiErrorDisplay(err) || t('quotationAttachments.uploadFailed')}`)
    }
  }
  if (id === props.quotationId) progress.value = null
}

function onInputChange(event: Event) {
  const element = event.target as HTMLInputElement
  const selected = Array.from(element.files ?? [])
  // Choosing the same file again must fire another change event.
  element.value = ''
  void upload(selected)
}

function onDrop(event: DragEvent) {
  dragOver.value = false
  void upload(Array.from(event.dataTransfer?.files ?? []))
}

async function open(file: QuotationAttachment, download: boolean) {
  // Opened before the request, otherwise the browser blocks it as a popup.
  const tab = download ? null : window.open('', '_blank')
  if (tab) tab.opener = null
  busyId.value = file.id
  try {
    const url = URL.createObjectURL(await api.downloadQuotationAttachment(props.scope, props.quotationId, file.id))
    if (tab) {
      tab.location.href = url
    } else {
      const link = document.createElement('a')
      link.href = url
      link.download = file.original_name
      link.click()
    }
    setTimeout(() => URL.revokeObjectURL(url), 60_000)
  } catch (err) {
    tab?.close()
    toast.add({ title: getApiErrorDisplay(err) || t('quotationAttachments.downloadFailed'), color: 'error', icon: 'i-lucide-circle-alert' })
  } finally {
    busyId.value = null
  }
}

async function remove(file: QuotationAttachment) {
  if (!window.confirm(t('quotationAttachments.deleteConfirm', { name: file.original_name }))) return
  busyId.value = file.id
  try {
    await api.deleteQuotationAttachment(props.quotationId, file.id)
    files.value = files.value.filter(item => item.id !== file.id)
  } catch (err) {
    toast.add({ title: getApiErrorDisplay(err) || t('quotationAttachments.deleteFailed'), color: 'error', icon: 'i-lucide-circle-alert' })
  } finally {
    busyId.value = null
  }
}

watch(() => props.quotationId, () => {
  files.value = []
  errors.value = []
  progress.value = null
  void load()
}, { immediate: true })
</script>

<template>
  <section
    class="rounded-lg border p-4 transition-colors"
    :class="dragOver && canAdd ? 'border-primary bg-primary/10' : 'border-default'"
    @dragover.prevent="dragOver = true"
    @dragleave="dragOver = false"
    @drop.prevent="onDrop"
  >
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div class="min-w-0">
        <p class="font-semibold text-highlighted">
          {{ t('quotationAttachments.title') }} ({{ editable ? `${files.length}/${MAX_FILES}` : files.length }})
        </p>
        <p
          v-if="editable"
          class="text-sm text-muted"
        >
          {{ t('quotationAttachments.hint') }}
        </p>
      </div>
      <template v-if="editable">
        <UButton
          :label="progress ? t('quotationAttachments.uploading', progress) : t('quotationAttachments.add')"
          icon="i-lucide-paperclip"
          color="neutral"
          variant="outline"
          :loading="progress !== null"
          :disabled="!canAdd"
          @click="input?.click()"
        />
        <input
          ref="input"
          type="file"
          multiple
          class="hidden"
          :accept="EXTENSIONS.map(extension => `.${extension}`).join(',')"
          @change="onInputChange"
        >
      </template>
    </div>

    <UAlert
      v-if="loadError"
      class="mt-3"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      :title="loadError"
      :actions="[{ label: t('common.retry'), onClick: () => { void load() } }]"
    />
    <UAlert
      v-if="errors.length"
      class="mt-3"
      color="warning"
      variant="subtle"
      icon="i-lucide-circle-alert"
      :title="t('quotationAttachments.someFailed')"
      :close="true"
      @update:open="errors = []"
    >
      <template #description>
        <ul class="list-disc ps-4">
          <li
            v-for="(message, index) in errors"
            :key="index"
          >
            {{ message }}
          </li>
        </ul>
      </template>
    </UAlert>

    <ul
      v-if="files.length"
      class="mt-3 divide-y divide-default"
    >
      <li
        v-for="file in files"
        :key="file.id"
        class="flex items-center gap-3 py-2"
      >
        <UIcon
          :name="iconOf(file.original_name)"
          class="size-5 shrink-0 text-muted"
        />
        <span
          class="min-w-0 flex-1 truncate text-sm"
          :title="file.original_name"
        >{{ file.original_name }}</span>
        <span class="shrink-0 text-xs text-muted tabular-nums">{{ sizeOf(file.file_size) }}</span>
        <div class="flex shrink-0 gap-1">
          <UButton
            v-if="VIEWABLE.includes(extensionOf(file.original_name))"
            icon="i-lucide-eye"
            color="neutral"
            variant="ghost"
            size="sm"
            :aria-label="t('quotationAttachments.view', { name: file.original_name })"
            :disabled="busyId !== null"
            @click="open(file, false)"
          />
          <UButton
            icon="i-lucide-download"
            color="neutral"
            variant="ghost"
            size="sm"
            :aria-label="t('quotationAttachments.download', { name: file.original_name })"
            :loading="busyId === file.id"
            :disabled="busyId !== null"
            @click="open(file, true)"
          />
          <UButton
            v-if="editable"
            icon="i-lucide-trash-2"
            color="error"
            variant="ghost"
            size="sm"
            :aria-label="t('quotationAttachments.delete', { name: file.original_name })"
            :disabled="busyId !== null"
            @click="remove(file)"
          />
        </div>
      </li>
    </ul>
    <p
      v-else-if="!loadError"
      class="mt-2 text-sm text-muted"
    >
      {{ loading ? t('quotationAttachments.loading') : t('quotationAttachments.none') }}
    </p>
  </section>
</template>
