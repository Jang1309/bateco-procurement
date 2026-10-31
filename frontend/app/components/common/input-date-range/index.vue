<script setup lang="ts">
import { computed, useTemplateRef } from 'vue'
import { useMediaQuery } from '@vueuse/core'
import { useTranslation } from 'i18next-vue'

const model = defineModel<any>({ default: null })

const props = withDefaults(defineProps<{
  disabled?: boolean
  numberOfMonths?: number
}>(), {
  disabled: false
})

const { t } = useTranslation()
const inputDate = useTemplateRef<{ inputsRef?: Array<{ $el?: HTMLElement }> }>('inputDate')

const isLargeScreen = useMediaQuery('(min-width: 1024px)')
const isShortViewport = useMediaQuery('(max-height: 560px)')
const isCompact = computed(() => !isLargeScreen.value || isShortViewport.value)

const resolvedMonths = computed(() => {
  if (props.numberOfMonths != null) return props.numberOfMonths
  return isCompact.value ? 1 : 2
})

const calendarSize = computed(() => (isCompact.value ? 'xs' as const : 'md' as const))

const calendarUi = computed(() => {
  if (!isCompact.value) return undefined
  if (isShortViewport.value) {
    return {
      header: 'gap-0',
      body: 'space-y-0.5 pt-0.5',
      headingLabel: 'text-[10px] p-0.5',
      headCell: 'text-[9px] leading-none py-0',
      cell: 'text-[10px]',
      cellTrigger: '!size-5 !m-0'
    }
  }
  return {
    body: 'space-y-1 pt-1',
    cellTrigger: '!size-6 !m-px'
  }
})

const calendarReference = computed(() => inputDate.value?.inputsRef?.[0]?.$el)

const popoverContent = {
  side: 'bottom' as const,
  align: 'start' as const,
  sideOffset: 4,
  collisionPadding: 8,
  avoidCollisions: true,
  sticky: 'partial' as const,
  updatePositionStrategy: 'always' as const
}
</script>

<template>
  <UInputDate
    ref="inputDate"
    v-model="model"
    range
    :disabled="props.disabled"
    class="min-w-0 w-full"
    :ui="{
      base: 'min-w-0 max-w-full overflow-x-auto'
    }"
  >
    <template #trailing>
      <UPopover
        :reference="calendarReference"
        :content="popoverContent"
        :ui="{
          content: 'w-max max-w-[calc(100vw-1rem)] overflow-hidden rounded-2xl p-0 shadow-lg ring-0'
        }"
      >
        <UButton
          color="neutral"
          variant="link"
          size="sm"
          icon="i-lucide-calendar"
          :disabled="props.disabled"
          :aria-label="t('quotation.pickDateRange')"
          class="px-0"
        />
        <template #content>
          <UCalendar
            v-model="model"
            range
            class="p-2"
            :size="calendarSize"
            :ui="calendarUi"
            :number-of-months="resolvedMonths"
            :disabled="props.disabled"
          />
        </template>
      </UPopover>
    </template>
  </UInputDate>
</template>
