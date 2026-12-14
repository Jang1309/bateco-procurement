<script setup lang="ts">
/**
 * Form kiểm đếm đã chuyển thành modal, mở từ nút Kiểm đếm trên từng dòng của trang chi tiết đợt.
 * Giữ route này để link cũ vẫn dùng được: chuyển về trang chi tiết, mở modal của dòng nếu link có `line`.
 */
definePageMeta({
  layout: "default",
  middleware: [
    "auth",
    (to) => {
      const query: Record<string, string> = {};
      if (to.query.kind === "equipment") query.kind = "equipment";
      if (to.query.line) query.count = String(to.query.line);
      return navigateTo(
        { path: `/pmsx/inventory/sessions/${to.params.id}`, query },
        { replace: true },
      );
    },
  ],
});
</script>

<template>
  <div />
</template>
