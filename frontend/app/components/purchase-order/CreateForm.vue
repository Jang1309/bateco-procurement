<script setup lang="ts">
import { type DateValue, getLocalTimeZone, today } from '@internationalized/date'
import { useTranslation } from 'i18next-vue'
import type { Raw } from 'vue'
import { useFormat } from '~/composables/useFormat'
import { calendarDateToIso } from '~/utils/dateInput'
import { purchaseOrderLineAmounts } from '~/utils/purchaseOrderAmounts'
import { getApiErrorDisplay, getApiFieldErrors, getApiMessage } from '~/utils/response'

/** Raw keeps ref() from unwrapping the date class, whose private fields the unwrapped type loses. */
type FormDate = Raw<DateValue>
type CodeName = { code: string, name: string }
type Tax = CodeName & { rate: number, price_include_tax: boolean }
type Options = {
  doc_no: string
  employee_label: string | null
  order_types: { id: number, name: string }[]
  purchase_types: CodeName[]
  payment_terms: CodeName[]
  ship_via: CodeName[]
  freight_terms: CodeName[]
  fob_points: CodeName[]
  currencies: { code: string, exchange_rate: number, decimals: number }[]
  taxes: Tax[]
}
type Supplier = CodeName & { id: number, address: string }
type Item = CodeName & { id: number, unit: string }
type Project = CodeName & { id: number, contract_no: string, sales_employee_name: string }
type Line = {
  key: number
  item: Item | null
  item_name: string
  unit: string
  specifications: string
  estimated_time_delivery: FormDate | null
  quantity: number | null
  unit_cost: number | null
  tax_code: string | null
  project: Project | null
  remark: string
}
type Payment = { key: number, description: string, payment_percent: number | null, estimated_payment_date: FormDate | null }

const BASE = '/purchase-orders'
/** B20Class TransType_PO code "Mua cho đơn vị nội bộ": the only type that has an internal unit. */
const INTERNAL_PURCHASE = '1'

const emit = defineEmits<{ saved: [] }>()

const { t } = useTranslation()
const { formatNumber } = useFormat()
const { $api } = useNuxtApp()
const toast = useToast()

const options = ref<Options | null>(null)
const loadError = ref('')
const saving = ref<'new' | 'close' | 'draft' | null>(null)
const errors = ref<Record<string, string>>({})

const root = useTemplateRef('root')

let nextKey = 0
const emptyLine = (): Line => ({
  key: nextKey++,
  item: null,
  item_name: '',
  unit: '',
  specifications: '',
  estimated_time_delivery: null,
  quantity: null,
  unit_cost: null,
  tax_code: null,
  project: null,
  remark: ''
})
const emptyPayment = (): Payment => ({ key: nextKey++, description: '', payment_percent: null, estimated_payment_date: null })
const emptyForm = () => ({
  doc_no: '',
  doc_date: today(getLocalTimeZone()) as FormDate | null,
  currency_code: 'VND',
  exchange_rate: 1 as number | null,
  order_type_id: 1,
  supplier: null as Supplier | null,
  address: '',
  description: '',
  payment_terms_code: null as string | null,
  ship_via_code: null as string | null,
  freight_terms_code: null as string | null,
  fob_point_code: null as string | null,
  delivery_location: '',
  link_file: '',
  purchase_type: undefined as string | undefined,
  internal_unit: null as Supplier | null,
  handover_date: null as FormDate | null,
  closed: false
})

const form = ref(emptyForm())
const lines = ref<Line[]>([emptyLine()])
const payments = ref<Payment[]>([])
/** Last number the server proposed. Left unchanged, the server picks the number at save time, so two users never clash. */
const suggestedDocNo = ref('')

async function load() {
  loadError.value = ''
  errors.value = {}
  form.value = emptyForm()
  lines.value = [emptyLine()]
  payments.value = []
  try {
    const res = await $api<{ data: Options }>(`${BASE}/create-options`)
    options.value = res.data
    form.value.doc_no = suggestedDocNo.value = res.data.doc_no
  } catch (err) {
    loadError.value = getApiErrorDisplay(err)
  }
}
onMounted(load)

watch(() => calendarDateToIso(form.value.doc_date), async (docDate) => {
  if (!docDate || !options.value || form.value.doc_no !== suggestedDocNo.value) return
  try {
    const res = await $api<{ data: { doc_no: string } }>(`${BASE}/next-doc-no`, { params: { doc_date: docDate } })
    if (calendarDateToIso(form.value.doc_date) === docDate && form.value.doc_no === suggestedDocNo.value) {
      form.value.doc_no = suggestedDocNo.value = res.data.doc_no
    }
  } catch {
    // The number is only a preview; the server assigns it when saving.
  }
})

function onSupplierChange(supplier: Supplier | null) {
  form.value.supplier = supplier
  form.value.address = supplier?.address ?? ''
}

const currency = computed(() => options.value?.currencies.find(c => c.code === form.value.currency_code))
function onCurrencyChange(code: string) {
  form.value.currency_code = code
  form.value.exchange_rate = currency.value?.exchange_rate ?? null
}

function onItemChange(line: Line, item: Item | null) {
  line.item = item
  line.item_name = item?.name ?? ''
  line.unit = item?.unit ?? ''
}

const taxByCode = computed(() => new Map(options.value?.taxes.map(tax => [tax.code, tax])))
const decimals = computed(() => currency.value?.decimals ?? 0)
const lineAmounts = computed(() => lines.value.map((line) => {
  const tax = line.tax_code ? taxByCode.value.get(line.tax_code) : undefined
  return purchaseOrderLineAmounts({ ...line, tax_rate: tax?.rate ?? 0, price_include_tax: tax?.price_include_tax ?? false }, decimals.value)
}))
const totals = computed(() => {
  const amount = lineAmounts.value.reduce((sum, l) => sum + l.amount, 0)
  const tax = lineAmounts.value.reduce((sum, l) => sum + l.amount3, 0)
  return { total_amount0: amount, total_amount3: tax, total_amount: amount + tax }
})
const money = (v: number) => formatNumber(Number(v.toFixed(decimals.value)))
const taxRate = (line: Line) => {
  const tax = line.tax_code ? taxByCode.value.get(line.tax_code) : undefined
  return tax ? `${formatNumber(Number((tax.rate * 100).toFixed(2)))}%` : ''
}

const isBlank = (line: Line) => !line.item && !line.item_name.trim() && !line.specifications.trim()
  && !line.project && !line.remark.trim() && line.quantity == null && line.unit_cost == null

function removeLine(index: number) {
  lines.value.splice(index, 1)
  if (!lines.value.length) lines.value.push(emptyLine())
}

// Line errors are keyed by position ("items.0.unit"), so they no longer fit once a row is added or removed.
watch(() => [lines.value.length, payments.value.length], () => {
  if (saving.value) return
  errors.value = Object.fromEntries(Object.entries(errors.value).filter(([name]) => !/^(items|payments)\./.test(name)))
})

/** Errors that have no field of their own on screen, or sit inside a table. */
const summaryErrors = computed(() => [...new Set(Object.entries(errors.value)
  .filter(([name]) => name === 'employee' || /^(items|payments)/.test(name))
  .map(([name, message]) => {
    const row = name.match(/^(items|payments)\.(\d+)\./)
    if (!row) return message
    const label = t(row[1] === 'items' ? 'purchaseOrder.form.lineNo' : 'purchaseOrder.form.paymentNo', { n: Number(row[2]) + 1 })
    return `${label}: ${message}`
  }))])

const text = (v: string) => v.trim() || null

async function save(mode: 'new' | 'close' | 'draft', close: () => void) {
  if (saving.value || !options.value) return
  saving.value = mode
  errors.value = {}
  const filled = lines.value.filter(line => !isBlank(line))
  lines.value = filled.length ? filled : [emptyLine()]
  const f = form.value
  const body = {
    draft: mode === 'draft',
    doc_no: f.doc_no.trim() === suggestedDocNo.value ? null : text(f.doc_no),
    doc_date: calendarDateToIso(f.doc_date) || null,
    currency_code: f.currency_code,
    exchange_rate: f.exchange_rate,
    order_type_id: f.order_type_id,
    customer_id: f.supplier?.id ?? null,
    address: text(f.address),
    description: text(f.description),
    payment_terms_code: f.payment_terms_code,
    ship_via_code: f.ship_via_code,
    freight_terms_code: f.freight_terms_code,
    fob_point_code: f.fob_point_code,
    delivery_location: text(f.delivery_location),
    link_file: text(f.link_file),
    purchase_type: f.purchase_type ?? null,
    internal_unit_id: f.purchase_type === INTERNAL_PURCHASE ? f.internal_unit?.id ?? null : null,
    handover_date: calendarDateToIso(f.handover_date) || null,
    closed: f.closed,
    items: filled.map(line => ({
      item_id: line.item?.id ?? null,
      item_name: text(line.item_name),
      unit: text(line.unit),
      specifications: text(line.specifications),
      estimated_time_delivery: calendarDateToIso(line.estimated_time_delivery) || null,
      quantity: line.quantity,
      unit_cost: line.unit_cost,
      tax_code: line.tax_code,
      product_id: line.project?.id ?? null,
      remark: text(line.remark)
    })),
    payments: payments.value.map(p => ({
      description: text(p.description),
      payment_percent: p.payment_percent,
      estimated_payment_date: calendarDateToIso(p.estimated_payment_date) || null
    }))
  }
  try {
    const res = await $api(BASE, { method: 'POST', body })
    toast.add({ title: getApiMessage(res) || t('common.saveSuccess'), color: 'success', icon: 'i-lucide-check' })
    emit('saved')
    if (mode === 'new') await load()
    else close()
  } catch (err) {
    const fields = getApiFieldErrors(err)
    if (fields.length) {
      errors.value = Object.fromEntries(fields.map(e => [e.name, e.message]))
      toast.add({ title: t('purchaseOrder.form.checkErrors'), color: 'error', icon: 'i-lucide-circle-alert' })
      await nextTick()
      root.value?.querySelector('[data-slot="error"], .po-errors')?.scrollIntoView({ block: 'center' })
    } else {
      toast.add({ title: getApiErrorDisplay(err), color: 'error', icon: 'i-lucide-circle-alert' })
    }
  } finally {
    saving.value = null
  }
}

defineExpose({ save, saving, ready: computed(() => options.value !== null && !loadError.value) })

const codeName = (row: CodeName) => (row.code ? `${row.code}: ${row.name}` : row.name)
const projectName = (p: Project) => [p.contract_no, p.name].filter(Boolean).join(' : ')
const orderTypeItems = computed(() => options.value?.order_types.map(o => ({ value: o.id, label: `${o.id}: ${o.name}` })) ?? [])
const purchaseTypeItems = computed(() => options.value?.purchase_types.map(o => ({ value: o.code, label: codeName(o) })) ?? [])
const taxItems = computed(() => options.value?.taxes.map(o => ({ value: o.code, label: o.code, description: o.name })) ?? [])
const RIGHT_SELECTS = [
  { model: 'payment_terms_code', options: 'payment_terms', label: 'payment_terms_form' },
  { model: 'ship_via_code', options: 'ship_via', label: 'ship_via' },
  { model: 'freight_terms_code', options: 'freight_terms', label: 'freight_terms' },
  { model: 'fob_point_code', options: 'fob_points', label: 'fob_point' }
] as const

// One look for every dropdown in this form, short lists and searchable catalogues alike.
const dropdownUi = {
  content: 'po-dropdown app-scroll',
  group: 'p-1.5',
  item: 'items-center gap-3 px-2.5 py-2 before:rounded-lg data-highlighted:not-data-disabled:before:bg-elevated data-[state=checked]:before:bg-primary/10',
  itemTrailingIcon: 'text-primary'
}
const dropdownPlacement = { align: 'start' as const, sideOffset: 6 }

const label = (field: string) => t(`purchaseOrder.col.${field}`)
const moneyLabel = (field: string) => `${label(field)} ${form.value.currency_code}`
const cell = (list: 'items' | 'payments', index: number, field: string) => {
  const message = errors.value[`${list}.${index}.${field}`]
  return message ? { color: 'error' as const, highlight: true, title: message } : {}
}
// stepSnapping off: with it on, reka rounds a typed 12,5 to the nearest step (13).
const numberInput = { increment: false, decrement: false, stepSnapping: false, min: 0, ui: { base: 'text-right tabular-nums' } }
const tabs = computed(() => [
  { label: t('purchaseOrder.tabLines'), badge: String(lines.value.filter(l => !isBlank(l)).length), slot: 'lines' as const },
  { label: t('purchaseOrder.tabPayments'), badge: String(payments.value.length), slot: 'payments' as const }
])
</script>

<template>
  <UAlert
    v-if="loadError"
    color="error"
    icon="i-lucide-circle-alert"
    :title="t('common.loadErrorTitle')"
    :description="loadError"
  />
  <div v-else-if="!options" class="po-form">
    <USkeleton class="h-96 w-full rounded-xl" />
    <USkeleton class="h-80 w-full rounded-xl" />
  </div>
  <UTheme
    v-else
    :props="{ select: { content: dropdownPlacement }, selectMenu: { content: dropdownPlacement } }"
    :ui="{ select: dropdownUi, selectMenu: dropdownUi }"
  >
    <div ref="root" class="po-form">
      <UAlert
        v-if="!options.employee_label || errors.employee"
        color="error"
        variant="subtle"
        icon="i-lucide-circle-alert"
        :title="errors.employee || t('purchaseOrder.form.noEmployee')"
      />

      <section class="po-head po-head--edit">
        <div class="po-head__col">
          <div class="po-edit-top">
            <UFormField
              :label="label('doc_date')"
              required
              :error="errors.doc_date"
              class="po-field"
            >
              <UInputDate v-model="form.doc_date" class="w-full" />
            </UFormField>
            <UFormField :label="label('doc_no')" :error="errors.doc_no" class="po-field">
              <UInput
                v-model="form.doc_no"
                maxlength="32"
                class="w-full"
                :ui="{ base: 'font-semibold text-primary' }"
              />
            </UFormField>
            <UFormField
              :label="label('currency_code')"
              required
              :error="errors.currency_code"
              class="po-field"
            >
              <USelect
                :model-value="form.currency_code"
                :items="options.currencies.map(c => c.code)"
                class="w-full"
                @update:model-value="onCurrencyChange(String($event))"
              />
            </UFormField>
            <UFormField
              :label="label('exchange_rate')"
              required
              :error="errors.exchange_rate"
              class="po-field"
            >
              <UInputNumber
                v-model="form.exchange_rate"
                v-bind="numberInput"
                :format-options="{ maximumFractionDigits: 5 }"
                :disabled="form.currency_code === 'VND'"
                class="w-full"
              />
            </UFormField>
          </div>

          <UFormField :label="label('employee_label')" class="po-field">
            <UInput :model-value="options.employee_label ?? ''" disabled class="w-full" />
          </UFormField>
          <UFormField
            :label="label('order_type')"
            required
            :error="errors.order_type_id"
            class="po-field"
          >
            <USelect v-model="form.order_type_id" :items="orderTypeItems" class="w-full" />
          </UFormField>
          <UFormField
            :label="label('supplier_name')"
            required
            :error="errors.customer_id"
            class="po-field"
          >
            <PurchaseOrderRemoteSelect
              :model-value="form.supplier"
              :url="`${BASE}/lookup/suppliers`"
              :display="codeName"
              :option="s => ({ label: s.name, code: s.code, description: s.address })"
              :placeholder="t('purchaseOrder.form.pickSupplier')"
              @update:model-value="onSupplierChange"
            />
          </UFormField>
          <UFormField :label="label('address')" :error="errors.address" class="po-field">
            <UInput v-model="form.address" maxlength="192" class="w-full" />
          </UFormField>
          <UFormField :label="label('content')" :error="errors.description" class="po-field po-field--grow">
            <UTextarea
              v-model="form.description"
              maxlength="254"
              :rows="3"
              class="size-full"
              :ui="{ base: 'h-full' }"
            />
          </UFormField>
        </div>

        <div class="po-head__col">
          <UFormField
            v-for="f in RIGHT_SELECTS"
            :key="f.model"
            :label="label(f.label)"
            :error="errors[f.model]"
            class="po-field"
          >
            <USelectMenu
              v-model="form[f.model]"
              :items="options[f.options].map(o => ({ value: o.code, label: codeName(o) }))"
              value-key="value"
              :search-input="false"
              clear
              class="w-full"
            />
          </UFormField>
          <UFormField :label="label('delivery_location')" :error="errors.delivery_location" class="po-field">
            <UInput v-model="form.delivery_location" maxlength="96" class="w-full" />
          </UFormField>
          <UFormField :label="label('link_file')" :error="errors.link_file" class="po-field">
            <UInput
              v-model="form.link_file"
              maxlength="1000"
              placeholder="https://"
              class="w-full"
            />
          </UFormField>
          <UFormField
            :label="label('purchase_type')"
            required
            :error="errors.purchase_type"
            class="po-field"
          >
            <USelect
              v-model="form.purchase_type"
              :items="purchaseTypeItems"
              :placeholder="t('purchaseOrder.form.pickPurchaseType')"
              class="w-full"
            />
          </UFormField>
          <UFormField
            v-if="form.purchase_type === INTERNAL_PURCHASE"
            :label="label('internal_unit')"
            required
            :error="errors.internal_unit_id"
            class="po-field"
          >
            <PurchaseOrderRemoteSelect
              v-model="form.internal_unit"
              :url="`${BASE}/lookup/suppliers`"
              :display="codeName"
              :option="s => ({ label: s.name, code: s.code })"
              :placeholder="t('purchaseOrder.form.pickInternalUnit')"
            />
          </UFormField>
          <UFormField v-else :label="label('internal_unit')" class="po-field">
            <UInput disabled class="w-full" />
          </UFormField>
        </div>
      </section>

      <UAlert
        v-if="summaryErrors.length"
        class="po-errors"
        color="error"
        variant="subtle"
        icon="i-lucide-circle-alert"
        :title="t('purchaseOrder.form.checkErrors')"
      >
        <template #description>
          <ul class="list-disc pl-4">
            <li v-for="message in summaryErrors" :key="message">
              {{ message }}
            </li>
          </ul>
        </template>
      </UAlert>

      <UTabs
        :items="tabs"
        variant="link"
        class="po-tabs"
        :ui="{ list: 'w-full', trigger: 'grow-0', content: 'mt-3' }"
      >
        <template #lines>
          <div class="po-edit-table po-edit-table--lines app-scroll">
            <table>
              <thead>
                <tr>
                  <th class="w-12 text-center">
                    #
                  </th>
                  <th class="po-req w-44">
                    {{ label('item_code') }}
                  </th>
                  <th class="w-72">
                    {{ label('item_name') }}
                  </th>
                  <th class="po-req w-24">
                    {{ label('unit') }}
                  </th>
                  <th class="w-80">
                    {{ label('specifications') }}
                  </th>
                  <th class="po-req w-40">
                    {{ label('estimated_time_delivery') }}
                  </th>
                  <th class="po-req w-32 text-right">
                    {{ label('quantity') }}
                  </th>
                  <th class="po-req w-40 text-right">
                    {{ moneyLabel('unit_cost') }}
                  </th>
                  <th class="w-40 text-right">
                    {{ moneyLabel('amount') }}
                  </th>
                  <th class="w-32">
                    {{ label('tax_code') }}
                  </th>
                  <th class="w-20 text-right">
                    {{ label('tax_rate') }}
                  </th>
                  <th class="w-40 text-right">
                    {{ moneyLabel('amount3') }}
                  </th>
                  <th class="po-req w-80">
                    {{ label('project_name') }}
                  </th>
                  <th class="w-44">
                    {{ label('sales_employee_name') }}
                  </th>
                  <th class="w-64">
                    {{ label('remark') }}
                  </th>
                  <th class="w-12" />
                </tr>
              </thead>
              <tbody>
                <tr v-for="(line, i) in lines" :key="line.key">
                  <td class="text-center text-muted tabular-nums">
                    {{ i + 1 }}
                  </td>
                  <td>
                    <PurchaseOrderRemoteSelect
                      :model-value="line.item"
                      url="/lookup/items"
                      :display="it => it.code"
                      :option="it => ({ label: it.name, code: it.code, description: it.unit })"
                      :placeholder="t('purchaseOrder.form.pickItem')"
                      :invalid="Boolean(errors[`items.${i}.item_id`])"
                      :aria-label="label('item_code')"
                      @update:model-value="onItemChange(line, $event)"
                    />
                  </td>
                  <td>
                    <UInput
                      v-model="line.item_name"
                      v-bind="cell('items', i, 'item_name')"
                      maxlength="254"
                      :aria-label="label('item_name')"
                      class="w-full"
                    />
                  </td>
                  <td>
                    <UInput
                      v-model="line.unit"
                      v-bind="cell('items', i, 'unit')"
                      maxlength="8"
                      :aria-label="label('unit')"
                      class="w-full"
                    />
                  </td>
                  <td>
                    <UTextarea
                      v-model="line.specifications"
                      v-bind="cell('items', i, 'specifications')"
                      maxlength="3000"
                      :rows="1"
                      autoresize
                      :maxrows="5"
                      :aria-label="label('specifications')"
                      class="w-full"
                    />
                  </td>
                  <td>
                    <UInputDate
                      v-model="line.estimated_time_delivery"
                      v-bind="cell('items', i, 'estimated_time_delivery')"
                      :aria-label="label('estimated_time_delivery')"
                      class="w-full"
                    />
                  </td>
                  <td>
                    <UInputNumber
                      v-model="line.quantity"
                      v-bind="{ ...numberInput, ...cell('items', i, 'quantity') }"
                      :format-options="{ maximumFractionDigits: 4 }"
                      :aria-label="label('quantity')"
                      class="w-full"
                    />
                  </td>
                  <td>
                    <UInputNumber
                      v-model="line.unit_cost"
                      v-bind="{ ...numberInput, ...cell('items', i, 'unit_cost') }"
                      :format-options="{ maximumFractionDigits: 5 }"
                      :aria-label="label('unit_cost')"
                      class="w-full"
                    />
                  </td>
                  <td class="po-edit-table__calc">
                    {{ money(lineAmounts[i]?.amount ?? 0) }}
                  </td>
                  <td>
                    <USelectMenu
                      v-model="line.tax_code"
                      :items="taxItems"
                      value-key="value"
                      description-key="description"
                      :filter-fields="['label', 'description']"
                      clear
                      :search-input="{ placeholder: t('purchaseOrder.form.searchPlaceholder'), icon: 'i-lucide-search' }"
                      :ui="{ content: 'po-dropdown app-scroll w-72' }"
                      :aria-label="label('tax_code')"
                      class="w-full"
                    />
                  </td>
                  <td class="po-edit-table__calc">
                    {{ taxRate(line) }}
                  </td>
                  <td class="po-edit-table__calc">
                    {{ money(lineAmounts[i]?.amount3 ?? 0) }}
                  </td>
                  <td>
                    <PurchaseOrderRemoteSelect
                      v-model="line.project"
                      :url="`${BASE}/lookup/projects`"
                      :display="projectName"
                      :option="p => ({ label: p.name, code: p.contract_no || p.code, description: p.sales_employee_name })"
                      :placeholder="t('purchaseOrder.form.pickProject')"
                      :invalid="Boolean(errors[`items.${i}.product_id`])"
                      :aria-label="label('project_name')"
                    />
                  </td>
                  <td class="truncate px-3 text-muted">
                    {{ line.project?.sales_employee_name }}
                  </td>
                  <td>
                    <UInput
                      v-model="line.remark"
                      v-bind="cell('items', i, 'remark')"
                      maxlength="1000"
                      :aria-label="label('remark')"
                      class="w-full"
                    />
                  </td>
                  <td class="text-center">
                    <UButton
                      icon="i-lucide-trash-2"
                      color="neutral"
                      variant="ghost"
                      :aria-label="t('purchaseOrder.form.removeLine')"
                      @click="removeLine(i)"
                    />
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <UButton
            :label="t('purchaseOrder.form.addLine')"
            icon="i-lucide-plus"
            color="neutral"
            variant="soft"
            class="mt-3"
            @click="lines.push(emptyLine())"
          />
        </template>

        <template #payments>
          <div v-if="payments.length" class="po-edit-table app-scroll">
            <table>
              <thead>
                <tr>
                  <th class="w-12 text-center">
                    #
                  </th>
                  <th class="po-req w-96">
                    {{ label('payment_description') }}
                  </th>
                  <th class="po-req w-32 text-right">
                    {{ label('payment_percent') }}
                  </th>
                  <th class="w-48 text-right">
                    {{ moneyLabel('amount') }}
                  </th>
                  <th class="w-56">
                    {{ label('estimated_payment_date') }}
                  </th>
                  <th class="w-12" />
                </tr>
              </thead>
              <tbody>
                <tr v-for="(p, i) in payments" :key="p.key">
                  <td class="text-center text-muted tabular-nums">
                    {{ i + 1 }}
                  </td>
                  <td>
                    <UInput
                      v-model="p.description"
                      v-bind="cell('payments', i, 'description')"
                      maxlength="64"
                      :aria-label="label('payment_description')"
                      class="w-full"
                    />
                  </td>
                  <td>
                    <UInputNumber
                      v-model="p.payment_percent"
                      v-bind="{ ...numberInput, ...cell('payments', i, 'payment_percent') }"
                      :max="100"
                      :format-options="{ maximumFractionDigits: 2 }"
                      :aria-label="label('payment_percent')"
                      class="w-full"
                    />
                  </td>
                  <td class="po-edit-table__calc">
                    {{ money(totals.total_amount * (p.payment_percent ?? 0) / 100) }}
                  </td>
                  <td>
                    <UInputDate
                      v-model="p.estimated_payment_date"
                      v-bind="cell('payments', i, 'estimated_payment_date')"
                      :aria-label="label('estimated_payment_date')"
                      class="w-full"
                    />
                  </td>
                  <td class="text-center">
                    <UButton
                      icon="i-lucide-trash-2"
                      color="neutral"
                      variant="ghost"
                      :aria-label="t('purchaseOrder.form.removeLine')"
                      @click="payments.splice(i, 1)"
                    />
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <p v-else class="py-6 text-muted">
            {{ t('purchaseOrder.form.noPayments') }}
          </p>
          <UButton
            :label="t('purchaseOrder.form.addPayment')"
            icon="i-lucide-plus"
            color="neutral"
            variant="soft"
            class="mt-3"
            @click="payments.push(emptyPayment())"
          />
        </template>
      </UTabs>

      <section class="po-foot">
        <div class="flex flex-col gap-3">
          <UFormField :label="label('handover_date')" :error="errors.handover_date" class="po-field po-field--wide">
            <UInputDate v-model="form.handover_date" class="w-full sm:w-56" />
          </UFormField>
          <UFormField :label="label('closed')" class="po-field po-field--wide">
            <UCheckbox v-model="form.closed" class="py-1.5" />
          </UFormField>
        </div>
        <dl class="po-foot__totals">
          <div v-for="(value, key) in totals" :key="key">
            <dt>{{ t(`purchaseOrder.total.${key}`) }}</dt>
            <dd>{{ money(value) }} {{ form.currency_code }}</dd>
          </div>
        </dl>
      </section>
    </div>
  </UTheme>
</template>
