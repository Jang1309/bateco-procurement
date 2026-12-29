<script setup lang="ts">
import '../../goods-requests/request-inquiry/request-inquiry.page.css'
import './purchase-order.page.css'
import type { CellClickedEvent, ColDef, FilterChangedEvent, IGetRowsParams } from 'ag-grid-community'
import { useTranslation } from 'i18next-vue'
import { type AgGridActionsConfig, type AgGridCreateConfig, createServerSideDatasource, type GridListResponse, type GridRequestPayload, useAgGridFormEditLoad, useAgGridInfiniteList } from '~/composables/useAgGrid'
import { useListQuickView } from '~/composables/useListQuickView'
import { useFormat } from '~/composables/useFormat'
import { getApiErrorDisplay } from '~/utils/response'

definePageMeta({ middleware: 'auth' })

type Row = Record<string, unknown>
type ColKind = 'text' | 'date' | 'number'

const { t } = useTranslation()
const { formatNumber, formatDate } = useFormat()
const { $api } = useNuxtApp()
const auth = useAuth()
useHead(() => ({ title: t('purchaseOrder.pageTitle') }))

const BASE = '/purchase-orders'
const listLoading = ref(true)

const listGrid = useAgGridInfiniteList({
  createDatasource: () => createServerSideDatasource<Row>(
    50,
    (payload: GridRequestPayload, request: IGetRowsParams) => {
      const filterModel = (request.filterModel ?? {}) as Record<string, unknown>
      return { ...payload, filters: Object.keys(filterModel).length ? filterModel : undefined }
    },
    (params) => {
      listGrid.loadError.value = null
      return $api<GridListResponse<Row>>(BASE, { params })
    },
    () => { listLoading.value = false },
    (err) => {
      listGrid.loadError.value = getApiErrorDisplay(err)
      listLoading.value = false
    }
  )
})

function col(field: string, kind: ColKind = 'text', serverOps = true): ColDef<Row> {
  const format = kind === 'date'
    ? (v: unknown) => formatDate(v)
    : kind === 'number' ? (v: unknown) => formatNumber(v as number | string) : (v: unknown) => String(v ?? '')
  return {
    field,
    headerName: t(`purchaseOrder.col.${field}`),
    headerTooltip: t(`purchaseOrder.col.${field}`),
    sortable: serverOps,
    filter: serverOps && kind !== 'date' ? (kind === 'number' ? 'agNumberColumnFilter' : 'agTextColumnFilter') : false,
    filterParams: { debounceMs: 400 },
    // Grid cells are flex, so AG Grid's own right-align (text-align) has no effect on them.
    ...(kind === 'number' ? { headerClass: 'ag-right-aligned-header po-num-header', cellClass: 'justify-end tabular-nums' } : {}),
    valueFormatter: ({ value }) => format(value),
    tooltipValueGetter: ({ value }) => format(value)
  }
}

const listColumnDefs = computed<ColDef<Row>[]>(() => [
  col('status'),
  col('doc_no'),
  col('doc_date', 'date'),
  col('description'),
  col('supplier_name'),
  col('total_amount0', 'number'),
  col('total_amount3', 'number'),
  col('total_amount', 'number'),
  col('currency_code'),
  col('exchange_rate', 'number'),
  col('purchase_type'),
  col('link_file'),
  col('internal_unit'),
  col('delivery_location'),
  col('payment_terms'),
  col('employee_name')
])

// Lines come back in one call (no server paging), so the quick view grid sorts/filters locally.
const detailColumnDefs = computed<ColDef<Row>[]>(() => [
  col('item_code'),
  col('item_name'),
  col('unit'),
  col('estimated_time_delivery', 'date'),
  col('quantity', 'number'),
  col('unit_cost', 'number'),
  col('amount', 'number'),
  col('tax_code'),
  col('amount3', 'number'),
  col('transfered_quantity', 'number'),
  col('sales_employee_name'),
  col('project_name'),
  col('contract_no'),
  col('specifications'),
  col('remark')
])

const rowId = (row: Row) => (row.biz_doc_id == null ? null : String(row.biz_doc_id))

const quickView = useListQuickView<Row, Row>({
  rowId,
  load: async (row) => {
    const res = await $api<GridListResponse<Row>>(`${BASE}/${encodeURIComponent(rowId(row)!)}/items`)
    const items = res.data?.items ?? []
    return { items, total: items.length }
  }
})

// "Xem chi tiết": the grid's edit action, read-only; one call returns header + lines + payment terms.
const detail = ref<Row | null>(null)
const detailError = ref<string | null>(null)
useAgGridFormEditLoad((data) => {
  detail.value = (data as Row | null) ?? null
})

const gridActions = computed<AgGridActionsConfig>(() => ({
  getRowId: row => rowId(row as Row),
  onBeforeEditLoad: () => {
    detail.value = null
    detailError.value = null
  },
  onActionError: (err) => { detailError.value = getApiErrorDisplay(err) },
  delete: { hide: true },
  edit: {
    size: 'fullscreen',
    icon: 'i-lucide-eye',
    tooltip: t('common.viewDetail'),
    fetch: id => $api<{ data: Row }>(`${BASE}/${encodeURIComponent(String(id))}`)
  }
}))

const createForm = useTemplateRef('createForm')
const gridCreate = computed<AgGridCreateConfig>(() => ({
  hide: !auth.hasFunction('PURCHASE_ORDER', 'CREATE'),
  size: 'fullscreen',
  label: t('common.createNew'),
  icon: 'i-lucide-plus'
}))

// Same fields, order and position as the Bravo PO form.
type HeaderField = { field: string, label: string, kind?: ColKind }
const TOP_FIELDS: HeaderField[] = [
  { field: 'doc_date', label: 'doc_date', kind: 'date' },
  { field: 'doc_no', label: 'doc_no' },
  { field: 'currency_code', label: 'currency_code' },
  { field: 'exchange_rate', label: 'exchange_rate', kind: 'number' }
]
const LEFT_FIELDS: HeaderField[] = [
  { field: 'employee_label', label: 'employee_label' },
  { field: 'order_type', label: 'order_type' },
  { field: 'supplier_label', label: 'supplier_name' },
  { field: 'address', label: 'address' },
  { field: 'parent_doc_no', label: 'parent_doc_no' },
  { field: 'description', label: 'content' }
]
const RIGHT_FIELDS: HeaderField[] = [
  { field: 'payment_terms', label: 'payment_terms_form' },
  { field: 'ship_via', label: 'ship_via' },
  { field: 'freight_terms', label: 'freight_terms' },
  { field: 'fob_point', label: 'fob_point' },
  { field: 'delivery_location', label: 'delivery_location' },
  { field: 'link_file', label: 'link_file' },
  { field: 'purchase_type_label', label: 'purchase_type' },
  { field: 'internal_unit', label: 'internal_unit' }
]

function headerValue(field: string, kind: ColKind = 'text'): string {
  const v = detail.value?.[field]
  if (v == null || v === '') return ''
  return kind === 'date' ? formatDate(v) : kind === 'number' ? formatNumber(v as number | string) : String(v).trim()
}

const currency = computed(() => String(detail.value?.currency_code ?? ''))
const withCurrency = (c: ColDef<Row>): ColDef<Row> => {
  const name = `${c.headerName} ${currency.value}`.trim()
  return { ...c, headerName: name, headerTooltip: name, minWidth: 180 }
}

// Bravo stores VAT as a fraction (.08).
const percent = (v: unknown) => (v == null || v === '' ? '' : `${formatNumber(Number(v) * 100)}%`)

const modalLineColumnDefs = computed<ColDef<Row>[]>(() => [
  col('item_code'),
  { ...col('item_name'), minWidth: 280 },
  col('unit'),
  { ...col('specifications'), minWidth: 260 },
  { ...col('estimated_time_delivery', 'date'), minWidth: 170 },
  col('quantity', 'number'),
  withCurrency(col('unit_cost', 'number')),
  withCurrency(col('amount', 'number')),
  col('tax_code'),
  { ...col('tax_rate', 'number'), valueFormatter: ({ value }) => percent(value), tooltipValueGetter: ({ value }) => percent(value) },
  withCurrency(col('amount3', 'number')),
  col('qc_doc_no'),
  { ...col('pr_doc_no'), minWidth: 230 },
  // Bravo shows "file no : project" in one column.
  { ...col('project_name'), minWidth: 320, valueGetter: ({ data }) => [data?.contract_no, data?.project_name].filter(Boolean).join(' : ') },
  col('sales_employee_name'),
  col('remark')
])

const paymentColumnDefs = computed<ColDef<Row>[]>(() => [
  { ...col('payment_description'), flex: 3 },
  col('payment_percent', 'number'),
  withCurrency(col('amount', 'number')),
  col('estimated_payment_date', 'date')
])
const paymentRows = computed(() => ((detail.value?.payments ?? []) as Row[])
  .map(p => ({ ...p, payment_description: p.description })))

const attachmentColumnDefs = computed<ColDef<Row>[]>(() => [
  col('file_name'),
  col('file_url'),
  col('remark')
])

const rowCount = (key: string) => String((detail.value?.[key] as Row[] | undefined)?.length ?? 0)
const detailTabs = computed(() => [
  { label: t('purchaseOrder.tabLines'), badge: rowCount('items'), slot: 'lines' as const },
  { label: t('purchaseOrder.tabPayments'), badge: rowCount('payments'), slot: 'payments' as const },
  { label: t('purchaseOrder.tabAttachments'), badge: rowCount('attachments'), slot: 'attachments' as const }
])

// Whole "Thao tác" cell opens the view: forward the click to the eye button so it runs the grid's own open flow.
const actionsColumnDef: Partial<ColDef> = {
  cellClass: 'ag-grid-actions-cell cursor-pointer',
  onCellClicked: (e: CellClickedEvent) => {
    const target = e.event?.target as HTMLElement | null
    if (!target || target.closest('button')) return
    target.closest('.ag-cell')?.querySelector<HTMLButtonElement>('button:not(:disabled)')?.click()
  }
}

function onListFilterChanged(event: FilterChangedEvent) {
  event.api.paginationGoToFirstPage()
  event.api.purgeInfiniteCache()
}
</script>

<template>
  <div class="bp-page app-scroll">
    <CommonAgGrid
      v-bind="quickView.grid"
      :pagination="true"
      :filters="true"
      :sortable="true"
      :checkbox="false"
      :actions="gridActions"
      :create="gridCreate"
      :actions-column-def="actionsColumnDef"
      :form-modal-ui="{ body: 'app-scroll' }"
      :refresh="true"
      :loading="listLoading"
      :column-defs="listColumnDefs"
      :get-row-id="({ data }: { data?: Row }) => (data ? rowId(data) ?? '' : '')"
      tree-data="status"
      @filter-changed="onListFilterChanged"
    >
      <template #form-modal-create-header>
        {{ t('purchaseOrder.createTitle') }}
      </template>

      <template #form-modal-create>
        <PurchaseOrderCreateForm ref="createForm" @saved="listGrid.reload()" />
      </template>

      <template #form-modal-create-footer="{ close }">
        <div class="po-actions">
          <UButton
            :label="t('purchaseOrder.form.close')"
            color="neutral"
            variant="ghost"
            :disabled="Boolean(createForm?.saving)"
            @click="close()"
          />
          <UButton
            :label="t('purchaseOrder.form.saveDraft')"
            color="neutral"
            variant="outline"
            :loading="createForm?.saving === 'draft'"
            :disabled="!createForm?.ready || Boolean(createForm?.saving)"
            @click="createForm?.save('draft', close)"
          />
          <UButton
            :label="t('purchaseOrder.form.saveAndNew')"
            color="primary"
            variant="soft"
            :loading="createForm?.saving === 'new'"
            :disabled="!createForm?.ready || Boolean(createForm?.saving)"
            @click="createForm?.save('new', close)"
          />
          <UButton
            :label="t('purchaseOrder.form.saveAndClose')"
            icon="i-lucide-save"
            :loading="createForm?.saving === 'close'"
            :disabled="!createForm?.ready || Boolean(createForm?.saving)"
            @click="createForm?.save('close', close)"
          />
        </div>
      </template>

      <template #form-modal-edit-header>
        {{ t('purchaseOrder.viewTitle') }}
      </template>

      <template #form-modal-edit>
        <UAlert
          v-if="detailError"
          color="error"
          icon="i-lucide-circle-alert"
          :title="t('common.loadErrorTitle')"
          :description="detailError"
        />
        <div v-else-if="!detail" class="po-form">
          <USkeleton class="h-96 w-full rounded-xl" />
          <USkeleton class="h-80 w-full rounded-xl" />
        </div>
        <div v-else class="po-form">
          <section class="po-head">
            <UBadge
              v-if="detail.status"
              class="po-head__status"
              color="primary"
              variant="subtle"
              size="lg"
            >
              {{ detail.status }}
            </UBadge>
            <div class="po-head__col">
              <dl class="po-head__top">
                <div v-for="f in TOP_FIELDS" :key="f.field">
                  <dt>{{ t(`purchaseOrder.col.${f.label}`) }}</dt>
                  <dd>{{ headerValue(f.field, f.kind) }}</dd>
                </div>
              </dl>
              <dl class="po-head__rows">
                <div v-for="f in LEFT_FIELDS" :key="f.field">
                  <dt>{{ t(`purchaseOrder.col.${f.label}`) }}</dt>
                  <dd>{{ headerValue(f.field, f.kind) }}</dd>
                </div>
              </dl>
            </div>
            <div class="po-head__col">
              <dl class="po-head__rows">
                <div v-for="f in RIGHT_FIELDS" :key="f.field">
                  <dt>{{ t(`purchaseOrder.col.${f.label}`) }}</dt>
                  <dd>{{ headerValue(f.field, f.kind) }}</dd>
                </div>
              </dl>
            </div>
          </section>

          <UTabs
            :items="detailTabs"
            variant="link"
            class="po-tabs"
            :ui="{ list: 'w-full', trigger: 'grow-0', content: 'po-table' }"
          >
            <template #lines>
              <CommonAgGrid
                :row-data="(detail.items as Row[] | undefined) ?? []"
                :column-defs="modalLineColumnDefs"
                :pagination="true"
                :sortable="true"
                :filters="true"
              />
            </template>
            <template #payments>
              <CommonAgGrid :row-data="paymentRows" :column-defs="paymentColumnDefs" :pagination="true" />
            </template>
            <template #attachments>
              <CommonAgGrid
                :row-data="(detail.attachments as Row[] | undefined) ?? []"
                :column-defs="attachmentColumnDefs"
                :pagination="true"
              />
            </template>
          </UTabs>

          <section class="po-foot">
            <dl class="po-head__rows">
              <div>
                <dt>{{ t('purchaseOrder.col.handover_date') }}</dt>
                <dd>{{ headerValue('handover_date', 'date') }}</dd>
              </div>
              <div>
                <dt>{{ t('purchaseOrder.col.closed') }}</dt>
                <dd>{{ Number(detail.closed) === 1 ? t('purchaseOrder.closedYes') : t('purchaseOrder.closedNo') }}</dd>
              </div>
            </dl>
            <dl class="po-foot__totals">
              <div v-for="f in ['total_amount0', 'total_amount3', 'total_amount']" :key="f">
                <dt>{{ t(`purchaseOrder.total.${f}`) }}</dt>
                <dd>{{ headerValue(f, 'number') }} {{ currency }}</dd>
              </div>
            </dl>
          </section>
        </div>
      </template>
    </CommonAgGrid>

    <QuotationQuickView
      v-if="quickView.row"
      :view="quickView"
      :code="String(quickView.row.doc_no ?? '')"
      :subtitle="[quickView.row.supplier_name, quickView.row.description].filter(Boolean).join(' · ')"
      :column-defs="detailColumnDefs"
    />
  </div>
</template>
