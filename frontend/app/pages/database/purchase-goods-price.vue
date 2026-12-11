<script setup lang="ts">
import type {
  ColDef,
  IDatasource,
  IGetRowsParams
} from 'ag-grid-community'
import { useTranslation } from 'i18next-vue'
import { computed, ref } from 'vue'
import {
  createServerSideDatasource,
  type AgGridCreateConfig,
  type GridRequestPayload,
  useAgGridInfiniteList
} from '~/composables/useAgGrid'
import {
  usePurchaseGoodsPrice,
  type PurchaseGoodsPriceLine
} from '~/composables/usePurchaseGoodsPrice'
import { useFormat } from '~/composables/useFormat'
import { getApiErrorDisplay } from '~/utils/response'
import { hasSingleFileExtension } from '~/utils/uploadName'

definePageMeta({ layout: 'default', middleware: 'auth' })

const { t } = useTranslation()
const { formatNumber, formatDate, formatDateTime, intlLocale } = useFormat()
const toast = useToast()

useHead(() => ({ title: t('purchaseGoodsPrice.pageTitle') }))

const purchaseGoodsPriceApi = usePurchaseGoodsPrice()

type ColumnField
  = | 'import_file_name'
    | 'doc_date'
    | 'doc_code'
    | 'doc_no'
    | 'invoice_ref_no'
    | 'description_ref'
    | 'attached_doc_no'
    | 'item_code'
    | 'item_name'
    | 'unit_name'
    | 'supplier_code'
    | 'supplier_name'
    | 'product_code'
    | 'product_name'
    | 'quantity'
    | 'unit_cost'
    | 'amount'
    | 'expense_amount'
    | 'trans_amount'
    | 'total_cost'
    | 'total_amount'
    | 'created_at'

function col(field: ColumnField): string {
  return t(`purchaseGoodsPrice.columns.${field}`)
}

function colTooltip(field: ColumnField): string {
  const key = `purchaseGoodsPrice.columns.${field}Tooltip`
  const label = t(key)
  return label === key ? col(field) : label
}

const loading = ref(true)
const initialized = ref(false)
function createDatasource(): IDatasource {
  return createServerSideDatasource<PurchaseGoodsPriceLine>(
    50,
    (payload: GridRequestPayload, request: IGetRowsParams) => {
      const filterModel = (request.filterModel ?? {}) as Record<string, unknown>

      return {
        ...payload,
        filters: Object.keys(filterModel).length > 0 ? filterModel : undefined
      }
    },
    (payload) => {
      listGrid.loadError.value = null
      if (!initialized.value) loading.value = true

      return purchaseGoodsPriceApi.listPurchaseGoodsPrices(payload)
    },
    () => {
      initialized.value = true
      loading.value = false
    },
    (err) => {
      listGrid.loadError.value = getApiErrorDisplay(err)
      initialized.value = true
      loading.value = false
    }
  )
}

const listGrid = useAgGridInfiniteList({
  createDatasource,
  loadErrorTitle: t('purchaseGoodsPrice.loadError')
})

function getRowId(params: { data?: PurchaseGoodsPriceLine }): string {
  return params.data?.id != null ? String(params.data.id) : ''
}

const columnDefs = computed<ColDef<PurchaseGoodsPriceLine>[]>(() => {
  void intlLocale.value
  return [
    {
      field: 'import_file_name',
      headerName: col('import_file_name'),
      headerTooltip: colTooltip('import_file_name'),
      filter: true,
      minWidth: 220,
      tooltipValueGetter: ({ value }) => String(value ?? '')
    },
    {
      field: 'doc_date',
      headerName: col('doc_date'),
      headerTooltip: col('doc_date'),
      valueFormatter: ({ value }) => formatDate(value),
      tooltipValueGetter: ({ value }) => formatDate(value)
    },
    {
      field: 'doc_code',
      headerName: col('doc_code'),
      headerTooltip: colTooltip('doc_code'),
      tooltipValueGetter: ({ value }) => String(value ?? '')
    },
    {
      field: 'doc_no',
      headerName: col('doc_no'),
      headerTooltip: col('doc_no'),
      tooltipValueGetter: ({ value }) => String(value ?? '')
    },
    {
      field: 'invoice_ref_no',
      headerName: col('invoice_ref_no'),
      headerTooltip: colTooltip('invoice_ref_no'),
      tooltipValueGetter: ({ value }) => String(value ?? '')
    },
    {
      field: 'description_ref',
      headerName: col('description_ref'),
      headerTooltip: colTooltip('description_ref'),
      tooltipValueGetter: ({ value }) => String(value ?? '')
    },
    {
      field: 'attached_doc_no',
      headerName: col('attached_doc_no'),
      headerTooltip: colTooltip('attached_doc_no'),
      tooltipValueGetter: ({ value }) => String(value ?? '')
    },
    {
      field: 'item_code',
      headerName: col('item_code'),
      headerTooltip: col('item_code'),
      tooltipValueGetter: ({ value }) => String(value ?? '')
    },
    {
      field: 'item_name',
      headerName: col('item_name'),
      headerTooltip: col('item_name'),
      tooltipValueGetter: ({ value }) => String(value ?? '')
    },
    {
      field: 'unit_name',
      headerName: col('unit_name'),
      headerTooltip: colTooltip('unit_name'),
      tooltipValueGetter: ({ value }) => String(value ?? '')
    },
    {
      field: 'supplier_code',
      headerName: col('supplier_code'),
      headerTooltip: colTooltip('supplier_code'),
      tooltipValueGetter: ({ value }) => String(value ?? '')
    },
    {
      field: 'supplier_name',
      headerName: col('supplier_name'),
      headerTooltip: colTooltip('supplier_name'),
      tooltipValueGetter: ({ value }) => String(value ?? '')
    },
    {
      field: 'product_code',
      headerName: col('product_code'),
      headerTooltip: colTooltip('product_code'),
      tooltipValueGetter: ({ value }) => String(value ?? '')
    },
    {
      field: 'product_name',
      headerName: col('product_name'),
      headerTooltip: colTooltip('product_name'),
      tooltipValueGetter: ({ value }) => String(value ?? '')
    },
    {
      field: 'quantity',
      headerName: col('quantity'),
      headerTooltip: col('quantity'),
      valueFormatter: ({ value }) => formatNumber(value),
      tooltipValueGetter: ({ value }) => formatNumber(value)
    },
    {
      field: 'unit_cost',
      headerName: col('unit_cost'),
      headerTooltip: colTooltip('unit_cost'),
      valueFormatter: ({ value }) => formatNumber(value),
      tooltipValueGetter: ({ value }) => formatNumber(value)
    },
    {
      field: 'amount',
      headerName: col('amount'),
      headerTooltip: colTooltip('amount'),
      valueFormatter: ({ value }) => formatNumber(value),
      tooltipValueGetter: ({ value }) => formatNumber(value)
    },
    {
      field: 'expense_amount',
      headerName: col('expense_amount'),
      headerTooltip: colTooltip('expense_amount'),
      valueFormatter: ({ value }) => formatNumber(value),
      tooltipValueGetter: ({ value }) => formatNumber(value)
    },
    {
      field: 'trans_amount',
      headerName: col('trans_amount'),
      headerTooltip: colTooltip('trans_amount'),
      valueFormatter: ({ value }) => formatNumber(value),
      tooltipValueGetter: ({ value }) => formatNumber(value)
    },
    {
      field: 'total_cost',
      headerName: col('total_cost'),
      headerTooltip: colTooltip('total_cost'),
      valueFormatter: ({ value }) => formatNumber(value),
      tooltipValueGetter: ({ value }) => formatNumber(value)
    },
    {
      field: 'total_amount',
      headerName: col('total_amount'),
      headerTooltip: colTooltip('total_amount'),
      valueFormatter: ({ value }) => formatNumber(value),
      tooltipValueGetter: ({ value }) => formatNumber(value)
    },
    {
      field: 'created_at',
      headerName: col('created_at'),
      headerTooltip: col('created_at'),
      valueFormatter: ({ value }) => formatDateTime(value),
      tooltipValueGetter: ({ value }) => formatDateTime(value)
    }
  ]
})

const selectedFile = ref<File | null>(null)
const chunkSize = ref(1000)
const importing = ref(false)

const gridCreate = computed<AgGridCreateConfig>(() => ({
  label: t('purchaseGoodsPrice.importExcel'),
  icon: 'i-lucide-file-up',
  size: 'md',
  onPrepare: () => {
    selectedFile.value = null
    chunkSize.value = 1000
  }
}))

const importFileUploadDescription = computed(
  () => `${t('purchaseGoodsPrice.importNoteTitle')}. ${t('purchaseGoodsPrice.importNoteDesc')}`
)

async function submitImport(close?: () => void) {
  if (!selectedFile.value || importing.value) return
  if (!hasSingleFileExtension(selectedFile.value.name)) {
    toast.add({ title: t('uploads.invalidName'), color: 'error', icon: 'i-lucide-circle-alert' })
    return
  }

  importing.value = true

  try {
    const res = await purchaseGoodsPriceApi.importPurchaseGoodsPrice(
      selectedFile.value,
      chunkSize.value
    )

    const message = res.message
    const data = res.data

    toast.add({
      title: message,
      description: data?.uuid
        ? t('purchaseGoodsPrice.importUuidDesc', { uuid: data.uuid })
        : undefined,
      color: 'success',
      icon: 'i-lucide-circle-check'
    })

    selectedFile.value = null
    close?.()

    listGrid.reload()
  } catch (err: unknown) {
    toast.add({
      title: getApiErrorDisplay(err),
      color: 'error',
      icon: 'i-lucide-circle-alert'
    })
  } finally {
    importing.value = false
  }
}
</script>

<template>
  <div class="flex flex-col gap-3">
    <div>
      <h1 class="text-xl font-semibold">
        {{ t('purchaseGoodsPrice.pageTitle') }}
      </h1>
      <p class="text-sm text-dimmed">
        {{ t('purchaseGoodsPrice.pageSubtitle') }}
      </p>
    </div>

    <CommonAgGrid
      :pagination="true"
      :filters="true"
      :sortable="true"
      :actions="false"
      :checkbox="false"
      :refresh="true"
      :create="gridCreate"
      :form-modal-title="t('purchaseGoodsPrice.modalTitle')"
      :loading="loading"
      :column-defs="columnDefs"
      :get-row-id="getRowId"
    >
      <template #form-modal-create>
        <div class="flex flex-col gap-2">
          <UFileUpload
            v-model="selectedFile"
            layout="list"
            accept=".xls,.xlsx,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
            :label="t('purchaseGoodsPrice.fileLabel')"
            :description="importFileUploadDescription"
            class="w-full min-h-48"
          />

          <div class="space-y-1">
            <p class="text-sm font-medium">
              {{ t('purchaseGoodsPrice.chunkSizeLabel') }}
            </p>

            <UInput
              v-model="chunkSize"
              type="number"
              min="100"
              max="5000"
              step="100"
              placeholder="1000"
            />

            <p class="text-xs text-dimmed">
              {{ t('purchaseGoodsPrice.chunkSizeHint') }}
            </p>
          </div>
        </div>
      </template>

      <template #form-modal-create-footer="{ close }">
        <div class="flex justify-end">
          <UButton
            :label="t('purchaseGoodsPrice.startImport')"
            color="primary"
            icon="i-lucide-file-up"
            :loading="importing"
            :disabled="!selectedFile || importing"
            @click="submitImport(close)"
          />
        </div>
      </template>
    </CommonAgGrid>
  </div>
</template>
