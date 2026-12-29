<script setup lang="ts" generic="T extends { id: number }">
import { useDebounceFn } from '@vueuse/core'
import { useTranslation } from 'i18next-vue'

/** Select that searches a large Bravo catalogue (first 50 matches). The model is the whole row. */
const props = defineProps<{
  url: string
  /** Text in the closed field */
  display: (row: T) => string
  /** Text in the dropdown */
  option: (row: T) => { label: string, code?: string, description?: string }
  placeholder?: string
  invalid?: boolean
  clear?: boolean
}>()
const model = defineModel<T | null>({ default: null })

const { $api } = useNuxtApp()
const { t } = useTranslation()

const rows = shallowRef<T[]>([])
const term = ref('')
const loading = ref(false)
const failed = ref(false)
let seq = 0
/** Page size of every catalogue endpoint: a full page means there may be more matches. */
const PAGE_SIZE = 50

async function load() {
  const current = ++seq
  loading.value = true
  try {
    const res = await $api<{ data: T[] | { items: T[] } }>(props.url, { params: { q: term.value.trim() || undefined } })
    if (current !== seq) return
    rows.value = Array.isArray(res.data) ? res.data : res.data.items
    failed.value = false
  } catch {
    if (current !== seq) return
    rows.value = []
    failed.value = true
  } finally {
    if (current === seq) loading.value = false
  }
}

const loadDebounced = useDebounceFn(load, 300)
watch(term, () => loadDebounced())

const items = computed(() => rows.value.map(row => ({ value: row.id, ...props.option(row) })))

function onOpen(open: boolean) {
  if (open && (!rows.value.length || failed.value)) void load()
}

function onSelect(id: unknown) {
  model.value = id == null ? null : rows.value.find(row => row.id === id) ?? model.value
}
</script>

<template>
  <USelectMenu
    v-model:search-term="term"
    :model-value="model?.id"
    :items="items"
    value-key="value"
    ignore-filter
    :clear="clear"
    :placeholder="placeholder"
    :color="invalid ? 'error' : undefined"
    :highlight="invalid"
    :search-input="{ placeholder: t('purchaseOrder.form.searchPlaceholder'), icon: 'i-lucide-search', loading }"
    :ui="{ content: 'po-dropdown app-scroll w-[max(var(--reka-combobox-trigger-width),min(28rem,92vw))]' }"
    class="w-full"
    @update:open="onOpen"
    @update:model-value="onSelect"
  >
    <template v-if="model" #default>
      <span class="truncate" :title="display(model)">{{ display(model) }}</span>
    </template>

    <template #item-label="{ item }">
      <span class="line-clamp-2 font-medium whitespace-normal text-highlighted">{{ item.label }}</span>
    </template>
    <template #item-description="{ item }">
      <span class="line-clamp-2 text-xs whitespace-normal">
        <span v-if="item.code" class="font-medium text-toned tabular-nums">{{ item.code }}</span>
        <template v-if="item.code && item.description"> · </template>{{ item.description }}
      </span>
    </template>

    <template #empty>
      <div v-if="loading" class="flex flex-col gap-3 p-1" :aria-label="t('purchaseOrder.form.searching')">
        <div v-for="i in 4" :key="i" class="flex flex-col gap-1.5">
          <USkeleton class="h-4 w-3/4" />
          <USkeleton class="h-3 w-1/3" />
        </div>
      </div>
      <div v-else class="flex flex-col items-center gap-2 py-6">
        <UIcon :name="failed ? 'i-lucide-circle-alert' : 'i-lucide-search-x'" class="size-5 text-dimmed" />
        {{ failed ? t('common.loadErrorTitle') : t('purchaseOrder.form.noResult') }}
      </div>
    </template>

    <template #content-bottom>
      <p v-if="rows.length >= PAGE_SIZE" class="border-t border-default px-3 py-2 text-xs text-muted">
        {{ t('purchaseOrder.form.moreResults', { n: PAGE_SIZE }) }}
      </p>
    </template>
  </USelectMenu>
</template>
