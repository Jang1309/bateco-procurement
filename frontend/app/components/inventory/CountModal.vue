<script setup lang="ts">
import { useTranslation } from 'i18next-vue'
import { computed, reactive, ref, watch } from 'vue'
import { SELECT_EMPTY, fromSelectValue, toSelectValue } from '~/utils/selectEmpty'
import {
  chemicalCountFields,
  equipmentCountFields,
  type LineField,
  linePayload,
  stripBookFields
} from '~/utils/inventoryLines'
import { getApiErrorDisplay, getApiFieldErrors, getApiMessage, getApiStatus } from '~/utils/response'
import { prepareInventoryPhoto } from '~/utils/inventoryPhoto'
import {
  chemicalFormFields,
  equipmentFormFields
} from '~/utils/inventoryLines'
import {
  type FieldErrors,
  fieldLabels,
  hasErrors,
  otherFieldErrors,
  serverFieldErrors,
  validateLineForm
} from '~/utils/inventoryValidation'

interface CountPhoto {
  id: number
  original_name: string
  mime_type: string
  file_size: number
}

interface CountLine {
  id: number
  status: string
  version: number
  item_name: string
  bravo_item_code?: string | null
  batch_no?: string | null
  serial_no?: string | null
  attachments?: CountPhoto[]
  [key: string]: unknown
}

/**
 * Form kiểm đếm một dòng, mở từ nút Kiểm đếm trên lưới.
 * Luôn đọc lại dòng từ server khi mở để có version và ảnh mới nhất. Không bao giờ hiển thị số sổ sách.
 */
const props = defineProps<{
  open: boolean
  kind: 'chemical' | 'equipment'
  lineId: number | null
  lookups: Record<string, Array<{ id: number, name: string, code?: string }>>
}>()

const emit = defineEmits<{
  'update:open': [value: boolean]
  /** Dòng đã đổi (số đếm, trạng thái hoặc ảnh): trang cha tải lại lưới và tiến độ. */
  'changed': []
}>()

const { t } = useTranslation()
const { $api } = useNuxtApp()
const auth = useAuth()
const toast = useToast()
const config = useRuntimeConfig()

const canSubmit = computed(() => auth.hasFunction('INVENTORY_SESSION', 'SUBMIT'))
const line = ref<CountLine | null>(null)
const form = reactive<Record<string, string>>({})
const loading = ref(false)
const loadError = ref('')
const saving = ref(false)
const photoProgress = ref(0)
const photoError = ref('')
const photoStatus = ref('')
const photoBusy = ref(false)
/** Có thay đổi trong lần mở này (vd. thêm ảnh) thì báo trang cha khi đóng. */
const dirty = ref(false)
const fieldErrors = ref<FieldErrors>({})
/** Giá trị form lúc tải dòng, để biết người dùng đã nhập/sửa chưa. */
const formSnapshot = ref('')

const path = computed(() => props.kind === 'equipment' ? 'equipment' : 'chemicals')
const fields = computed(() => props.kind === 'equipment' ? equipmentCountFields() : chemicalCountFields())
/** Cùng điều kiện với backend: dòng chờ đếm, đã đếm hoặc phải đếm lại thì được nhập số và thêm/xóa ảnh. */
const editable = computed(() => !!line.value && ['pending', 'counted', 'recount_required'].includes(line.value.status))
const busy = computed(() => saving.value || photoBusy.value)
/** Nhãn của mọi trường dòng hàng, để báo lỗi cả trường không có trên form kiểm đếm. */
const allLabels = computed(() => fieldLabels(props.kind === 'equipment' ? equipmentFormFields() : chemicalFormFields(), t))
const otherErrors = computed(() => otherFieldErrors(fieldErrors.value, fields.value.map(field => field.key), allLabels.value))

const formChanged = computed(() => !!line.value && JSON.stringify(form) !== formSnapshot.value)
/**
 * Nút Lưu chỉ hiện khi đã nhập/sửa. Ngoại lệ giữ vòng đời: dòng chờ đếm/phải đếm lại mà số liệu sẵn có
 * đã đủ (vd. xác nhận lại đúng số cũ) vẫn lưu được mà không phải sửa gì.
 */
const showSave = computed(() => {
  const current = line.value
  if (!current || !editable.value) return false
  if (formChanged.value) return true
  return current.status !== 'counted' && !hasErrors(validateLineForm(fields.value, form, t, { count: true }))
})
/** Gửi xác nhận gửi số đã lưu trên server, nên ẩn khi còn thay đổi chưa lưu để tránh gửi nhầm số cũ. */
const showSubmitLine = computed(() => !!line.value && canSubmit.value && line.value.status === 'counted' && !formChanged.value)
const showFooter = computed(() => !loading.value && (showSave.value || showSubmitLine.value))

function onInput(key: string) {
  if (fieldErrors.value[key]) {
    const next = { ...fieldErrors.value }
    Reflect.deleteProperty(next, key)
    fieldErrors.value = next
  }
}

/** Lỗi 422 hiện dưới trường; lỗi khác (quyền, trạng thái, mạng) hiện thông báo. */
function handleError(error: unknown) {
  if (getApiStatus(error) === 422 && getApiFieldErrors(error).length) {
    fieldErrors.value = { ...fieldErrors.value, ...serverFieldErrors(error) }
    return
  }
  notifyError(error)
}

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
  formSnapshot.value = JSON.stringify(form)
}

function lookupItems(field: LineField) {
  const excluded = new Set(field.excludeCodes ?? [])
  const rows = (props.lookups[field.lookup ?? ''] ?? []).filter(item => item.code == null || !excluded.has(item.code))
  return [{ label: '—', value: SELECT_EMPTY }, ...rows.map(item => ({ label: item.name, value: String(item.id) }))]
}

let loadToken = 0

async function load() {
  const id = props.lineId
  if (id == null) return
  const token = ++loadToken
  loading.value = true
  loadError.value = ''
  fieldErrors.value = {}
  line.value = null
  try {
    const response = await $api<{ data: CountLine }>(`/inventory/${path.value}/${id}`)
    if (token !== loadToken) return
    stripBookFields(response.data)
    line.value = response.data
    fillForm(line.value)
  } catch (error) {
    if (token === loadToken) loadError.value = getApiErrorDisplay(error)
  } finally {
    if (token === loadToken) loading.value = false
  }
}

function close() {
  emit('update:open', false)
}

watch(() => [props.open, props.lineId, props.kind] as const, ([open]) => {
  if (open) {
    dirty.value = false
    photoError.value = ''
    photoStatus.value = ''
    void load()
    return
  }
  // Đóng modal: báo trang cha một lần nếu đã có thay đổi.
  if (dirty.value) emit('changed')
  dirty.value = false
}, { immediate: true })

/** Chỉ làm mới ảnh của dòng, không gọi fillForm để giữ số liệu đang nhập dở. */
async function refreshPhotos() {
  if (!line.value) return
  try {
    const response = await $api<{ data: CountLine }>(`/inventory/${path.value}/${line.value.id}`)
    if (line.value) {
      line.value.attachments = response.data.attachments ?? []
      line.value.version = response.data.version
      line.value.status = response.data.status
    }
  } catch (error) {
    notifyError(error)
  }
}

function onPhotos(event: Event) {
  const input = event.target as HTMLInputElement
  const chosen = Array.from(input.files ?? [])
  // Xóa giá trị ngay để chọn lại cùng một ảnh vẫn kích hoạt sự kiện.
  input.value = ''
  if (chosen.length) void uploadPhotos(chosen)
}

async function uploadPhotos(files: File[]) {
  const current = line.value
  if (!current || photoBusy.value) return
  photoBusy.value = true
  photoError.value = ''
  const errors: string[] = []
  const url = `${config.public.apiBase}/inventory/${path.value}/${current.id}/attachments`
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
      try {
        await postPhoto(url, body)
        dirty.value = true
      } catch (error) {
        errors.push(`${original.name}: ${getApiErrorDisplay(error) || t('inventory.photoUploadFailed')}`)
      }
    }
    await refreshPhotos()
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

async function deletePhoto(id: number) {
  if (!line.value) return
  photoBusy.value = true
  try {
    await $api(`/inventory/attachments/${id}`, { method: 'DELETE' })
    dirty.value = true
    await refreshPhotos()
  } catch (error) {
    notifyError(error)
  } finally {
    photoBusy.value = false
  }
}

async function save() {
  const current = line.value
  if (!current || !showSave.value) return
  // Báo cùng lúc mọi trường thiếu hoặc sai, kèm tên trường, trước khi gửi lên server.
  fieldErrors.value = validateLineForm(fields.value, form, t, { count: true })
  if (hasErrors(fieldErrors.value)) return
  saving.value = true
  try {
    const response = await $api<{ message: string, data: CountLine }>(`/inventory/${path.value}/${current.id}/count`, {
      method: 'POST',
      body: { ...linePayload(fields.value, form), version: current.version }
    })
    toast.add({ title: getApiMessage(response), color: 'success', icon: 'i-lucide-check' })
    dirty.value = true
    close()
  } catch (error) {
    handleError(error)
    // 409: người khác vừa sửa dòng. Đọc lại để có version mới; số đang nhập dở sẽ được thay bằng dữ liệu mới nhất.
    if (getApiStatus(error) === 409) await load()
  } finally {
    saving.value = false
  }
}

async function submitLine() {
  const current = line.value
  if (!current || current.status !== 'counted') return
  fieldErrors.value = {}
  saving.value = true
  try {
    const response = await $api<{ message: string }>(`/inventory/${path.value}/${current.id}/submit`, {
      method: 'POST',
      body: { version: current.version }
    })
    toast.add({ title: getApiMessage(response), color: 'success', icon: 'i-lucide-check' })
    dirty.value = true
    close()
  } catch (error) {
    handleError(error)
    if (getApiStatus(error) === 409) await load()
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <CommonModal
    :open="open"
    :title="t('inventory.countTitle')"
    size="2xl"
    :dismissible="!busy"
    @update:open="(value: boolean) => emit('update:open', value)"
  >
    <template #body>
      <div
        v-if="loading"
        class="flex items-center justify-center gap-2 py-10 text-sm text-muted"
        role="status"
      >
        <UIcon
          name="i-lucide-loader-circle"
          class="size-5 animate-spin"
        />
        {{ t('inventory.countLoading') }}
      </div>
      <div
        v-else-if="loadError"
        class="flex flex-col items-start gap-3"
      >
        <UAlert
          color="error"
          variant="soft"
          icon="i-lucide-circle-alert"
          :description="loadError"
          class="w-full"
        />
        <UButton
          color="neutral"
          variant="soft"
          icon="i-lucide-refresh-cw"
          @click="load"
        >
          {{ t('inventory.retry') }}
        </UButton>
      </div>
      <form
        v-else-if="line"
        id="inventory-count-form"
        class="flex flex-col gap-4"
        @submit.prevent="save"
      >
        <p class="text-sm">
          <span class="font-medium text-highlighted">{{ line.item_name }}</span>
          <span class="text-muted"> · {{ [line.bravo_item_code, line.batch_no || line.serial_no].filter(Boolean).join(' · ') || '—' }}</span>
        </p>
        <UAlert
          v-if="!editable"
          color="neutral"
          variant="soft"
          icon="i-lucide-lock"
          :description="t('inventory.countLocked')"
        />
        <p
          v-if="editable"
          class="text-xs text-muted"
        >
          {{ t('inventory.requiredHint') }}
        </p>
        <UAlert
          v-if="hasErrors(fieldErrors)"
          color="error"
          variant="soft"
          icon="i-lucide-circle-alert"
          :title="t('inventory.validationCheckFields')"
        >
          <template
            v-if="otherErrors.length"
            #description
          >
            <p>{{ t('inventory.validationOtherFields') }}</p>
            <ul class="list-disc pl-5">
              <li
                v-for="message in otherErrors"
                :key="message"
              >
                {{ message }}
              </li>
            </ul>
          </template>
        </UAlert>
        <div class="grid gap-4 sm:grid-cols-2">
          <UFormField
            v-for="field in fields"
            :key="field.key"
            :label="t(field.labelKey)"
            :required="editable && (field.required || field.countRequired)"
            :error="fieldErrors[field.key]"
            :class="field.type === 'textarea' ? 'sm:col-span-2' : ''"
          >
            <UInput
              v-if="field.type === 'decimal'"
              v-model="form[field.key]"
              inputmode="decimal"
              autocomplete="off"
              class="w-full"
              :disabled="!editable"
              @update:model-value="onInput(field.key)"
            />
            <UInput
              v-else-if="field.type === 'date'"
              v-model="form[field.key]"
              type="date"
              class="w-full"
              :disabled="!editable"
              @update:model-value="onInput(field.key)"
            />
            <USelect
              v-else-if="field.type === 'lookup'"
              :model-value="toSelectValue(form[field.key])"
              :items="lookupItems(field)"
              value-key="value"
              class="w-full"
              :disabled="!editable"
              @update:model-value="form[field.key] = fromSelectValue($event); onInput(field.key)"
            />
            <UTextarea
              v-else-if="field.type === 'textarea'"
              v-model="form[field.key]"
              maxlength="4000"
              class="w-full"
              :disabled="!editable"
              @update:model-value="onInput(field.key)"
            />
            <UInput
              v-else
              v-model="form[field.key]"
              class="w-full"
              :disabled="!editable"
            />
          </UFormField>
        </div>

        <section
          class="flex flex-col gap-3 rounded-lg border border-default p-3"
          :aria-label="t('inventory.photoSection')"
        >
          <div class="flex items-center justify-between gap-2">
            <h3 class="text-sm font-medium">
              {{ t('inventory.photoSection') }}
            </h3>
            <span class="text-xs text-muted">{{ t('inventory.photoCount', { count: line.attachments?.length ?? 0 }) }}</span>
          </div>
          <div
            v-if="editable"
            class="grid grid-cols-2 gap-2"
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
          </div>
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
            :photos="line.attachments ?? []"
            :deletable="editable"
            :busy="photoBusy"
            @delete="deletePhoto"
          />
        </section>

        <p
          v-if="showSubmitLine"
          class="text-sm text-muted"
        >
          {{ t('inventory.countSubmitHint') }}
        </p>
      </form>
    </template>

    <template v-if="showFooter" #footer>
      <div class="flex w-full flex-wrap justify-end gap-2">
        <UButton
          v-if="showSubmitLine"
          icon="i-lucide-send"
          :loading="saving"
          :disabled="busy"
          @click="submitLine"
        >
          {{ t('inventory.submitLine') }}
        </UButton>
        <UButton
          v-if="showSave"
          type="submit"
          form="inventory-count-form"
          icon="i-lucide-save"
          :loading="saving"
          :disabled="busy || loading"
        >
          {{ t('common.save') }}
        </UButton>
      </div>
    </template>
  </CommonModal>
</template>
