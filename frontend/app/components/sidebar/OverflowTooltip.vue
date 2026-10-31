<script setup lang="ts">
defineProps<{ text: string }>()

const spanRef = ref<HTMLSpanElement | null>(null)
const isTruncated = ref(false)

function check() {
  if (spanRef.value) {
    isTruncated.value = spanRef.value.scrollWidth > spanRef.value.clientWidth
  }
}

let ro: ResizeObserver | null = null

onMounted(() => {
  check()
  ro = new ResizeObserver(check)
  if (spanRef.value) ro.observe(spanRef.value)
})

onUnmounted(() => ro?.disconnect())
</script>

<template>
  <UTooltip :text="text" :disabled="!isTruncated" :content="{ side: 'right' }">
    <span ref="spanRef" class="truncate block min-w-0">{{ text }}</span>
  </UTooltip>
</template>
