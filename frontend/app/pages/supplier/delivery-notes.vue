<script setup lang="ts">
import { useTranslation } from 'i18next-vue'

definePageMeta({
  layout: 'supplier',
  middleware: 'auth'
})

const { t } = useTranslation()

useHead(() => ({ title: t('supplierPortal.deliveryNotesPageTitle') }))
</script>

<template>
  <UCard>
    <template #header>
      <h1 class="text-lg font-semibold text-highlighted">
        {{ t('supplierPortal.deliveryNotesHeading') }}
      </h1>
    </template>
    <p class="text-sm text-muted">
      {{ t('supplierPortal.deliveryNotesPlaceholder') }}
    </p>
  </UCard>
</template>
