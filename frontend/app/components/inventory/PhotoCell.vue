<script setup lang="ts">
import type { ICellRendererParams } from 'ag-grid-community'
import { useTranslation } from 'i18next-vue'
import { computed } from 'vue'
import { takeInputFiles } from '~/utils/inventoryPhotoUpload'

interface PhotoRow {
  id: number
  attachments?: Array<{ id: number }>
}

interface InventoryPhotoCellParams {
  canUpload: (row: PhotoRow) => boolean
  isBusy: (row: PhotoRow) => boolean
  onView: (row: PhotoRow) => void
  onFiles: (row: PhotoRow, files: File[]) => void
}

/** Ô "Hình ảnh" trên lưới kiểm kê: chưa có ảnh thì chụp/tải ngay, đã có ảnh thì mở modal xem. */
const props = defineProps<{ params: ICellRendererParams<PhotoRow> & InventoryPhotoCellParams }>()

const { t } = useTranslation()
const row = computed(() => props.params.data)
const count = computed(() => row.value?.attachments?.length ?? 0)
const busy = computed(() => !!row.value && props.params.isBusy(row.value))
const canUpload = computed(() => !!row.value && props.params.canUpload(row.value))

function onChange(event: Event) {
  const files = takeInputFiles(event)
  if (row.value && files.length) props.params.onFiles(row.value, files)
}
</script>

<template>
  <div
    v-if="row"
    class="flex h-full items-center gap-1"
  >
    <UIcon
      v-if="busy"
      name="i-lucide-loader-circle"
      class="size-4 animate-spin text-muted"
      :aria-label="t('inventory.photoUploading')"
    />
    <UButton
      v-else-if="count > 0"
      size="xs"
      color="neutral"
      variant="soft"
      icon="i-lucide-images"
      @click="params.onView(row)"
    >
      {{ t('inventory.photoView', { count }) }}
    </UButton>
    <template v-else-if="canUpload">
      <!-- Label bọc input: hoạt động ổn định trên iOS Safari và Android. -->
      <label
        class="inline-flex h-6 cursor-pointer items-center gap-1 rounded-md bg-primary px-2 text-xs font-medium text-inverted"
        :title="t('inventory.photoCapture')"
      >
        <UIcon
          name="i-lucide-camera"
          class="size-3.5"
        />
        {{ t('inventory.photoCapture') }}
        <input
          type="file"
          class="sr-only"
          accept="image/*"
          capture="environment"
          @change="onChange"
        >
      </label>
      <label
        class="inline-flex h-6 cursor-pointer items-center gap-1 rounded-md border border-default px-2 text-xs font-medium"
        :title="t('inventory.photoUpload')"
      >
        <UIcon
          name="i-lucide-image-up"
          class="size-3.5"
        />
        {{ t('inventory.photoUploadShort') }}
        <input
          type="file"
          class="sr-only"
          accept="image/jpeg,image/png,image/webp"
          multiple
          @change="onChange"
        >
      </label>
    </template>
    <span
      v-else
      class="text-muted"
    >—</span>
  </div>
</template>
