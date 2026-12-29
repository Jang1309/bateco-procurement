<script setup lang="ts">
import type { CellClickedEvent, ColDef, GridReadyEvent } from 'ag-grid-community'
import { useTranslation } from 'i18next-vue'
import type { ListQuickViewPanel } from '~/composables/useListQuickView'
import './quick-view.css'

defineProps<{
  view: ListQuickViewPanel
  code: string
  subtitle?: string
  columnDefs: ColDef[]
}>()

const emit = defineEmits<{ 'cell-clicked': [event: CellClickedEvent] }>()

const { t } = useTranslation()

function onGridReady(event: GridReadyEvent) {
  event.api.addEventListener('cellClicked', (e: CellClickedEvent) => emit('cell-clicked', e))
}
</script>

<template>
  <section
    class="qr-quick-view"
    :aria-label="t('quotation.quickViewTitle', { code })"
  >
    <div class="flex shrink-0 items-start justify-between gap-3">
      <div class="min-w-0">
        <p class="font-semibold text-highlighted">
          {{ t('quotation.quickViewTitle', { code }) }}
          <span
            v-if="!view.loading && !view.error"
            class="font-normal text-muted"
          >
            · {{ view.items.length < view.total
              ? t('quotation.quickViewPartial', { shown: view.items.length, total: view.total })
              : t('quotation.quickViewCount', { total: view.total }) }}
          </span>
        </p>
        <p
          v-if="subtitle"
          class="max-h-10 overflow-y-auto text-sm text-muted"
        >
          {{ subtitle }}
        </p>
      </div>
      <UButton
        icon="i-lucide-x"
        color="neutral"
        variant="ghost"
        size="sm"
        :aria-label="t('quotation.quickViewClose')"
        @click="view.close()"
      />
    </div>
    <UAlert
      v-if="view.error"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      :title="view.error"
      :actions="[{ label: t('common.retry'), onClick: () => view.reload() }]"
    />
    <div
      v-else
      class="min-h-0 flex-1"
    >
      <CommonAgGrid
        dom-layout="normal"
        :loading="view.loading"
        :row-data="view.items"
        :column-defs="columnDefs"
        @grid-ready="onGridReady"
      />
    </div>
  </section>
</template>
