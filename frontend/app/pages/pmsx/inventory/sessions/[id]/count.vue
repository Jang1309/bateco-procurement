<script setup lang="ts">
import { SELECT_EMPTY, fromSelectValue, toSelectValue } from '~/utils/selectEmpty'
import { useTranslation } from 'i18next-vue'
import { computed, onMounted, reactive, ref, watch } from 'vue'
import type { GridListResponse } from '~/composables/useAgGrid'
import {
  chemicalCountFields,
  equipmentCountFields,
  type LineField,
  linePayload,
  stripBookFields
} from '~/utils/inventoryLines'
import { getApiErrorDisplay, getApiMessage, getApiStatus } from '~/utils/response'
import { prepareInventoryPhoto } from '~/utils/inventoryPhoto'
import { fetchAllPages } from '~/utils/inventoryPaging'
import { hasSingleFileExtension } from '~/utils/uploadName'

definePageMeta({ layout: 'default', middleware: 'auth' })

interface CountPhoto {
  id: number
  original_name: string
  mime_type: string
  file_size: number
}

interface CountLine {
  id: number
  kind: 'chemical' | 'equipment'
  status: string
  version: number
  item_name: string
  bravo_item_code?: string | null
  batch_no?: string | null
  serial_no?: string | null
  attachments?: CountPhoto[]
  [key: string]: unknown
}

const { t } = useTranslation()
const { $api } = useNuxtApp()
const auth = useAuth()
const toast = useToast()
const route = useRoute()

const sessionId = computed(() => Number(route.params.id))
const canCount = computed(() => auth.hasFunction('INVENTORY_SESSION', 'COUNT'))
const canSubmit = computed(() => auth.hasFunction('INVENTORY_SESSION', 'SUBMIT'))
const kind = ref<'chemical' | 'equipment'>(route.query.kind === 'equipment' ? 'equipment' : 'chemical')
const search = ref('')
const lines = ref<CountLine[]>([])
const selectedId = ref<number | null>(route.query.line ? Number(route.query.line) : null)
const form = reactive<Record<string, string>>({})
const lookups = ref<Record<string, Array<{ id: number, name: string }>>>({})
const saving = ref(false)
const loading = ref(false)
const photoProgress = ref(0)
const photoError = ref('')
const photoStatus = ref('')
const photoBusy = ref(false)
const config = useRuntimeConfig()

useHead(() => ({ title: t('inventory.countTitle') }))

const fields = computed(() => kind.value === 'equipment' ? equipmentCountFields() : chemicalCountFields())
const filtered = computed(() => {
  const needle = search.value.trim().toLowerCase()
  if (!needle) return lines.value
  return lines.value.filter((row) => {
    const haystack = [row.bravo_item_code, row.item_name, row.batch_no, row.serial_no].join(' ').toLowerCase()
    return haystack.includes(needle)
  })
})
const selected = computed(() => lines.value.find(row => row.id === selectedId.value) ?? null)

function notifyError(error: unknown) {
  toast.add({
    title: getApiStatus(error) === 409 ? t('inventory.versionConflict') : getApiErrorDisplay(error),
    color: 'error',
    icon: 'i-lucide-circle-alert'
  })
}

function fillForm(row: CountLine | null) {
  for (const key of Object.keys(form)) Reflect.deleteProperty(form, key)
  for (const field of fields.value) {
    const value = row?.[field.key]
    form[field.key] = value == null ? '' : String(value)
  }
}

function lookupItems(field: LineField) {
  const rows = lookups.value[field.lookup ?? ''] ?? []
  return [{ label: '—', value: SELECT_EMPTY }, ...rows.map(item => ({ label: item.name, value: String(item.id) }))]
}

async function loadLookups() {
  const codes = ['PACKAGING_STATUS', 'LABEL_STATUS', 'CHEMICAL_APPEARANCE', 'EQUIPMENT_APPEARANCE', 'USAGE_STATUS', 'COMPLETENESS_STATUS']
  // Một request cho mọi nhóm: mỗi request đều phải qua xác thực và phân quyền.
  const response = await $api<{ data: Record<string, Array<{ id: number, name: string }>> }>('/inventory/lookups', {
    params: { types: codes.join(',') }
  })
  lookups.value = Object.fromEntries(codes.map(code => [code, response.data?.[code] ?? []]))
}

async function loadLines() {
  loading.value = true
  const path = kind.value === 'equipment' ? 'equipment' : 'chemicals'
  const lineKind = kind.value
  try {
    // Tải đủ mọi trang, song song theo lô (trước đây tuần tự và dừng ở 2.000 dòng).
    const rows = await fetchAllPages<CountLine>(async (page, perPage) => {
      const response = await $api<GridListResponse<CountLine>>(`/inventory/sessions/${sessionId.value}/${path}`, {
        params: { page, per_page: perPage }
      })
      const items = response.data.items ?? []
      return { items, total: response.data.pagination?.total ?? items.length }
    })
    const collected = rows.map((item) => {
      stripBookFields(item)
      return { ...item, kind: lineKind }
    })
    lines.value = collected
    if (selectedId.value == null || !collected.some(row => row.id === selectedId.value)) {
      selectedId.value = collected[0]?.id ?? null
    }
    fillForm(selected.value)
  } catch (error) {
    notifyError(error)
  } finally {
    loading.value = false
  }
}

/** Thay một dòng bằng dữ liệu server vừa trả về (đã gồm version, trạng thái, ảnh mới). */
function replaceLine(fresh: CountLine | undefined) {
  if (!fresh) return
  const index = lines.value.findIndex(row => row.id === fresh.id)
  if (index < 0) return
  stripBookFields(fresh)
  lines.value.splice(index, 1, { ...fresh, kind: kind.value })
}

function selectLine(id: number) {
  selectedId.value = id
  photoError.value = ''
  photoStatus.value = ''
  fillForm(lines.value.find(row => row.id === id) ?? null)
}

/** Dòng đang chờ đếm, đã đếm hoặc phải đếm lại thì người đếm được thêm/xóa ảnh (cùng điều kiện với backend). */
const photoEditable = computed(() => !!selected.value && ['pending', 'counted', 'recount_required'].includes(selected.value.status))

function onPhotos(event: Event) {
  const input = event.target as HTMLInputElement
  const chosen = Array.from(input.files ?? [])
  // Xóa giá trị ngay để chọn lại cùng một ảnh vẫn kích hoạt sự kiện.
  input.value = ''
  if (chosen.length) void uploadPhotos(chosen)
}

async function uploadPhotos(files: File[]) {
  const current = selected.value
  if (!current || photoBusy.value) return
  const invalid = files.find(file => !hasSingleFileExtension(file.name))
  if (invalid) {
    photoError.value = `${invalid.name}: ${t('uploads.invalidName')}`
    return
  }

  photoBusy.value = true
  photoError.value = ''
  const errors: string[] = []
  const path = `/inventory/${kind.value === 'equipment' ? 'equipment' : 'chemicals'}/${current.id}/attachments`
  try {
    for (const [index, original] of files.entries()) {
      photoStatus.value = t('inventory.photoUploadingCount', { current: index + 1, total: files.length })
      photoProgress.value = 0
      const prepared = await prepareInventoryPhoto(original)
      if (!prepared) {
        errors.push(`${original.name}: ${t('inventory.photoUnsupported')}`)
        continue
      }
      const body = new FormData()
      body.append('file', prepared, prepared.name)
      body.append('original_filename', original.name)
      try {
        await postPhoto(`${config.public.apiBase}${path}`, body)
      } catch (error) {
        errors.push(`${original.name}: ${getApiErrorDisplay(error) || t('inventory.photoUploadFailed')}`)
      }
    }
    await refreshPhotos(current.id)
  } finally {
    photoBusy.value = false
    photoProgress.value = 0
    photoStatus.value = ''
    photoError.value = errors.join('\n')
  }
}

function postPhoto(url: string, body: FormData) {
  return new Promise<void>((resolve, reject) => {
    const xhr = new XMLHttpRequest()
    xhr.open('POST', url)
    xhr.withCredentials = true
    xhr.setRequestHeader('Accept', 'application/json')
    if (auth.accessToken.value) xhr.setRequestHeader('Authorization', `Bearer ${auth.accessToken.value}`)
    xhr.upload.onprogress = (event) => {
      if (event.lengthComputable) photoProgress.value = Math.round((event.loaded / event.total) * 100)
    }
    xhr.onload = () => {
      if (xhr.status >= 200 && xhr.status < 300) {
        resolve()
        return
      }
      // Lỗi từ web server (vd. 413 quá dung lượng) có thể là HTML: không để JSON.parse làm treo spinner.
      try {
        reject(JSON.parse(xhr.responseText))
      } catch {
        reject({ message: t('inventory.photoUploadFailedStatus', { status: xhr.status }) })
      }
    }
    xhr.onerror = () => reject({ message: t('inventory.photoUploadFailed') })
    xhr.send(body)
  })
}

/** Chỉ làm mới danh sách ảnh của dòng, không gọi fillForm để giữ số liệu đang nhập dở. */
async function refreshPhotos(lineId: number) {
  try {
    const response = await $api<{ data: CountLine }>(`/inventory/${kind.value === 'equipment' ? 'equipment' : 'chemicals'}/${lineId}`)
    const row = lines.value.find(item => item.id === lineId)
    if (row) row.attachments = response.data.attachments ?? []
  } catch (error) {
    notifyError(error)
  }
}

async function deletePhoto(id: number) {
  const current = selected.value
  if (!current) return
  photoBusy.value = true
  try {
    await $api(`/inventory/attachments/${id}`, { method: 'DELETE' })
    await refreshPhotos(current.id)
  } catch (error) {
    notifyError(error)
  } finally {
    photoBusy.value = false
  }
}

async function save(next: boolean) {
  const current = selected.value
  if (!current) return
  saving.value = true
  try {
    const response = await $api<{ message: string, data: CountLine }>(`/inventory/${kind.value === 'equipment' ? 'equipment' : 'chemicals'}/${current.id}/count`, {
      method: 'POST',
      body: { ...linePayload(fields.value, form), version: current.version }
    })
    toast.add({ title: getApiMessage(response), color: 'success', icon: 'i-lucide-check' })
    const index = filtered.value.findIndex(row => row.id === current.id)
    const nextId = next ? (filtered.value[index + 1]?.id ?? current.id) : current.id
    // Chỉ thay dòng vừa lưu; tải lại cả đợt sau mỗi lần lưu làm đợt lớn rất chậm.
    replaceLine(response.data)
    if (nextId) selectLine(nextId)
  } catch (error) {
    notifyError(error)
  } finally {
    saving.value = false
  }
}

async function submitSelected() {
  const current = selected.value
  if (!current || current.status !== 'counted') return
  saving.value = true
  try {
    const response = await $api<{ message: string, data: CountLine }>(`/inventory/${kind.value === 'equipment' ? 'equipment' : 'chemicals'}/${current.id}/submit`, {
      method: 'POST',
      body: { version: current.version }
    })
    toast.add({ title: getApiMessage(response), color: 'success', icon: 'i-lucide-check' })
    replaceLine(response.data)
    selectLine(current.id)
  } catch (error) {
    notifyError(error)
  } finally {
    saving.value = false
  }
}

watch(kind, () => {
  selectedId.value = null
  loadLines()
})

onMounted(() => {
  if (!canCount.value) return
  loadLookups().catch(notifyError)
  loadLines()
})
</script>

<template>
  <div class="mx-auto flex w-full max-w-lg flex-col gap-4">
    <div>
      <NuxtLink
        class="text-sm text-primary"
        :to="`/pmsx/inventory/sessions/${sessionId}`"
      >
        {{ t('inventory.sessionDetail') }}
      </NuxtLink>
      <h1 class="mt-1 text-2xl font-semibold text-highlighted">
        {{ t('inventory.countTitle') }}
      </h1>
      <p class="mt-1 text-sm text-muted">
        {{ t('inventory.countHint') }}
      </p>
    </div>

    <UAlert
      v-if="!canCount"
      color="warning"
      variant="soft"
      icon="i-lucide-shield-off"
      :description="t('inventory.noSessionPermission')"
    />

    <template v-else>
      <UFormField :label="t('inventory.bookKind')">
        <USelect
          v-model="kind"
          :items="[
            { label: t('inventory.tabChemicals'), value: 'chemical' },
            { label: t('inventory.tabEquipment'), value: 'equipment' }
          ]"
          value-key="value"
        />
      </UFormField>
      <UInput
        v-model="search"
        icon="i-lucide-search"
        :placeholder="t('inventory.search')"
      />
      <div class="flex max-h-48 flex-col gap-2 overflow-y-auto">
        <button
          v-for="row in filtered"
          :key="row.id"
          type="button"
          class="rounded-lg border px-3 py-2 text-left text-sm"
          :class="row.id === selectedId ? 'border-primary text-primary' : 'border-default'"
          @click="selectLine(row.id)"
        >
          <span class="block font-medium">{{ row.item_name }}</span>
          <span class="text-muted">{{ row.bravo_item_code }} · {{ row.batch_no || row.serial_no }}</span>
        </button>
      </div>

      <form
        v-if="selected"
        class="flex flex-col gap-4"
        @submit.prevent="save(true)"
      >
        <UFormField
          v-for="field in fields"
          :key="field.key"
          :label="t(field.labelKey)"
        >
          <UInput
            v-if="field.type === 'decimal'"
            v-model="form[field.key]"
            inputmode="decimal"
            autocomplete="off"
          />
          <UInput
            v-else-if="field.type === 'date'"
            v-model="form[field.key]"
            type="date"
          />
          <USelect
            v-else-if="field.type === 'lookup'"
            :model-value="toSelectValue(form[field.key])"
            :items="lookupItems(field)"
            value-key="value"
            class="w-full"
            @update:model-value="form[field.key] = fromSelectValue($event)"
          />
          <UTextarea
            v-else-if="field.type === 'textarea'"
            v-model="form[field.key]"
            maxlength="4000"
          />
          <UInput
            v-else
            v-model="form[field.key]"
          />
        </UFormField>
        <section
          class="flex flex-col gap-3 rounded-lg border border-default p-3"
          :aria-label="t('inventory.photoSection')"
        >
          <div class="flex items-center justify-between gap-2">
            <h2 class="text-sm font-medium">
              {{ t('inventory.photoSection') }}
            </h2>
            <span class="text-xs text-muted">{{ t('inventory.photoCount', { count: selected.attachments?.length ?? 0 }) }}</span>
          </div>
          <div
            v-if="photoEditable"
            class="grid grid-cols-2 gap-2 sm:grid-cols-3"
          >
            <!-- Label bọc input: hoạt động ổn định trên iOS Safari và Android, không cần gọi click() bằng script. -->
            <label
              class="flex min-h-12 cursor-pointer items-center justify-center gap-2 rounded-md bg-primary px-3 text-sm font-medium text-inverted"
              :class="{ 'pointer-events-none opacity-60': photoBusy }"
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
                :disabled="photoBusy"
                @change="onPhotos"
              >
            </label>
            <label
              class="flex min-h-12 cursor-pointer items-center justify-center gap-2 rounded-md border border-default px-3 text-sm font-medium"
              :class="{ 'pointer-events-none opacity-60': photoBusy }"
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
                :disabled="photoBusy"
                @change="onPhotos"
              >
            </label>
            <label
              class="flex min-h-12 cursor-pointer items-center justify-center gap-2 rounded-md border border-default px-3 text-sm font-medium"
              :class="{ 'pointer-events-none opacity-60': photoBusy }"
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
                :disabled="photoBusy"
                @change="onPhotos"
              >
            </label>
          </div>
          <p
            v-else
            class="text-xs text-muted"
          >
            {{ t('inventory.photoLocked') }}
          </p>
          <div
            v-if="photoBusy"
            class="flex flex-col gap-1"
            role="status"
          >
            <span class="text-xs text-muted">{{ photoStatus || t('inventory.photoUploading') }}</span>
            <div class="h-2 overflow-hidden rounded bg-elevated">
              <div
                class="h-full bg-primary transition-all"
                :style="{ width: `${photoProgress}%` }"
              />
            </div>
          </div>
          <p
            v-if="photoError"
            class="text-sm whitespace-pre-line text-error"
          >
            {{ photoError }}
          </p>
          <InventoryPhotoStrip
            :photos="selected.attachments ?? []"
            :deletable="photoEditable"
            :busy="photoBusy"
            @delete="deletePhoto"
          />
        </section>
        <UButton
          type="submit"
          size="xl"
          block
          icon="i-lucide-save"
          :loading="saving || loading"
        >
          {{ t('inventory.saveAndNext') }}
        </UButton>
        <template v-if="canSubmit && selected.status === 'counted'">
          <p class="text-sm text-muted">
            {{ t('inventory.countSubmitHint') }}
          </p>
          <UButton
            type="button"
            size="xl"
            block
            color="neutral"
            variant="soft"
            icon="i-lucide-send"
            :loading="saving"
            :disabled="loading"
            @click="submitSelected"
          >
            {{ t('inventory.submitLine') }}
          </UButton>
        </template>
      </form>
    </template>
  </div>
</template>
