<script setup lang="ts">
import { computed } from 'vue'
import type { CommandPaletteGroup } from '@nuxt/ui'

const DEFAULT_UI = {
  root: 'flex h-full min-h-0 flex-col divide-y divide-default',
  input: 'shrink-0',
  content: 'relative flex min-h-0 flex-1 flex-col overflow-hidden',
  viewport: 'relative min-h-0 flex-1 overflow-y-auto scroll-py-1',
  itemLabel: 'truncate space-x-1 text-default',
  itemLabelBase: 'font-medium text-default'
}

const props = withDefaults(defineProps<{
  modelValue?: unknown
  groups: CommandPaletteGroup[]
  loading?: boolean
  multiple?: boolean
  placeholder?: string
  searchTerm?: string
  valueKey?: string
  labelKey?: string
  fuse?: Record<string, unknown>
  ui?: Record<string, unknown>
}>(), {
  modelValue: undefined,
  loading: false,
  multiple: false,
  placeholder: '',
  searchTerm: '',
  valueKey: 'value',
  labelKey: 'label',
  fuse: () => ({ resultLimit: 500 })
})

const emit = defineEmits<{
  'update:modelValue': [value: unknown]
  'update:searchTerm': [value: string]
}>()

const resolvedUi = computed(() => ({ ...DEFAULT_UI, ...(props.ui ?? {}) }))
</script>

<template>
  <UCommandPalette
    :multiple="multiple"
    :value-key="valueKey"
    :label-key="labelKey"
    :model-value="modelValue as any"
    :groups="groups as any"
    :close="false"
    :autofocus="true"
    :placeholder="placeholder"
    :loading="loading"
    :fuse="fuse"
    :search-term="searchTerm"
    :ui="resolvedUi"
    @update:search-term="(st: unknown) => emit('update:searchTerm', String(st ?? ''))"
    @update:model-value="(v: unknown) => emit('update:modelValue', v)"
  >
    <template v-if="$slots['item-label']" #item-label="slotProps">
      <slot name="item-label" v-bind="slotProps" />
    </template>
  </UCommandPalette>
</template>
