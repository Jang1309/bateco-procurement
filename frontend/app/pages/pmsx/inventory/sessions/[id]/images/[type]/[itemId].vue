<script setup lang="ts">
import { useTranslation } from 'i18next-vue'
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { getApiStatus } from '~/utils/response'

definePageMeta({ layout: 'default', middleware: 'auth' })

interface GalleryPhoto {
  id: number
  original_name: string
  mime_type: string
  file_size: number
  description: string | null
  uploaded_at: string | null
  uploaded_by: string | null
}

interface Gallery {
  session_id: number
  session_code: string
  session_name: string
  warehouse_name: string
  item_type: 'chemical' | 'equipment'
  item_id: number
  bravo_item_code: string | null
  item_name: string
  batch_no: string | null
  model_no: string | null
  serial_no: string | null
  attachments: GalleryPhoto[]
}

const { t } = useTranslation()
const { $api } = useNuxtApp()
const config = useRuntimeConfig()
const route = useRoute()

const sessionId = computed(() => String(route.params.id ?? ''))
const kind = computed(() => String(route.params.type ?? ''))
const itemId = computed(() => String(route.params.itemId ?? ''))
const gallery = ref<Gallery | null>(null)
const loading = ref(true)
const failed = ref(false)
const active = ref(0)
const open = ref(false)
const zoomed = ref(false)

const photos = computed(() => gallery.value?.attachments ?? [])
const current = computed(() => photos.value[active.value] ?? null)

function fileUrl(id: number) {
  return `${config.public.apiBase}/inventory/sessions/${sessionId.value}/images/${kind.value}/${itemId.value}/attachments/${id}`
}

function sizeLabel(bytes: number) {
  if (bytes < 1024) return `${bytes} B`
  if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`
}

async function load() {
  loading.value = true
  failed.value = false
  gallery.value = null
  active.value = 0
  if (kind.value !== 'chemical' && kind.value !== 'equipment') {
    loading.value = false
    failed.value = true
    return
  }
  try {
    const response = await $api<{ data: Gallery }>(`/inventory/sessions/${sessionId.value}/images/${kind.value}/${itemId.value}`)
    gallery.value = response.data
  } catch (error) {
    failed.value = getApiStatus(error) !== undefined
  } finally {
    loading.value = false
  }
}

function show(index: number) {
  active.value = index
  zoomed.value = false
  open.value = true
}

function step(delta: number) {
  const next = active.value + delta
  if (next < 0 || next >= photos.value.length) return
  active.value = next
  zoomed.value = false
}

function onKey(event: KeyboardEvent) {
  if (!open.value) return
  if (event.key === 'ArrowLeft') step(-1)
  if (event.key === 'ArrowRight') step(1)
  if (event.key === 'Escape') open.value = false
}

watch(() => route.fullPath, () => {
  void load()
})

onMounted(() => {
  window.addEventListener('keydown', onKey)
  void load()
})

onUnmounted(() => {
  window.removeEventListener('keydown', onKey)
})

useHead(() => ({ title: gallery.value?.item_name || t('inventory.galleryTitle') }))
</script>

<template>
  <main class="mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 py-6 sm:px-6">
    <header class="flex flex-col gap-2">
      <p class="text-sm text-muted">
        {{ gallery?.session_code }}
        <span v-if="gallery?.warehouse_name"> · {{ gallery.warehouse_name }}</span>
      </p>
      <h1 class="text-2xl font-semibold tracking-tight">
        {{ gallery?.session_name || t('inventory.galleryTitle') }}
      </h1>
      <p
        v-if="gallery"
        class="text-lg"
      >
        {{ gallery.item_name }}
      </p>
      <p
        v-if="gallery"
        class="text-sm text-muted"
      >
        {{ gallery.item_type === 'equipment' ? t('inventory.galleryEquipment') : t('inventory.galleryChemical') }}
        <span v-if="gallery.bravo_item_code"> · {{ gallery.bravo_item_code }}</span>
        <span v-if="gallery.batch_no"> · {{ t('inventory.galleryBatch') }} {{ gallery.batch_no }}</span>
        <span v-if="gallery.model_no"> · {{ t('inventory.galleryModel') }} {{ gallery.model_no }}</span>
        <span v-if="gallery.serial_no"> · {{ t('inventory.gallerySerial') }} {{ gallery.serial_no }}</span>
      </p>
    </header>

    <p
      v-if="loading"
      class="text-sm text-muted"
    >
      {{ t('inventory.galleryLoading') }}
    </p>
    <p
      v-else-if="failed"
      class="text-sm text-error"
    >
      {{ t('inventory.galleryError') }}
    </p>
    <p
      v-else-if="photos.length === 0"
      class="text-sm text-muted"
    >
      {{ t('inventory.galleryEmpty') }}
    </p>

    <ul
      v-else
      class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4"
    >
      <li
        v-for="(photo, index) in photos"
        :key="photo.id"
      >
        <button
          type="button"
          class="flex w-full flex-col gap-2 rounded-lg border border-default bg-default p-2 text-left"
          @click="show(index)"
        >
          <img
            :src="fileUrl(photo.id)"
            :alt="photo.original_name"
            loading="lazy"
            class="aspect-square w-full rounded object-cover"
          >
          <span class="truncate text-xs">{{ photo.original_name }}</span>
        </button>
      </li>
    </ul>

    <CommonModal
      v-model:open="open"
      :title="current?.original_name"
      size="full"
      dismissible
    >
      <template #content>
        <div
          v-if="current"
          class="flex flex-col gap-3"
        >
          <div class="overflow-auto">
            <img
              :src="fileUrl(current.id)"
              :alt="current.original_name"
              class="mx-auto max-h-[70vh] max-w-full object-contain transition-transform"
              :class="zoomed ? 'scale-150' : 'scale-100'"
            >
          </div>
          <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
            <span>{{ t('inventory.galleryPosition', { current: active + 1, total: photos.length }) }}</span>
            <span
              v-if="current.uploaded_at"
              class="text-muted"
            >
              {{ t('inventory.galleryUploaded') }}: {{ current.uploaded_at }}
              <template v-if="current.uploaded_by"> · {{ current.uploaded_by }}</template>
            </span>
            <span class="text-muted">{{ sizeLabel(current.file_size) }}</span>
          </div>
          <div class="flex flex-wrap gap-2">
            <UButton
              color="neutral"
              variant="outline"
              :disabled="active === 0"
              @click="step(-1)"
            >
              {{ t('inventory.galleryPrevious') }}
            </UButton>
            <UButton
              color="neutral"
              variant="outline"
              :disabled="active >= photos.length - 1"
              @click="step(1)"
            >
              {{ t('inventory.galleryNext') }}
            </UButton>
            <UButton
              color="neutral"
              variant="outline"
              @click="zoomed = !zoomed"
            >
              {{ zoomed ? t('inventory.galleryZoomOut') : t('inventory.galleryZoom') }}
            </UButton>
            <a
              :href="fileUrl(current.id)"
              :download="current.original_name"
              class="inline-flex items-center rounded-md bg-primary px-3 py-1.5 text-sm font-medium text-white"
            >
              {{ t('inventory.galleryDownload') }}
            </a>
          </div>
        </div>
      </template>
    </CommonModal>
  </main>
</template>
