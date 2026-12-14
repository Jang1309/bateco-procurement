<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import './modal.page.css'

type ModalSize = 'sm' | 'md' | 'lg' | 'xl' | '2xl' | '5xl' | 'full' | 'fullscreen'

const open = defineModel<boolean>('open', { required: true })
const emit = defineEmits<{ closed: [] }>()

const props = withDefaults(defineProps<{
  title?: string
  size?: ModalSize
  fullscreen?: boolean
  dismissible?: boolean
  showClose?: boolean
  closeOnlyByUser?: boolean
  ui?: Record<string, string>
  content?: Record<string, unknown>
}>(), {
  title: '',
  size: 'lg',
  dismissible: false,
  showClose: true,
  closeOnlyByUser: false
})

const isFullscreen = computed(() => props.fullscreen === true || props.size === 'fullscreen')
const displayOpen = ref(false)
const preventProgrammaticClose = computed(
  () => props.closeOnlyByUser || isFullscreen.value
)

watch(
  () => open.value,
  (next) => {
    if (!preventProgrammaticClose.value) {
      displayOpen.value = !!next
      return
    }
    if (next) {
      displayOpen.value = true
      return
    }
    if (displayOpen.value) {
      void nextTick(() => {
        if (!open.value && displayOpen.value) {
          open.value = true
        }
      })
    } else {
      displayOpen.value = false
    }
  },
  { immediate: true }
)

function onDisplayOpenUpdate(next: boolean) {
  if (next === displayOpen.value) return
  displayOpen.value = next
  open.value = next
}

function closeFromUser() {
  onDisplayOpenUpdate(false)
}

const resolvedTitle = computed(() => {
  if (props.title) return props.title
  return undefined
})

const SIZE_CONTENT_CLASS: Record<ModalSize, string | undefined> = {
  'sm': 'sm:max-w-sm',
  'md': 'sm:max-w-md',
  'lg': 'sm:max-w-lg',
  'xl': 'sm:max-w-xl',
  '2xl': 'sm:max-w-2xl',
  '5xl': 'sm:max-w-5xl',
  'full': 'w-[calc(100vw-2rem)] max-w-none',
  'fullscreen': undefined
}

const resolvedUi = computed(() => {
  return {
    ...{ footer: 'justify-end gap-2' } as Record<string, string>,
    ...(props.ui ?? {})
  }
})

const resolvedContent = computed(() => {
  const base = { ...(props.content ?? {}) } as Record<string, unknown>
  if (isFullscreen.value) {
    const existing = String(base.class ?? '').trim()
    return { ...base, class: ['common-modal--fullscreen', existing].filter(Boolean).join(' ') }
  }
  const sizeClass = SIZE_CONTENT_CLASS[props.size]
  const existing = String(base.class ?? '').trim()
  return {
    ...base,
    class: [sizeClass, 'w-full', existing].filter(Boolean).join(' ')
  }
})

function onAfterLeave() {
  emit('closed')
}
</script>

<template>
  <UModal
    :open="displayOpen"
    :title="!$slots.header ? resolvedTitle : undefined"
    :fullscreen="isFullscreen"
    :dismissible="props.dismissible"
    :close="props.showClose"
    :content="resolvedContent"
    :ui="resolvedUi"
    @update:open="onDisplayOpenUpdate"
    @after:leave="onAfterLeave"
  >
    <slot />

    <template v-if="$slots.header" #title>
      <slot name="header" :close="closeFromUser" />
    </template>

    <template v-if="$slots.content" #content>
      <slot name="content" :close="closeFromUser" />
    </template>

    <template v-if="$slots.body" #body>
      <slot name="body" :close="closeFromUser" />
    </template>

    <template v-if="$slots.footer" #footer>
      <slot name="footer" :close="closeFromUser" />
    </template>
  </UModal>
</template>
