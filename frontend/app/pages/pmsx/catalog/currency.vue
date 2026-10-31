<script setup lang="ts">
import type { ColDef, IGetRowsParams } from 'ag-grid-community'
import * as z from 'zod'
import { useTranslation } from 'i18next-vue'
import { computed, nextTick, reactive, ref } from 'vue'
import {
  type AgGridActionsConfig,
  type AgGridCreateConfig,
  createServerSideDatasource,
  type GridRequestPayload,
  useAgGridInfiniteList,
  useAgGridForm
} from '~/composables/useAgGrid'
import type { CurrencyRow } from '~/composables/useCurrency'
import { useCurrency } from '~/composables/useCurrency'
import { calendarDateToIso, parseDateToCalendar } from '~/utils/dateInput'
import { getApiFieldErrors, getApiErrorDisplay } from '~/utils/response'

definePageMeta({ layout: 'default', middleware: 'auth' })

const { t } = useTranslation()
useHead(() => ({ title: t('pmsxCurrency.pageTitle') }))

const currencyApi = useCurrency()
const toast = useToast()
const loading = ref(true)
const initialized = ref(false)
const saving = ref(false)
const editingId = ref<number | null>(null)
const editingRow = ref<CurrencyRow | null>(null)
type FormFieldError = { name: string, message: string }

const isVndRow = computed(() => (editingRow.value?.code ?? form.code).toUpperCase() === 'VND')

const currencyFormSchema = z.object({
  code: z.string().optional(),
  name: z.string().optional(),
  name_english: z.string().optional(),
  subunit: z.string().optional(),
  subunit_english: z.string().optional(),
  symbol: z.string().optional(),
  decimal_round: z.number().optional(),
  money_diff_value: z.number().optional(),
  vat_diff_value: z.number().optional(),
  rate_operator: z.boolean().optional(),
  segment_account1: z.string().optional(),
  segment_account2: z.string().optional(),
  segment_account3: z.string().optional(),
  start_date: z.string().optional(),
  buying_rate: z.number().optional(),
  selling_rate: z.number().optional(),
  description: z.string().optional()
})

const currencyFormRef = ref<{ setErrors: (errors: FormFieldError[]) => void } | null>(null)
const fieldErrors = ref<Record<string, string>>({})

function clearFormErrors() {
  fieldErrors.value = {}
  currencyFormRef.value?.setErrors([])
}

const form = reactive({
  code: '',
  name: '',
  name_english: '',
  subunit: '',
  subunit_english: '',
  symbol: '',
  decimal_round: 0,
  money_diff_value: 0,
  vat_diff_value: 0,
  rate_operator: true,
  segment_account1: '',
  segment_account2: '',
  segment_account3: '',
  start_date: '',
  buying_rate: 0,
  selling_rate: 0,
  description: ''
})

const startDateForInput = computed({
  get: () => parseDateToCalendar(form.start_date) as never,
  set: (value: never) => {
    form.start_date = calendarDateToIso(value)
  }
})

const gridActions = computed<AgGridActionsConfig>(() => ({
  edit: {
    size: 'lg',
    fetch: id => currencyApi.show(Number(id))
  },
  delete: {
    tooltip: t('pmsxCurrency.deleteTooltip'),
    message: t('pmsxCurrency.deleteQuestion'),
    remove: id => currencyApi.delete(Number(id)),
    show: row => String((row as CurrencyRow).code ?? '').toUpperCase() !== 'VND'
  }
}))

const gridCreate = computed<AgGridCreateConfig>(() => ({
  size: 'lg'
}))

function formatOperator(value: unknown): string {
  return Number(value) === 1 ? '✓' : '✗'
}

const columnDefs = computed<ColDef<CurrencyRow>[]>(() => [
  {
    field: 'name',
    headerName: t('pmsxCurrency.colName'),
    headerTooltip: t('pmsxCurrency.colName'),
    tooltipValueGetter: ({ value }) => String(value ?? '')
  },
  {
    field: 'name_english',
    headerName: t('pmsxCurrency.colNameEnglish'),
    headerTooltip: t('pmsxCurrency.colNameEnglish'),
    tooltipValueGetter: ({ value }) => String(value ?? '')
  },
  {
    field: 'subunit',
    headerName: t('pmsxCurrency.colSubunit'),
    headerTooltip: t('pmsxCurrency.colSubunit'),
    tooltipValueGetter: ({ value }) => String(value ?? '')
  },
  {
    field: 'subunit_english',
    headerName: t('pmsxCurrency.colSubunitEnglish'),
    headerTooltip: t('pmsxCurrency.colSubunitEnglish'),
    tooltipValueGetter: ({ value }) => String(value ?? '')
  },
  {
    field: 'code',
    headerName: t('pmsxCurrency.colCode'),
    headerTooltip: t('pmsxCurrency.colCode'),
    tooltipValueGetter: ({ value }) => String(value ?? '')
  },
  {
    field: 'symbol',
    headerName: t('pmsxCurrency.colSymbol'),
    headerTooltip: t('pmsxCurrency.colSymbol'),
    filter: false,
    tooltipValueGetter: ({ value }) => String(value ?? '')
  },
  {
    field: 'rate_operator',
    headerName: t('pmsxCurrency.colRateOperator'),
    headerTooltip: t('pmsxCurrency.colRateOperator'),
    filter: false,
    sortable: false,
    valueFormatter: p => formatOperator(p.value),
    tooltipValueGetter: p => formatOperator(p.value)
  },
  {
    field: 'decimal_round',
    headerName: t('pmsxCurrency.colDecimalRound'),
    headerTooltip: t('pmsxCurrency.colDecimalRound'),
    filter: false,
    tooltipValueGetter: ({ value }) => String(value ?? '')
  }
])

function createDatasource() {
  return createServerSideDatasource<CurrencyRow>(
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
      return currencyApi.list(payload)
    },
    () => {
      initialized.value = true
      loading.value = false
    },
    (e) => {
      listGrid.loadError.value = getApiErrorDisplay(e)
      initialized.value = true
      loading.value = false
    }
  )
}

const listGrid = useAgGridInfiniteList({
  createDatasource,
  loadErrorTitle: ''
})

function resetForm() {
  clearFormErrors()
  editingId.value = null
  editingRow.value = null
  form.code = ''
  form.name = ''
  form.name_english = ''
  form.subunit = ''
  form.subunit_english = ''
  form.symbol = ''
  form.decimal_round = 0
  form.money_diff_value = 0
  form.vat_diff_value = 0
  form.rate_operator = true
  form.segment_account1 = ''
  form.segment_account2 = ''
  form.segment_account3 = ''
  form.start_date = ''
  form.buying_rate = 0
  form.selling_rate = 0
  form.description = ''
}

function applyCurrencyFromApi(data: unknown) {
  const row = data as CurrencyRow
  editingId.value = row.id
  editingRow.value = row
  form.code = row.code ?? ''
  form.name = row.name ?? ''
  form.name_english = row.name_english ?? ''
  form.subunit = row.subunit ?? ''
  form.subunit_english = row.subunit_english ?? ''
  form.symbol = row.symbol ?? ''
  form.decimal_round = Number(row.decimal_round ?? 0)
  form.money_diff_value = Number(row.money_diff_value ?? 0)
  form.vat_diff_value = Number(row.vat_diff_value ?? 0)
  form.rate_operator = Number(row.rate_operator ?? 0) === 1
  form.segment_account1 = row.segment_account1 ?? ''
  form.segment_account2 = row.segment_account2 ?? ''
  form.segment_account3 = row.segment_account3 ?? ''
  form.start_date = row.start_date ?? ''
  form.buying_rate = Number(row.buying_rate ?? 0)
  form.selling_rate = Number(row.selling_rate ?? 0)
  form.description = row.description ?? ''
}

const { refreshForm, formKey } = useAgGridForm({
  reset: resetForm,
  onEditLoad: applyCurrencyFromApi
})

function buildPayload() {
  return {
    code: form.code.trim().toUpperCase(),
    name: form.name.trim(),
    name_english: form.name_english.trim(),
    subunit: form.subunit.trim(),
    subunit_english: form.subunit_english.trim(),
    symbol: form.symbol.trim(),
    decimal_round: Number(form.decimal_round),
    money_diff_value: Number(form.money_diff_value),
    vat_diff_value: Number(form.vat_diff_value),
    rate_operator: form.rate_operator,
    segment_account1: form.segment_account1.trim(),
    segment_account2: form.segment_account2.trim(),
    segment_account3: form.segment_account3.trim(),
    start_date: form.start_date,
    buying_rate: Number(form.buying_rate),
    selling_rate: Number(form.selling_rate),
    description: form.description.trim()
  }
}

async function submitForm() {
  saving.value = true
  clearFormErrors()
  try {
    const payload = buildPayload()
    const isCreate = editingId.value == null
    if (isCreate) {
      const res = await currencyApi.create(payload) as { message?: string }
      toast.add({ title: res.message, color: 'success', icon: 'i-lucide-check' })
    } else {
      const body: Record<string, unknown> = { ...payload }
      if (isVndRow.value) {
        delete body.code
      }
      const updateId = editingId.value
      if (updateId == null) return
      const res = await currencyApi.update(updateId, body) as { message?: string }
      toast.add({ title: res.message, color: 'success', icon: 'i-lucide-check' })
    }
    listGrid.reload()
    if (isCreate) {
      refreshForm()
    }
  } catch (e: unknown) {
    const list = getApiFieldErrors(e)
    if (list.length) {
      const next: Record<string, string> = {}
      for (const item of list) next[item.name] = item.message
      fieldErrors.value = next
      await nextTick()
      currencyFormRef.value?.setErrors(list)
    } else {
      toast.add({
        title: getApiErrorDisplay(e),
        color: 'error',
        icon: 'i-lucide-circle-alert'
      })
    }
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="flex flex-col gap-3">
    <CommonAgGrid
      :loading="loading"
      :pagination="true"
      :filters="true"
      :sortable="true"
      :actions="gridActions"
      :create="gridCreate"
      :refresh="true"
      :column-defs="columnDefs"
    >
      <template #form-modal-group>
        <UForm
          :key="formKey"
          ref="currencyFormRef"
          :schema="currencyFormSchema"
          :state="form"
          class="grid gap-4 sm:grid-cols-2"
        >
          <UFormField
            name="code"
            :label="t('pmsxCurrency.fieldCode')"
            :error="fieldErrors.code"
            :required="editingId == null"
            class="sm:col-span-1"
          >
            <UInput
              v-model="form.code"
              class="w-full uppercase"
              :disabled="editingId != null"
              placeholder="USD"
              maxlength="3"
            />
          </UFormField>
          <UFormField
            name="name"
            :label="t('pmsxCurrency.fieldName')"
            :error="fieldErrors.name"
            required
            class="sm:col-span-1"
          >
            <UInput
              v-model="form.name"
              class="w-full"
              maxlength="20"
            />
          </UFormField>
          <UFormField
            name="name_english"
            :label="t('pmsxCurrency.fieldNameEnglish')"
            :error="fieldErrors.name_english"
            class="sm:col-span-1"
          >
            <UInput
              v-model="form.name_english"
              class="w-full"
              maxlength="20"
            />
          </UFormField>
          <UFormField
            name="subunit"
            :label="t('pmsxCurrency.fieldSubunit')"
            :error="fieldErrors.subunit"
            class="sm:col-span-1"
          >
            <UInput
              v-model="form.subunit"
              class="w-full"
              maxlength="20"
            />
          </UFormField>
          <UFormField
            name="subunit_english"
            :label="t('pmsxCurrency.fieldSubunitEnglish')"
            :error="fieldErrors.subunit_english"
            class="sm:col-span-1"
          >
            <UInput
              v-model="form.subunit_english"
              class="w-full"
              maxlength="20"
            />
          </UFormField>
          <UFormField
            name="symbol"
            :label="t('pmsxCurrency.colSymbol')"
            :error="fieldErrors.symbol"
            class="sm:col-span-1"
          >
            <UInput
              v-model="form.symbol"
              class="w-full"
              maxlength="1"
            />
          </UFormField>
          <UFormField
            name="decimal_round"
            :label="t('pmsxCurrency.fieldDecimalRound')"
            :error="fieldErrors.decimal_round"
            class="sm:col-span-1"
          >
            <UInputNumber
              v-model="form.decimal_round"
              class="w-full"
              :min="0"
              :max="2"
              :step="1"
            />
          </UFormField>
          <UFormField
            name="money_diff_value"
            :label="t('pmsxCurrency.fieldMoneyDiffValue')"
            :error="fieldErrors.money_diff_value"
            class="sm:col-span-1"
          >
            <UInputNumber
              v-model="form.money_diff_value"
              class="w-full"
              :min="0"
              :step="0.01"
              :format-options="{ maximumFractionDigits: 2 }"
            />
          </UFormField>
          <UFormField
            name="vat_diff_value"
            :label="t('pmsxCurrency.fieldVatDiffValue')"
            :error="fieldErrors.vat_diff_value"
            class="sm:col-span-1"
          >
            <UInputNumber
              v-model="form.vat_diff_value"
              class="w-full"
              :min="0"
              :step="0.01"
              :format-options="{ maximumFractionDigits: 2 }"
            />
          </UFormField>
          <UFormField
            name="segment_account1"
            :label="t('pmsxCurrency.fieldSegmentAccount1')"
            :error="fieldErrors.segment_account1"
            class="sm:col-span-1"
          >
            <UInput v-model="form.segment_account1" class="w-full" maxlength="24" />
          </UFormField>
          <UFormField
            name="segment_account2"
            :label="t('pmsxCurrency.fieldSegmentAccount2')"
            :error="fieldErrors.segment_account2"
            class="sm:col-span-1"
          >
            <UInput v-model="form.segment_account2" class="w-full" maxlength="24" />
          </UFormField>
          <UFormField
            name="segment_account3"
            :label="t('pmsxCurrency.fieldSegmentAccount3')"
            :error="fieldErrors.segment_account3"
            class="sm:col-span-1"
          >
            <UInput v-model="form.segment_account3" class="w-full" maxlength="24" />
          </UFormField>
          <UFormField
            name="rate_operator"
            :label="t('pmsxCurrency.fieldRateOperator')"
            :error="fieldErrors.rate_operator"
            class="sm:col-span-1"
          >
            <UCheckbox
              v-model="form.rate_operator"
              :label="t('pmsxCurrency.fieldRateOperatorHint')"
            />
          </UFormField>

          <div class="sm:col-span-2 border-t border-default pt-2">
            <p class="mb-3 text-sm font-medium text-highlighted">
              {{ t('pmsxCurrency.detailSectionTitle') }}
            </p>
            <div class="grid gap-4 sm:grid-cols-2">
              <UFormField
                name="start_date"
                :label="t('pmsxCurrency.fieldStartDate')"
                :error="fieldErrors.start_date"
                class="sm:col-span-1"
              >
                <UInputDate
                  v-model="startDateForInput"
                  icon="i-lucide-calendar"
                  class="w-full"
                />
              </UFormField>
              <UFormField
                name="buying_rate"
                :label="t('pmsxCurrency.fieldBuyingRate')"
                :error="fieldErrors.buying_rate"
                class="sm:col-span-1"
              >
                <UInputNumber
                  v-model="form.buying_rate"
                  class="w-full"
                  :min="0"
                  :format-options="{ maximumFractionDigits: 5 }"
                />
              </UFormField>
              <UFormField
                name="selling_rate"
                :label="t('pmsxCurrency.fieldSellingRate')"
                :error="fieldErrors.selling_rate"
                class="sm:col-span-1"
              >
                <UInputNumber
                  v-model="form.selling_rate"
                  class="w-full"
                  :min="0"
                  :format-options="{ maximumFractionDigits: 5 }"
                />
              </UFormField>
              <UFormField
                name="description"
                :label="t('common.description')"
                :error="fieldErrors.description"
                class="sm:col-span-2"
              >
                <UTextarea
                  v-model="form.description"
                  class="w-full"
                  maxlength="192"
                />
              </UFormField>
            </div>
          </div>

          <UAlert
            v-if="isVndRow"
            color="neutral"
            variant="soft"
            icon="i-lucide-info"
            class="sm:col-span-2"
            :description="t('pmsxCurrency.vndHint')"
          />
        </UForm>
      </template>

      <template #form-modal-group-footer>
        <UButton
          :loading="saving"
          icon="i-lucide-save"
          @click="submitForm"
        >
          {{ t('common.save') }}
        </UButton>
      </template>
    </CommonAgGrid>
  </div>
</template>
