<script setup lang="ts">
import { computed } from 'vue'
import { useAgGridForm } from '~/composables/useAgGrid'

const props = defineProps<{
  visible: boolean
}>()

const formModalFooterVisible = computed(() => props.visible)
useAgGridForm({ formModalFooterVisible })
</script>

<template>
  <slot />
</template>
