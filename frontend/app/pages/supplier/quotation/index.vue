<script setup lang="ts">
import type { QuotationItemForReply, SupplierQuotationRow } from '~/composables/useQuotationManagement'
import './supplier-quotation.page.css'
import { useSupplierQuotationPage } from './useSupplierQuotationPage'

definePageMeta({ layout: 'supplier', middleware: 'auth' })

const {
  t,
  formatDate,
  formatDateTime,
  intlLocale,
  resolveQuotationStatusDisplayLabel,
  getQuotationRowClass,
  statusBadgeColor,
  colLabel,
  loading,
  statusTabItems,
  activeStatusTab,
  selectedStatusItem,
  statusSelectWidthCh,
  gridActions,
  getRowId,
  columnDefs,
  sqReplyCardUi,
  replyHeaderFieldIcon,
  replyHeaderInfoAccent,
  replyModalDocSubtitle,
  replyModalStatusLabel,
  buildReplyModalHeaderFields,
  modalQuotationStatus,
  replyReadOnly,
  replyItemsError,
  replyItemsLoading,
  replyItemColumnDefs,
  showReplyItemsRowActions,
  replyItemsGridActions,
  onReplyGridReady,
  replySubmitting,
  selectedRow,
  showSubmitReplyButton,
  submitReply,
  assignedQuoterLabel,
  currencyRateFieldError,
  selectedCurrency,
  selectedCurrencyCode,
  currencySelectItems,
  currenciesLoading,
  onCurrencySelected,
  currencyRateDraft,
  onCurrencyRateFocusIn,
  onCurrencyRateBlur,
  onCurrencyRateDraftInput,
  selectedCurrencyAmountLabel,
  replyDocumentTotalFields,
  replyHeaderLookupsLoading,
  replyDescription,
  replyPaymentTermsCode,
  replyShipViaCode,
  replyFreightTermsCode,
  replyFobPointCode,
  replyPortOfLoading,
  paymentTermSelectItems,
  shipViaSelectItems,
  freightTermSelectItems,
  fobPointSelectItems,
  resolveLookupLabel,
  paymentTermOptions,
  shipViaOptions,
  freightTermOptions,
  fobPointOptions,
  replyTextFieldModalOpen,
  replyTextFieldModalEditable,
  replyTextFieldModalUseTextarea,
  replyTextFieldModalShowSave,
  replyTextFieldModalTitle,
  replyTextFieldModalMaxLength,
  replyTextFieldDraft,
  onReplyTextFieldModalClosed,
  saveReplyTextFieldModal,
  onListGridReady,
} = useSupplierQuotationPage()
</script>

<template>
  <div class="flex flex-col">
    <CommonAgGrid
      :pagination="true"
      :filters="true"
      :sortable="true"
      :actions="gridActions"
      :checkbox="false"
      :refresh="true"
      :loading="loading"
      :column-defs="columnDefs"
      :form-modal-title="t('supplierPortal.replyModalTitle')"
      :get-row-id="getRowId"
      :get-row-class="(p: { data?: unknown }) => getQuotationRowClass(p.data as Record<string, unknown> | undefined)"
      :tree-data="activeStatusTab === 'all' ? 'status' : false"
      @grid-ready="onListGridReady"
    >
      <template #extra-actions>
        <USelect
          v-model="activeStatusTab"
          :items="statusTabItems"
          value-key="value"
          label-key="label"
          :placeholder="t('common.all')"
          size="lg"
          class="w-auto"
          :style="{ width: `${statusSelectWidthCh}ch` }"
        >
          <template #leading>
            <UIcon
              v-if="selectedStatusItem?.icon"
              :name="selectedStatusItem.icon"
              class="size-4 text-dimmed"
            />
          </template>
        </USelect>
      </template>

      <template #form-modal-group="{ row }">
        <div
          v-if="row"
          class="sq-reply-modal"
        >
          <UCard
            class="qr-rfq-card shrink-0"
            :ui="sqReplyCardUi"
          >
            <template #header>
              <div class="qr-rfq-card__header-row">
                <div class="qr-rfq-card__title-group">
                  <div class="qr-rfq-card__icon">
                    <UIcon name="i-lucide-file-badge" class="size-5" />
                  </div>
                  <div class="min-w-0">
                    <p class="qr-rfq-card__title">
                      {{ t('quotation.cardQuotationHeaderInfo') }}
                    </p>
                    <p
                      v-if="replyModalDocSubtitle(row as SupplierQuotationRow)"
                      class="qr-rfq-card__subtitle"
                    >
                      {{ replyModalDocSubtitle(row as SupplierQuotationRow) }}
                    </p>
                  </div>
                </div>
                <UBadge
                  :color="statusBadgeColor(modalQuotationStatus(row as SupplierQuotationRow))"
                  variant="subtle"
                  class="qr-rfq-card__status"
                >
                  {{ replyModalStatusLabel(row as SupplierQuotationRow) }}
                </UBadge>
              </div>
            </template>

            <div class="qr-rfq-card__body">
              <div class="qr-info-grid">
                <div
                  v-for="field in buildReplyModalHeaderFields(row as SupplierQuotationRow)"
                  :key="field.key"
                  class="qr-info-field"
                  :class="[
                    replyHeaderInfoAccent(field.key).card,
                    field.wide ? 'qr-info-field--wide' : ''
                  ]"
                >
                  <div
                    class="qr-info-field__icon-box"
                    :class="replyHeaderInfoAccent(field.key).iconBox"
                  >
                    <UIcon
                      :name="replyHeaderFieldIcon(field.key)"
                      class="qr-info-field__icon"
                      :class="replyHeaderInfoAccent(field.key).icon"
                    />
                  </div>
                  <div class="qr-info-field__content">
                    <p class="qr-info-field__label">
                      {{ field.label }}
                    </p>
                    <p
                      class="qr-info-field__value"
                      :class="{
                        'qr-info-field__value--mono': field.mono,
                        'qr-info-field__value--emphasis': field.emphasis
                      }"
                    >
                      {{ field.value }}
                    </p>
                  </div>
                </div>

                <div
                  class="qr-info-field"
                  :class="replyHeaderInfoAccent('quoter_user_id').card"
                >
                  <div
                    class="qr-info-field__icon-box"
                    :class="replyHeaderInfoAccent('quoter_user_id').iconBox"
                  >
                    <UIcon
                      :name="replyHeaderFieldIcon('quoter_user_id')"
                      class="qr-info-field__icon"
                      :class="replyHeaderInfoAccent('quoter_user_id').icon"
                    />
                  </div>
                  <div class="qr-info-field__content">
                    <p class="qr-info-field__label">
                      {{ t('supplierPortal.quoterFieldLabel') }}
                    </p>
                    <p class="qr-info-field__value">
                      {{ assignedQuoterLabel }}
                    </p>
                  </div>
                </div>

                <div
                  v-if="!replyReadOnly"
                  class="qr-info-field qr-info-field--editable"
                  :class="replyHeaderInfoAccent('currency_code').card"
                >
                  <div
                    class="qr-info-field__icon-box"
                    :class="replyHeaderInfoAccent('currency_code').iconBox"
                  >
                    <UIcon
                      :name="replyHeaderFieldIcon('currency_code')"
                      class="qr-info-field__icon"
                      :class="replyHeaderInfoAccent('currency_code').icon"
                    />
                  </div>
                  <div class="qr-info-field__content">
                    <UFormField
                      :label="t('supplierPortal.currencyLabel')"
                      class="w-full space-y-1"
                    >
                      <USelect
                        v-model="selectedCurrencyCode"
                        :items="currencySelectItems"
                        value-key="value"
                        label-key="label"
                        :placeholder="t('supplierPortal.currencyPlaceholder')"
                        :loading="currenciesLoading"
                        :disabled="currenciesLoading"
                        class="w-full"
                        @update:model-value="onCurrencySelected"
                      />
                    </UFormField>
                  </div>
                </div>

                <div
                  v-else
                  class="qr-info-field"
                  :class="replyHeaderInfoAccent('currency_code').card"
                >
                  <div
                    class="qr-info-field__icon-box"
                    :class="replyHeaderInfoAccent('currency_code').iconBox"
                  >
                    <UIcon
                      :name="replyHeaderFieldIcon('currency_code')"
                      class="qr-info-field__icon"
                      :class="replyHeaderInfoAccent('currency_code').icon"
                    />
                  </div>
                  <div class="qr-info-field__content">
                    <p class="qr-info-field__label">
                      {{ t('supplierPortal.currencyLabel') }}
                    </p>
                    <p class="qr-info-field__value">
                      {{ selectedCurrency?.name || selectedCurrency?.code || 'VND' }}
                    </p>
                  </div>
                </div>

                <div
                  v-if="!replyReadOnly"
                  class="qr-info-field qr-info-field--editable"
                  :class="replyHeaderInfoAccent('currency_rate').card"
                >
                  <div
                    class="qr-info-field__icon-box"
                    :class="replyHeaderInfoAccent('currency_rate').iconBox"
                  >
                    <UIcon
                      :name="replyHeaderFieldIcon('currency_rate')"
                      class="qr-info-field__icon"
                      :class="replyHeaderInfoAccent('currency_rate').icon"
                    />
                  </div>
                  <div class="qr-info-field__content">
                    <UFormField
                      :label="t('supplierPortal.currencyRateLabel')"
                      :error="currencyRateFieldError"
                      class="w-full space-y-1"
                      @focusin="onCurrencyRateFocusIn"
                    >
                      <UInput
                        :model-value="currencyRateDraft"
                        type="text"
                        inputmode="decimal"
                        class="w-full"
                        @blur="onCurrencyRateBlur"
                        @update:model-value="onCurrencyRateDraftInput"
                      />
                    </UFormField>
                  </div>
                </div>

                <div
                  v-else
                  class="qr-info-field"
                  :class="replyHeaderInfoAccent('currency_rate').card"
                >
                  <div
                    class="qr-info-field__icon-box"
                    :class="replyHeaderInfoAccent('currency_rate').iconBox"
                  >
                    <UIcon
                      :name="replyHeaderFieldIcon('currency_rate')"
                      class="qr-info-field__icon"
                      :class="replyHeaderInfoAccent('currency_rate').icon"
                    />
                  </div>
                  <div class="qr-info-field__content">
                    <p class="qr-info-field__label">
                      {{ t('supplierPortal.currencyRateLabel') }}
                    </p>
                    <p class="qr-info-field__value">
                      {{ selectedCurrencyAmountLabel }}
                    </p>
                  </div>
                </div>

                <div
                  class="qr-info-field qr-info-field--span-2"
                  :class="[
                    replyHeaderInfoAccent('description').card,
                    !replyReadOnly ? 'qr-info-field--editable' : ''
                  ]"
                >
                  <div
                    class="qr-info-field__icon-box"
                    :class="replyHeaderInfoAccent('description').iconBox"
                  >
                    <UIcon
                      :name="replyHeaderFieldIcon('description')"
                      class="qr-info-field__icon"
                      :class="replyHeaderInfoAccent('description').icon"
                    />
                  </div>
                  <div class="qr-info-field__content">
                    <UFormField
                      v-if="!replyReadOnly"
                      :label="t('common.content')"
                      class="w-full space-y-1"
                    >
                      <UTextarea
                        v-model="replyDescription"
                        :rows="2"
                        class="w-full"
                      />
                    </UFormField>
                    <template v-else>
                      <p class="qr-info-field__label">
                        {{ t('common.content') }}
                      </p>
                      <p class="qr-info-field__value qr-info-field__value--pre">
                        {{ replyDescription || '—' }}
                      </p>
                    </template>
                  </div>
                </div>

                <div
                  class="qr-info-field"
                  :class="[
                    replyHeaderInfoAccent('ship_via_code').card,
                    !replyReadOnly ? 'qr-info-field--editable' : ''
                  ]"
                >
                  <div
                    class="qr-info-field__icon-box"
                    :class="replyHeaderInfoAccent('ship_via_code').iconBox"
                  >
                    <UIcon
                      :name="replyHeaderFieldIcon('ship_via_code')"
                      class="qr-info-field__icon"
                      :class="replyHeaderInfoAccent('ship_via_code').icon"
                    />
                  </div>
                  <div class="qr-info-field__content">
                    <UFormField
                      v-if="!replyReadOnly"
                      :label="t('supplierPortal.fieldShipVia')"
                      class="w-full space-y-1"
                    >
                      <USelect
                        v-model="replyShipViaCode"
                        :items="shipViaSelectItems"
                        :key="`ship-via-${intlLocale}`"
                        value-key="value"
                        label-key="label"
                        :placeholder="t('supplierPortal.lookupPlaceholder')"
                        :loading="replyHeaderLookupsLoading"
                        class="w-full"
                      />
                    </UFormField>
                    <template v-else>
                      <p class="qr-info-field__label">
                        {{ t('supplierPortal.fieldShipVia') }}
                      </p>
                      <p class="qr-info-field__value">
                        {{ resolveLookupLabel(replyShipViaCode, shipViaOptions) || '—' }}
                      </p>
                    </template>
                  </div>
                </div>

                <div
                  class="qr-info-field qr-info-field--span-2"
                  :class="[
                    replyHeaderInfoAccent('payment_terms_code').card,
                    !replyReadOnly ? 'qr-info-field--editable' : ''
                  ]"
                >
                  <div
                    class="qr-info-field__icon-box"
                    :class="replyHeaderInfoAccent('payment_terms_code').iconBox"
                  >
                    <UIcon
                      :name="replyHeaderFieldIcon('payment_terms_code')"
                      class="qr-info-field__icon"
                      :class="replyHeaderInfoAccent('payment_terms_code').icon"
                    />
                  </div>
                  <div class="qr-info-field__content">
                    <UFormField
                      v-if="!replyReadOnly"
                      :label="t('supplierPortal.fieldPaymentTerms')"
                      class="w-full space-y-1"
                    >
                      <USelect
                        v-model="replyPaymentTermsCode"
                        :items="paymentTermSelectItems"
                        :key="`payment-terms-${intlLocale}`"
                        value-key="value"
                        label-key="label"
                        :placeholder="t('supplierPortal.lookupPlaceholder')"
                        :loading="replyHeaderLookupsLoading"
                        class="w-full"
                      />
                    </UFormField>
                    <template v-else>
                      <p class="qr-info-field__label">
                        {{ t('supplierPortal.fieldPaymentTerms') }}
                      </p>
                      <p class="qr-info-field__value">
                        {{ resolveLookupLabel(replyPaymentTermsCode, paymentTermOptions) || '—' }}
                      </p>
                    </template>
                  </div>
                </div>

                <div
                  class="qr-info-field qr-info-field--span-2"
                  :class="[
                    replyHeaderInfoAccent('freight_terms_code').card,
                    !replyReadOnly ? 'qr-info-field--editable' : ''
                  ]"
                >
                  <div
                    class="qr-info-field__icon-box"
                    :class="replyHeaderInfoAccent('freight_terms_code').iconBox"
                  >
                    <UIcon
                      :name="replyHeaderFieldIcon('freight_terms_code')"
                      class="qr-info-field__icon"
                      :class="replyHeaderInfoAccent('freight_terms_code').icon"
                    />
                  </div>
                  <div class="qr-info-field__content">
                    <UFormField
                      v-if="!replyReadOnly"
                      :label="t('supplierPortal.fieldFreightTerms')"
                      class="w-full space-y-1"
                    >
                      <USelect
                        v-model="replyFreightTermsCode"
                        :items="freightTermSelectItems"
                        :key="`freight-terms-${intlLocale}`"
                        value-key="value"
                        label-key="label"
                        :placeholder="t('supplierPortal.lookupPlaceholder')"
                        :loading="replyHeaderLookupsLoading"
                        class="w-full"
                      />
                    </UFormField>
                    <template v-else>
                      <p class="qr-info-field__label">
                        {{ t('supplierPortal.fieldFreightTerms') }}
                      </p>
                      <p class="qr-info-field__value">
                        {{ resolveLookupLabel(replyFreightTermsCode, freightTermOptions) || '—' }}
                      </p>
                    </template>
                  </div>
                </div>

                <div
                  class="qr-info-field qr-info-field--span-2"
                  :class="[
                    replyHeaderInfoAccent('fob_point_code').card,
                    !replyReadOnly ? 'qr-info-field--editable' : ''
                  ]"
                >
                  <div
                    class="qr-info-field__icon-box"
                    :class="replyHeaderInfoAccent('fob_point_code').iconBox"
                  >
                    <UIcon
                      :name="replyHeaderFieldIcon('fob_point_code')"
                      class="qr-info-field__icon"
                      :class="replyHeaderInfoAccent('fob_point_code').icon"
                    />
                  </div>
                  <div class="qr-info-field__content">
                    <UFormField
                      v-if="!replyReadOnly"
                      :label="t('supplierPortal.fieldFobPoint')"
                      class="w-full space-y-1"
                    >
                      <USelect
                        v-model="replyFobPointCode"
                        :items="fobPointSelectItems"
                        :key="`fob-point-${intlLocale}`"
                        value-key="value"
                        label-key="label"
                        :placeholder="t('supplierPortal.lookupPlaceholder')"
                        :loading="replyHeaderLookupsLoading"
                        class="w-full"
                      />
                    </UFormField>
                    <template v-else>
                      <p class="qr-info-field__label">
                        {{ t('supplierPortal.fieldFobPoint') }}
                      </p>
                      <p class="qr-info-field__value">
                        {{ resolveLookupLabel(replyFobPointCode, fobPointOptions) || '—' }}
                      </p>
                    </template>
                  </div>
                </div>

                <div
                  class="qr-info-field qr-info-field--span-2"
                  :class="[
                    replyHeaderInfoAccent('port_of_loading').card,
                    !replyReadOnly ? 'qr-info-field--editable' : ''
                  ]"
                >
                  <div
                    class="qr-info-field__icon-box"
                    :class="replyHeaderInfoAccent('port_of_loading').iconBox"
                  >
                    <UIcon
                      :name="replyHeaderFieldIcon('port_of_loading')"
                      class="qr-info-field__icon"
                      :class="replyHeaderInfoAccent('port_of_loading').icon"
                    />
                  </div>
                  <div class="qr-info-field__content">
                    <UFormField
                      v-if="!replyReadOnly"
                      :label="t('supplierPortal.fieldPortOfLoading')"
                      class="w-full space-y-1"
                    >
                      <UTextarea
                        v-model="replyPortOfLoading"
                        :rows="3"
                        class="w-full"
                      />
                    </UFormField>
                    <template v-else>
                      <p class="qr-info-field__label">
                        {{ t('supplierPortal.fieldPortOfLoading') }}
                      </p>
                      <p class="qr-info-field__value qr-info-field__value--pre">
                        {{ replyPortOfLoading || '—' }}
                      </p>
                    </template>
                  </div>
                </div>

                <div
                  v-for="field in replyDocumentTotalFields"
                  :key="field.key"
                  class="qr-info-field"
                  :class="replyHeaderInfoAccent('total_amount').card"
                >
                  <div
                    class="qr-info-field__icon-box"
                    :class="replyHeaderInfoAccent('total_amount').iconBox"
                  >
                    <UIcon
                      name="i-lucide-calculator"
                      class="qr-info-field__icon"
                      :class="replyHeaderInfoAccent('total_amount').icon"
                    />
                  </div>
                  <div class="qr-info-field__content">
                    <p class="qr-info-field__label">
                      {{ field.label }}
                    </p>
                    <p class="qr-info-field__value">
                      {{ field.value }}
                    </p>
                  </div>
                </div>
              </div>
            </div>
          </UCard>

          <div
            v-if="(row as SupplierQuotationRow).cancel_reason"
            class="sq-reply-modal__alert rounded-md border border-warning/40 bg-warning/10 px-3 py-2 text-sm"
          >
            <span class="text-dimmed">{{ colLabel('cancel_reason') }}:</span>
            {{ (row as SupplierQuotationRow).cancel_reason }}
          </div>

          <div class="sq-reply-modal__grid-wrap">
            <UAlert
              v-if="replyItemsError"
              color="error"
              icon="i-lucide-circle-alert"
              :title="t('common.loadErrorTitle')"
              :description="replyItemsError"
            />
            <CommonAgGrid
              :pagination="true"
              :filters="true"
              :sortable="true"
              :actions="showReplyItemsRowActions ? replyItemsGridActions : false"
              :checkbox="false"
              :loading="replyItemsLoading"
              :column-defs="replyItemColumnDefs"
              :get-row-id="(p: { data?: QuotationItemForReply }) => p.data?.id != null ? String(p.data.id) : ''"
              :get-row-class="(p: { data?: unknown }) => getQuotationRowClass(p.data as Record<string, unknown> | undefined)"
              @grid-ready="onReplyGridReady"
            />
          </div>
        </div>
      </template>

      <template #form-modal-group-footer>
        <UButton
          v-if="showSubmitReplyButton"
          :label="t('supplierPortal.submitReply')"
          icon="i-lucide-send"
          color="primary"
          :loading="replySubmitting"
          :disabled="replySubmitting || replyItemsLoading || !selectedRow"
          @click="submitReply"
        />
      </template>
    </CommonAgGrid>
  </div>

  <CommonModal
    v-model:open="replyTextFieldModalOpen"
    size="lg"
    :title="replyTextFieldModalTitle"
    @closed="onReplyTextFieldModalClosed"
  >
    <template #body>
      <UTextarea
        v-if="replyTextFieldModalUseTextarea"
        v-model="replyTextFieldDraft"
        :rows="8"
        class="w-full"
        :maxlength="replyTextFieldModalMaxLength"
        :placeholder="t('supplierPortal.textFieldModalPlaceholder')"
      />
      <p
        v-else
        class="whitespace-pre-wrap text-sm text-default"
      >
        {{ replyTextFieldDraft }}
      </p>
    </template>

    <template v-if="replyTextFieldModalShowSave" #footer>
      <UButton
        :label="t('common.save')"
        color="primary"
        icon="i-lucide-check"
        @click="saveReplyTextFieldModal"
      />
    </template>
  </CommonModal>
</template>
