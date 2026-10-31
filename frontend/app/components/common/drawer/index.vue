<script setup lang="ts">
import { computed, useSlots } from 'vue'
import './drawer.page.css'

type DrawerDirection = 'top' | 'right' | 'bottom' | 'left'

const open = defineModel<boolean>('open', { required: true })
const emit = defineEmits<{ closed: [] }>()

const props = withDefaults(defineProps<{
  title?: string
  description?: string
  direction?: DrawerDirection
  stacked?: boolean
  dismissible?: boolean
  showClose?: boolean
  handle?: boolean
  inset?: boolean
  overlay?: boolean
  ui?: Record<string, string>
}>(), {
  title: '',
  description: '',
  stacked: false,
  dismissible: true,
  showClose: true,
  handle: true,
  inset: false,
  overlay: true
})

const slots = useSlots()

const hasHeader = computed(() => {
  return Boolean(props.title || props.description || slots.header)
})

function mergeUiClass(base: string, extra?: string) {
  return [base, extra].filter(Boolean).join(' ')
}

const resolvedUi = computed(() => {
  const custom = props.ui ?? {}
  const stackedOverlay = props.stacked ? 'z-[55]' : ''
  const stackedContent = props.stacked ? 'z-[55]' : ''
  return {
    ...custom,
    overlay: mergeUiClass('common-drawer__overlay', mergeUiClass(stackedOverlay, custom.overlay)),
    content: mergeUiClass('common-drawer__panel', mergeUiClass(stackedContent, custom.content)),
    handle: mergeUiClass('common-drawer__handle', custom.handle)
  }
})

const drawerRootProps = computed(() => {
  const bindings: {
    direction?: DrawerDirection
    dismissible: boolean
    handle: boolean
    inset: boolean
    overlay: boolean
    ui: Record<string, string>
  } = {
    dismissible: props.dismissible,
    handle: props.handle,
    inset: props.inset,
    overlay: props.overlay,
    ui: resolvedUi.value
  }

  if (props.direction !== undefined) {
    bindings.direction = props.direction
  }

  return bindings
})

function closeFromUser() {
  open.value = false
}

function onAfterLeave() {
  emit('closed')
}
</script>

<template>
  <UDrawer
    v-model:open="open"
    v-bind="drawerRootProps"
    @after:leave="onAfterLeave"
  >
    <template v-if="hasHeader" #header>
      <slot v-if="$slots.header" name="header" :close="closeFromUser" />
      <div v-else class="flex w-full items-start justify-between gap-3">
        <div class="min-w-0 flex-1">
          <p v-if="title" class="common-drawer__title">
            {{ title }}
          </p>
          <p v-if="description" class="common-drawer__description">
            {{ description }}
          </p>
        </div>
        <UButton
          v-if="showClose"
          icon="i-lucide-x"
          color="neutral"
          variant="ghost"
          size="sm"
          square
          class="shrink-0"
          @click="closeFromUser"
        />
      </div>
    </template>

    <template v-if="$slots.body" #body>
      <slot name="body" :close="closeFromUser" />
    </template>

    <template v-if="$slots.footer" #footer>
      <slot name="footer" :close="closeFromUser" />
    </template>

    <slot />
  </UDrawer>
</template>
