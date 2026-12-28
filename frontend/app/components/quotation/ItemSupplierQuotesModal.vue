<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useTranslation } from 'i18next-vue'
import type { ItemSupplierQuote, ItemSupplierQuotesData } from '~/composables/useQuotationManagement'
import { formatNumber } from '~/composables/useFormat'
import { getApiErrorDisplay } from '~/utils/response'

const open = defineModel<boolean>('open', { required: true })

const props = defineProps<{
  itemCode?: string
  itemName?: string
  meta?: string
  load: () => Promise<ItemSupplierQuotesData>
}>()

const { t } = useTranslation()

const loading = ref(false)
const error = ref<string | null>(null)
const data = ref<ItemSupplierQuotesData | null>(null)

async function reload() {
  loading.value = true
  error.value = null
  try {
    data.value = await props.load()
  } catch (err: unknown) {
    error.value = getApiErrorDisplay(err)
  } finally {
    loading.value = false
  }
}

watch(open, (next) => {
  if (!next) return
  data.value = null
  void reload()
}, { immediate: true })

const REVIEW_STATUS: Record<string, { key: string, color: 'neutral' | 'info' | 'warning' | 'success' | 'error' }> = {
  draft: { key: 'common.statusDraft', color: 'neutral' },
  evaluating: { key: 'common.statusEvaluating', color: 'info' },
  pending_evaluation: { key: 'common.statusPendingEvaluation', color: 'info' },
  pending_approval: { key: 'quotationReview.statusPendingApproval', color: 'warning' },
  approved: { key: 'quotationReview.statusApproved', color: 'success' },
  rejected: { key: 'quotationReview.statusRejected', color: 'error' }
}

const review = computed(() => data.value?.review ?? null)
const reviewStatus = computed(() => {
  const status = review.value?.status ?? ''
  const meta = REVIEW_STATUS[status]
  return { label: meta ? t(meta.key) : status, color: meta?.color ?? 'neutral' }
})

// PR line that has not been put into any quotation request yet.
const notInRequest = computed(() => data.value != null && 'request_item_id' in data.value && data.value.request_item_id == null)
const quotes = computed(() => data.value?.quotes ?? [])
const recommended = computed(() => quotes.value.find(q => q.is_recommended) ?? null)

const num = (value: unknown) => (value == null || value === '' ? null : Number(value))
const fmt = (value: unknown, empty = '—') => formatNumber(value as number | string | null | undefined, empty)
const quoteValue = (q: ItemSupplierQuote, key: string) => q.quote?.[key]
const supplierName = (q: ItemSupplierQuote) => q.company_name || q.company_code || '—'
const currency = (q: ItemSupplierQuote) => String(q.quotation_header?.currency_code ?? '')

const lowestTotal = computed(() => {
  const totals = quotes.value.map(q => num(quoteValue(q, 'total_amount'))).filter((v): v is number => v != null && v > 0)
  return totals.length ? Math.min(...totals) : null
})

const isLowest = (q: ItemSupplierQuote) => lowestTotal.value != null && num(quoteValue(q, 'total_amount')) === lowestTotal.value

const scorePercent = (q: ItemSupplierQuote) => Math.max(0, Math.min(100, num(q.ai_score) ?? 0))
const scoreColor = (q: ItemSupplierQuote) => {
  const score = num(q.ai_score) ?? 0
  if (score >= 80) return 'success'
  if (score >= 60) return 'warning'
  return 'error'
}

const subtitle = computed(() => [props.itemCode, props.itemName].filter(Boolean).join(' · '))
</script>

<template>
  <CommonModal
    v-model:open="open"
    size="5xl"
    dismissible
  >
    <template #header>
      <div class="flex min-w-0 items-center gap-3">
        <div class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary/10">
          <UIcon
            name="i-lucide-scale"
            class="size-5 text-primary"
          />
        </div>
        <div class="min-w-0">
          <p class="font-semibold text-highlighted">
            {{ t('itemSupplierQuotes.title') }}
          </p>
          <div
            v-if="subtitle || meta"
            class="flex min-w-0 gap-1 text-sm text-muted"
          >
            <span
              v-if="subtitle"
              class="truncate"
              :title="subtitle"
            >{{ subtitle }}</span>
            <span
              v-if="meta"
              class="shrink-0"
            >{{ subtitle ? `· ${meta}` : meta }}</span>
          </div>
        </div>
      </div>
    </template>

    <template #body>
      <!-- Loading -->
      <div
        v-if="loading"
        class="space-y-3"
      >
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
          <USkeleton
            v-for="i in 3"
            :key="i"
            class="h-16 rounded-lg"
          />
        </div>
        <USkeleton
          v-for="i in 2"
          :key="`q-${i}`"
          class="h-32 rounded-lg"
        />
      </div>

      <!-- Error -->
      <UAlert
        v-else-if="error"
        color="error"
        variant="subtle"
        icon="i-lucide-circle-alert"
        :title="error"
        :actions="[{ label: t('common.retry'), onClick: () => reload() }]"
      />

      <!-- PR line not in any RFQ -->
      <div
        v-else-if="notInRequest"
        class="flex flex-col items-center gap-3 py-12 text-center"
      >
        <div class="flex size-14 items-center justify-center rounded-full bg-elevated">
          <UIcon
            name="i-lucide-file-search"
            class="size-7 text-muted"
          />
        </div>
        <div>
          <p class="font-medium text-highlighted">
            {{ t('itemSupplierQuotes.notInRequestTitle') }}
          </p>
          <p class="mt-1 max-w-md text-sm text-muted">
            {{ t('itemSupplierQuotes.notInRequest') }}
          </p>
        </div>
      </div>

      <div
        v-else-if="data"
        class="space-y-4"
      >
        <!-- Summary -->
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
          <div class="rounded-lg border border-default p-3">
            <p class="text-xs text-muted">
              {{ t('itemSupplierQuotes.quotationRequest') }}
            </p>
            <p class="mt-1 truncate font-medium text-highlighted">
              {{ data.quotation_request_code || '—' }}
            </p>
          </div>
          <div class="rounded-lg border border-default p-3">
            <p class="text-xs text-muted">
              {{ t('itemSupplierQuotes.quoteCount') }}
            </p>
            <p class="mt-1 font-medium text-highlighted">
              {{ quotes.length }}
            </p>
          </div>
          <div class="rounded-lg border border-default p-3">
            <p class="text-xs text-muted">
              {{ t('itemSupplierQuotes.lowestTotal') }}
            </p>
            <p class="mt-1 font-medium text-highlighted">
              {{ fmt(lowestTotal) }}
            </p>
          </div>
        </div>

        <!-- AI recommendation -->
        <div
          v-if="review"
          class="rounded-lg border border-primary/30 bg-primary/5 p-4"
        >
          <div class="flex flex-wrap items-center gap-2">
            <UIcon
              name="i-lucide-sparkles"
              class="size-4 text-primary"
            />
            <span class="font-medium text-highlighted">
              {{ recommended ? t('itemSupplierQuotes.aiRecommends', { supplier: supplierName(recommended) }) : t('itemSupplierQuotes.aiRecommendationTitle') }}
            </span>
            <span class="ml-auto flex items-center gap-2 text-xs text-muted">
              {{ review.code }}
              <UBadge
                :color="reviewStatus.color"
                variant="subtle"
                size="sm"
              >
                {{ reviewStatus.label }}
              </UBadge>
            </span>
          </div>
          <p class="mt-2 text-sm leading-relaxed whitespace-pre-line text-default">
            {{ review.recommendation_reason || t('itemSupplierQuotes.noRecommendation') }}
          </p>
        </div>
        <div
          v-else
          class="flex items-center gap-2 rounded-lg border-2 border-dashed border-accented p-3 text-sm text-muted"
        >
          <UIcon
            name="i-lucide-info"
            class="size-4 shrink-0"
          />
          {{ t('itemSupplierQuotes.noReview') }}
        </div>

        <!-- Supplier quotes -->
        <div
          v-if="!quotes.length"
          class="flex flex-col items-center gap-2 py-8 text-center text-sm text-muted"
        >
          <UIcon
            name="i-lucide-inbox"
            class="size-7"
          />
          {{ t('itemSupplierQuotes.noQuotes') }}
        </div>

        <div
          v-else
          class="space-y-3"
        >
          <div
            v-for="q in quotes"
            :key="q.quotation_item_id"
            class="rounded-lg border p-4"
            :class="q.is_recommended ? 'border-primary/50 ring-1 ring-primary/20' : 'border-default'"
          >
            <!-- Supplier row -->
            <div class="flex flex-wrap items-start gap-3">
              <div
                class="flex size-8 shrink-0 items-center justify-center rounded-full text-sm font-semibold"
                :class="q.ai_rank === 1 ? 'bg-primary text-inverted' : 'bg-elevated text-muted'"
              >
                {{ q.ai_rank ?? '–' }}
              </div>
              <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                  <span class="font-medium text-highlighted">{{ supplierName(q) }}</span>
                  <UBadge
                    v-if="q.is_recommended"
                    color="primary"
                    variant="subtle"
                    size="sm"
                    icon="i-lucide-sparkles"
                  >
                    {{ t('itemSupplierQuotes.recommended') }}
                  </UBadge>
                  <UBadge
                    v-if="q.is_selected"
                    color="success"
                    variant="subtle"
                    size="sm"
                    icon="i-lucide-check"
                  >
                    {{ t('itemSupplierQuotes.selected') }}
                  </UBadge>
                  <UBadge
                    v-if="isLowest(q) && quotes.length > 1"
                    color="info"
                    variant="subtle"
                    size="sm"
                  >
                    {{ t('itemSupplierQuotes.lowestBadge') }}
                  </UBadge>
                </div>
                <p class="mt-0.5 text-xs text-muted">
                  {{ [q.quotation_code, q.company_name ? q.company_code : ''].filter(Boolean).join(' · ') }}
                </p>
              </div>
              <div
                v-if="q.ai_score != null"
                class="w-40 shrink-0"
              >
                <div class="flex items-baseline justify-between text-xs text-muted">
                  <span>{{ t('itemSupplierQuotes.aiScore') }}</span>
                  <span class="text-base font-semibold text-highlighted">{{ fmt(q.ai_score) }}</span>
                </div>
                <UProgress
                  :model-value="scorePercent(q)"
                  :color="scoreColor(q)"
                  size="sm"
                  class="mt-1"
                />
              </div>
            </div>

            <!-- Price + terms -->
            <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-2 text-sm sm:grid-cols-4">
              <div>
                <dt class="text-xs text-muted">
                  {{ t('itemSupplierQuotes.unitPriceBeforeTax') }}
                </dt>
                <dd class="font-medium tabular-nums">
                  {{ fmt(quoteValue(q, 'unit_price_before_tax')) }} <span class="text-xs text-muted">{{ currency(q) }}</span>
                </dd>
              </div>
              <div>
                <dt class="text-xs text-muted">
                  {{ t('itemSupplierQuotes.unitPriceAfterTax') }}
                </dt>
                <dd class="font-medium tabular-nums">
                  {{ fmt(quoteValue(q, 'unit_price_after_tax')) }}
                  <span class="text-xs text-muted">({{ t('itemSupplierQuotes.vatShort') }} {{ fmt(quoteValue(q, 'vat_rate')) }}%)</span>
                </dd>
              </div>
              <div>
                <dt class="text-xs text-muted">
                  {{ t('itemSupplierQuotes.totalAmountVnd') }}
                </dt>
                <dd class="font-semibold tabular-nums text-highlighted">
                  {{ fmt(quoteValue(q, 'total_amount')) }}
                </dd>
              </div>
              <div>
                <dt class="text-xs text-muted">
                  {{ t('itemSupplierQuotes.leadTimeDays') }}
                </dt>
                <dd class="font-medium tabular-nums">
                  {{ fmt(q.lead_time_days) }}
                </dd>
              </div>
              <div>
                <dt class="text-xs text-muted">
                  {{ t('itemSupplierQuotes.origin') }}
                </dt>
                <dd class="truncate">
                  {{ q.origin || '—' }}
                </dd>
              </div>
              <div class="col-span-2 sm:col-span-3">
                <dt class="text-xs text-muted">
                  {{ t('itemSupplierQuotes.manufacturer') }}
                </dt>
                <dd class="truncate">
                  {{ q.manufacturer || '—' }}
                </dd>
              </div>
            </dl>

            <!-- AI assessment -->
            <div
              v-if="q.ai_evaluation_reason"
              class="mt-3 rounded-md bg-elevated/60 p-3 text-sm"
            >
              <p class="mb-1 flex items-center gap-1.5 text-xs font-medium text-muted">
                <UIcon
                  name="i-lucide-bot"
                  class="size-3.5"
                />
                {{ t('itemSupplierQuotes.aiReason') }}
              </p>
              <p class="leading-relaxed whitespace-pre-line">
                {{ q.ai_evaluation_reason }}
              </p>
            </div>
          </div>
        </div>
      </div>
    </template>
  </CommonModal>
</template>
