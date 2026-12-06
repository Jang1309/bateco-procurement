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
const photoPreview = ref('')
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
  const entries = await Promise.all(codes.map(async (code) => {
    const response = await $api<GridListResponse<{ id: number, name: string }>>(`/inventory/lookups/${code}`, {
      params: { page: 1, per_page: 200 }
    })
    return [code, response.data.items ?? []] as const
  }))
  lookups.value = Object.fromEntries(entries)
}

async function loadLines() {
  loading.value = true
  const path = kind.value === 'equipment' ? 'equipment' : 'chemicals'
  const collected: CountLine[] = []
  let page = 1
  let total = 0
  try {
    do {
      const response = await $api<GridListResponse<CountLine>>(`/inventory/sessions/${sessionId.value}/${path}`, {
        params: { page, per_page: 100 }
      })
      const items = response.data.items ?? []
      for (const item of items) {
        stripBookFields(item)
        collected.push({ ...item, kind: kind.value })
      }
      total = response.data.pagination?.total ?? collected.length
      page += 1
    } while (collected.length < total && page <= 20)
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

function selectLine(id: number) {
  selectedId.value = id
  photoError.value = ''
  if (photoPreview.value) URL.revokeObjectURL(photoPreview.value)
  photoPreview.value = ''
  fillForm(lines.value.find(row => row.id === id) ?? null)
}

function onPhoto(event: Event) {
  photoError.value = ''
  const input = event.target as HTMLInputElement
  const chosen = input.files?.[0]
  if (!chosen) return
  if (!['image/jpeg', 'image/png', 'image/webp'].includes(chosen.type)) {
    photoError.value = t('inventory.photoUnsupported')
    input.value = ''
    return
  }
  if (photoPreview.value) URL.revokeObjectURL(photoPreview.value)
  photoPreview.value = URL.createObjectURL(chosen)
  uploadPhoto(chosen).finally(() => {
    input.value = ''
  })
}

async function uploadPhoto(chosen: File) {
  const current = selected.value
  if (!current) return
  photoProgress.value = 0
  const body = new FormData()
  body.append('file', chosen)
  const path = `/inventory/${kind.value === 'equipment' ? 'equipment' : 'chemicals'}/${current.id}/attachments`
  try {
    await postPhoto(`${config.public.apiBase}${path}`, body)
    photoProgress.value = 100
    await loadLines()
  } catch (error) {
    photoError.value = getApiErrorDisplay(error)
  } finally {
    photoProgress.value = 0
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
      if (xhr.status >= 200 && xhr.status < 300) resolve()
      else reject(xhr.responseText ? JSON.parse(xhr.responseText) : xhr)
    }
    xhr.onerror = () => reject(new Error(t('inventory.importFailed')))
    xhr.send(body)
  })
}

async function deletePhoto(id: number) {
  try {
    await $api(`/inventory/attachments/${id}`, { method: 'DELETE' })
    await loadLines()
  } catch (error) {
    notifyError(error)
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
    await loadLines()
    if (nextId) selectLine(nextId)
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
        <div
          v-if="['pending', 'counted', 'recount_required'].includes(selected.status)"
          class="flex flex-col gap-2"
        >
          <label class="text-sm font-medium">{{ t('inventory.photoChoose') }}</label>
          <input
            type="file"
            accept="image/jpeg,image/png,image/webp"
            capture="environment"
            @change="onPhoto"
          >
          <p
            v-if="photoError"
            class="text-sm text-error"
          >
            {{ photoError }}
          </p>
          <img
            v-if="photoPreview"
            :src="photoPreview"
            alt=""
            class="h-24 w-24 rounded object-cover"
          >
          <div
            v-if="photoProgress > 0"
            class="h-2 overflow-hidden rounded bg-elevated"
          >
            <div
              class="h-full bg-primary"
              :style="{ width: `${photoProgress}%` }"
            />
          </div>
          <div class="flex flex-wrap gap-2">
            <figure
              v-for="photo in selected.attachments ?? []"
              :key="photo.id"
              class="flex w-24 flex-col gap-1"
            >
              <img
                :src="`${config.public.apiBase}/inventory/attachments/${photo.id}/download`"
                :alt="photo.original_name"
                class="h-24 w-24 rounded object-cover"
              >
              <button
                type="button"
                class="text-xs text-error"
                @click="deletePhoto(photo.id)"
              >
                {{ t('inventory.photoDelete') }}
              </button>
            </figure>
          </div>
        </div>
        <UButton
          type="submit"
          size="xl"
          block
          icon="i-lucide-save"
          :loading="saving || loading"
        >
          {{ t('inventory.saveAndNext') }}
        </UButton>
      </form>
    </template>
  </div>
</template>
