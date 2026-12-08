<script setup lang="ts">
import { useTranslation } from 'i18next-vue'
import { computed, ref, watch } from 'vue'

interface StripPhoto {
  id: number
  original_name: string
}

const props = withDefaults(defineProps<{
  photos: StripPhoto[]
  /** Hiện nút xóa trên từng ảnh. Backend vẫn tự kiểm tra quyền và trạng thái dòng. */
  deletable?: boolean
  busy?: boolean
}>(), {
  deletable: false,
  busy: false
})

const emit = defineEmits<{ delete: [id: number] }>()

const { t } = useTranslation()
const config = useRuntimeConfig()
const active = ref<number | null>(null)
const zoomed = ref(false)
const current = computed(() => (active.value == null ? null : props.photos[active.value] ?? null))

function src(id: number) {
  return `${config.public.apiBase}/inventory/attachments/${id}/download`
}

function open(index: number) {
  active.value = index
  zoomed.value = false
}

function step(delta: number) {
  if (active.value == null) return
  const next = active.value + delta
  if (next < 0 || next >= props.photos.length) return
  active.value = next
  zoomed.value = false
}

function remove(id: number) {
  if (!window.confirm(t('inventory.photoDeleteConfirm'))) return
  active.value = null
  emit('delete', id)
}

// Danh sách đổi (xóa, tải thêm) thì đóng ảnh đang xem nếu nó không còn.
watch(() => props.photos.length, () => {
  if (active.value != null && active.value >= props.photos.length) active.value = null
})
</script>

<template>
  <div>
    <ul
      v-if="photos.length"
      class="grid grid-cols-3 gap-2 sm:grid-cols-4"
    >
      <li
        v-for="(photo, index) in photos"
        :key="photo.id"
        class="relative"
      >
        <button
          type="button"
          class="block w-full overflow-hidden rounded-md border border-default"
          :aria-label="t('inventory.photoOpen', { name: photo.original_name })"
          @click="open(index)"
        >
          <img
            :src="src(photo.id)"
            :alt="photo.original_name"
            loading="lazy"
            class="aspect-square w-full object-cover"
          >
        </button>
        <UButton
          v-if="deletable"
          class="absolute top-1 right-1"
          size="xs"
          color="error"
          variant="solid"
          icon="i-lucide-trash-2"
          :disabled="busy"
          :aria-label="t('inventory.photoDelete')"
          @click="remove(photo.id)"
        />
      </li>
    </ul>

    <CommonModal
      :open="current !== null"
      :title="current?.original_name"
      size="full"
      dismissible
      @update:open="(value: boolean) => { if (!value) active = null }"
    >
      <template #body>
        <div
          v-if="current"
          class="flex flex-col gap-3"
        >
          <div
            class="max-h-[70vh] overflow-auto rounded-md bg-elevated"
            :class="zoomed ? 'cursor-zoom-out' : 'cursor-zoom-in'"
            @click="zoomed = !zoomed"
          >
            <img
              :src="src(current.id)"
              :alt="current.original_name"
              class="mx-auto"
              :class="zoomed ? 'w-[250%] max-w-none' : 'max-h-[70vh] max-w-full object-contain'"
            >
          </div>
          <div class="flex flex-wrap items-center gap-2">
            <span class="text-sm text-muted">{{ t('inventory.galleryPosition', { current: (active ?? 0) + 1, total: photos.length }) }}</span>
            <UButton
              color="neutral"
              variant="outline"
              icon="i-lucide-chevron-left"
              :disabled="active === 0"
              :aria-label="t('inventory.galleryPrevious')"
              @click="step(-1)"
            />
            <UButton
              color="neutral"
              variant="outline"
              icon="i-lucide-chevron-right"
              :disabled="active === photos.length - 1"
              :aria-label="t('inventory.galleryNext')"
              @click="step(1)"
            />
            <UButton
              color="neutral"
              variant="outline"
              :icon="zoomed ? 'i-lucide-zoom-out' : 'i-lucide-zoom-in'"
              @click="zoomed = !zoomed"
            >
              {{ zoomed ? t('inventory.galleryZoomOut') : t('inventory.galleryZoom') }}
            </UButton>
            <UButton
              color="neutral"
              variant="outline"
              icon="i-lucide-download"
              :to="src(current.id)"
              external
              target="_blank"
            >
              {{ t('inventory.galleryDownload') }}
            </UButton>
            <UButton
              v-if="deletable"
              color="error"
              variant="soft"
              icon="i-lucide-trash-2"
              :disabled="busy"
              @click="remove(current.id)"
            >
              {{ t('inventory.photoDelete') }}
            </UButton>
          </div>
        </div>
      </template>
    </CommonModal>
  </div>
</template>
