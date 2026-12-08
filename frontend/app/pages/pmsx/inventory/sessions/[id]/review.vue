<script setup lang="ts">
/**
 * Màn xác nhận đã chuyển thành modal trên trang chi tiết đợt.
 * Giữ route này để link cũ (bookmark, tin nhắn) vẫn mở đúng: chuyển về trang chi tiết và mở modal xác nhận.
 */
definePageMeta({
  layout: 'default',
  middleware: [
    'auth',
    to => navigateTo({ path: `/pmsx/inventory/sessions/${to.params.id}`, query: { review: '1' } }, { replace: true })
  ]
})
</script>

<template>
  <div />
</template>
