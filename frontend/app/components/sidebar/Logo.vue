<script setup lang="ts">
import logoDark from '~/assets/img/logo-oa-dark.png'
import logoLight from '~/assets/img/logo-oa-light.png'
import logoMark from '~/assets/img/logo-oa-mark.png'

defineProps<{ collapsed?: boolean }>()
</script>

<template>
  <img
    v-if="collapsed"
    :src="logoMark"
    alt="OA Tech Sol"
    class="dashboard-brand__logo dashboard-brand__logo--collapsed"
  >
  <template v-else>
    <!-- Sidebar desktop luôn nền xanh đậm; chỉ menu trượt (< lg) mới có nền sáng -->
    <img :src="logoLight" alt="OA Tech Sol" class="dashboard-brand__logo lg:hidden dark:hidden">
    <img :src="logoDark" alt="OA Tech Sol" class="dashboard-brand__logo hidden lg:block dark:block">
  </template>
</template>
