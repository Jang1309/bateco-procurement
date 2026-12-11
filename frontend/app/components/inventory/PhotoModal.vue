<script setup lang="ts">
import { useTranslation } from 'i18next-vue'
import { ref, watch } from 'vue'
import { getApiErrorDisplay, getApiStatus } from '~/utils/response'
import { takeInputFiles, uploadInventoryPhotos } from '~/utils/inventoryPhotoUpload'

interface PhotoLine {
  id: number
  item_name?: string | null
  attachments?: Array<{ id: number, original_name: string }>
}

/**
 * Xem ảnh kiểm kê của một dòng, mở từ nút "Xem ảnh" trên lưới.
 * `canEdit`: dòng còn được kiểm đếm (cùng điều kiện backend) thì thêm/xóa ảnh ngay trong modal.
 */
const open = defineModel<boolean>('open', { required: true })
const props = defineProps<{
  kind: 'chemical' | 'equipment'
  line: PhotoLine | null
  canEdit: boolean
}>()
const emit = defineEmits<{
  /** Ảnh của dòng đã đổi: trang cha đọc lại dòng để cập nhật số ảnh và version. */
  changed: [lineId: number]
}>()

const { t } = useTranslation()
const { $api } = useNuxtApp()
const auth = useAuth()
const toast = useToast()
const config = useRuntimeConfig()

const photos = ref<Array<{ id: number, original_name: string }>>([])
const busy = ref(false)
const progress = ref(0)
const status = ref('')
const error = ref('')

watch(() => [open.value, props.line] as const, ([isOpen, line]) => {
  if (!isOpen || !line) return
  photos.value = [...(line.attachments ?? [])]
  error.value = ''
}, { immediate: true })

function path() {
  return props.kind === 'equipment' ? 'equipment' : 'chemicals'
}

async function reload(lineId: number) {
  const response = await $api<{ data: PhotoLine }>(`/inventory/${path()}/${lineId}`)
  photos.value = [...(response.data.attachments ?? [])]
  emit('changed', lineId)
}

async function onFiles(event: Event) {
  const files = takeInputFiles(event)
  const line = props.line
  if (!files.length || !line || busy.value) return
  busy.value = true
  error.value = ''
  try {
    const result = await uploadInventoryPhotos(files, {
      url: `${config.public.apiBase}/inventory/${path()}/${line.id}/attachments`,
      token: auth.accessToken.value,
      t,
      onStatus: (text) => { status.value = text },
      onProgress: (percent) => { progress.value = percent }
    })
    error.value = result.errors.join('\n')
    if (result.uploaded) await reload(line.id)
  } catch (err) {
    error.value = getApiErrorDisplay(err)
  } finally {
    busy.value = false
    progress.value = 0
    status.value = ''
  }
}

async function deletePhoto(id: number) {
  const line = props.line
  if (!line) return
  busy.value = true
  try {
    await $api(`/inventory/attachments/${id}`, { method: 'DELETE' })
    await reload(line.id)
  } catch (err) {
    toast.add({
      title: getApiStatus(err) === 409 ? t('inventory.versionConflict') : getApiErrorDisplay(err),
      color: 'error',
      icon: 'i-lucide-circle-alert'
    })
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <CommonModal
    v-model:open="open"
    :title="t('inventory.photoTitle', { name: line?.item_name ?? '' })"
    size="2xl"
    :dismissible="!busy"
  >
    <template #body>
      <div class="flex flex-col gap-3">
        <div
          v-if="canEdit"
          class="grid grid-cols-2 gap-2 sm:grid-cols-3"
        >
          <!-- Label bọc input: hoạt động ổn định trên iOS Safari và Android, không cần gọi click() bằng script. -->
          <label
            class="flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-md bg-primary px-3 text-sm font-medium text-inverted"
            :class="{ 'pointer-events-none opacity-60': busy }"
          >
            <UIcon
              name="i-lucide-camera"
              class="size-5"
            />
            {{ t('inventory.photoCapture') }}
            <input
              type="file"
              class="sr-only"
              accept="image/*"
              capture="environment"
              :disabled="busy"
              @change="onFiles"
            >
          </label>
          <label
            class="flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-md border border-default px-3 text-sm font-medium"
            :class="{ 'pointer-events-none opacity-60': busy }"
          >
            <UIcon
              name="i-lucide-image-up"
              class="size-5"
            />
            {{ t('inventory.photoUpload') }}
            <input
              type="file"
              class="sr-only"
              accept="image/jpeg,image/png,image/webp"
              multiple
              :disabled="busy"
              @change="onFiles"
            >
          </label>
          <label
            class="flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-md border border-default px-3 text-sm font-medium"
            :class="{ 'pointer-events-none opacity-60': busy }"
          >
            <UIcon
              name="i-lucide-folder-up"
              class="size-5"
            />
            {{ t('inventory.photoUploadFolder') }}
            <input
              type="file"
              class="sr-only"
              webkitdirectory
              multiple
              :disabled="busy"
              @change="onFiles"
            >
          </label>
        </div>
        <p
          v-else
          class="text-xs text-muted"
        >
          {{ t('inventory.photoReadOnly') }}
        </p>
        <div
          v-if="busy && status"
          class="flex flex-col gap-1"
          role="status"
        >
          <span class="text-xs text-muted">{{ status }}</span>
          <div class="h-2 overflow-hidden rounded bg-elevated">
            <div
              class="h-full bg-primary transition-all"
              :style="{ width: `${progress}%` }"
            />
          </div>
        </div>
        <p
          v-if="error"
          class="text-sm whitespace-pre-line text-error"
          role="alert"
        >
          {{ error }}
        </p>
        <InventoryPhotoStrip
          :photos="photos"
          :deletable="canEdit"
          :busy="busy"
          @delete="deletePhoto"
        />
        <p
          v-if="!photos.length && !busy"
          class="text-sm text-muted"
        >
          {{ t('inventory.photoCount', { count: 0 }) }}
        </p>
      </div>
    </template>
  </CommonModal>
</template>
