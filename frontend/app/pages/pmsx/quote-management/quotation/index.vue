<script setup lang="ts">
import './quotation.page.css'
import { useQuotationPage } from './useQuotationPage'

definePageMeta({ middleware: 'auth' })

const {
  t,
  formatNumber,
  formatDate,
  formatDateTime,
  intlLocale,
  formatQuotationStatus,
  rfqCardUi,
  rfqHeaderInfoFields,
  rfqDocSubtitle,
  rfqStatusLabel,
  rfqExpiredMinDate,
  formatRfqHeaderFieldValue,
  quotationHeaderFields,
  quotationDocumentTotalFields,
  quotationDocSubtitle,
  quotationStatusLabel,
  focusQuotationStatusSlug,
  rfqHeaderFieldIcon,
  rfqHeaderInfoAccent,
  formatQuotationHeaderFieldValue,
  quotationHeaderFieldLabel,
  auth,
  quotationApi,
  lookupApi,
  colLabel,
  toast,
  isInternalQuotationManager,
  loading,
  initialized,
  createDatasource,
  listGrid,
  getRowId,
  columnDefs,
  quickView,
  quickViewColumnDefs,
  editModalOpen,
  editRequestId,
  initialQuotationId,
  initialQuotationRow,
  getRfqIdFromRow,
  openRfqWorkModal,
  handleRfqUpdated,
  listCancelQuotationId,
  listCancelQuotationReason,
  listCancelModalOpen,
  listCancelSubmitting,
  openListCancelQuotationModal,
  confirmListCancelQuotation,
  gridActions,
  statusBadgeColor,
  editGridApi,
  editLoading,
  editError,
  editForm,
  editFieldErrors,
  deletingItems,
  editEmployeeOptions,
  editEmployeeLoading,
  selectedPersonInChargeId,
  editItemsLoading,
  supplierNameCache,
  supplierNameLoadingMap,
  supplierPickerOpen,
  supplierPickerSearch,
  supplierPickerRows,
  supplierPickerLoading,
  supplierPickerDraftTaxNos,
  supplierPickerPage,
  supplierPickerLastPage,
  supplierPickerMountRef,
  supplierPickerEditingItemId,
  supplierTaxNosByItemId,
  lockedSupplierTaxNosByItemId,
  editBaseline,
  mergeSupplierAssignments,
  supplierAssignmentTaxNoKey,
  supplierAssignmentMapsEqual,
  editFieldKeys,
  editReadonlyFields,
  editWritableFields,
  fieldLabel,
  requestStatus,
  canEditProducts,
  canEditSuppliers,
  canRemoveSupplierAssignment,
  showItemsActionsColumn,
  canSaveRequest,
  isViewOnlyMode,
  rfqExpiredDate,
  isExpiredDateEditable,
  isPersonInChargeEditable,
  quotationExpiredDateDraft,
  isQuotationExpiredDateEditable,
  canCancelRequestLine,
  canSendRfq,
  canCancelRfq,
  lifecycleActiveIndex,
  isRfqCancelled,
  RFQ_LIFECYCLE_STEPS,
  currentSupplierAssignments,
  hasPersonInChargeChanges,
  hasExpiredDateChanges,
  hasQuotationExpiredDateChanges,
  hasSupplierAssignmentChanges,
  hasUnsavedEditableChanges,
  showUpdateButton,
  rfqReadyToSend,
  canShowSendRfq,
  showEditModalFooter,
  rfqSummary,
  sendingRfq,
  savingRequest,
  cancelRfqModalOpen,
  cancelRfqReason,
  cancelRfqSubmitting,
  cancelQuotationModalOpen,
  cancelQuotationReason,
  cancelQuotationSubmitting,
  loadRfqSummary,
  sendRfqFromModal,
  confirmCancelRfqFromModal,
  canReturnQuotation,
  canCancelQuotation,
  markedReturnRowIds,
  returnSubmitting,
  canSubmitMarkedReturns,
  canReturnQuotationLine,
  shouldShowQuotationItemRowActions,
  canEditReturnReason,
  returnReasonModalOpen,
  returnReasonDraft,
  returnReasonModalTitle,
  returnReasonModalUseTextarea,
  returnReasonModalShowSave,
  onItemsTextModalClosed,
  saveReturnReasonModal,
  closeReturnReasonModal,
  refreshQuotationItemActionsColumn,
  refreshEditItemsActionsColumn,
  syncEditItemsGridContext,
  markReturnForRow,
  clearMarkedReturnRows,
  canCancelQuotationItemLine,
  qiCancelReasonModalOpen,
  qiCancelReasonDraft,
  qiCancelReasonModalEditable,
  qiCancelLineSubmitting,
  closeQuotationItemCancelReasonModal,
  saveQuotationItemCancelReasonModal,
  cancelLineModalOpen,
  cancelLineReason,
  cancelLineTarget,
  isQuotationWorkMode,
  isRfqWorkMode,
  tabContentRef,
  focusQuotation,
  focusCurrency,
  focusSupplierLabel,
  focusCurrencyLabel,
  focusQuoterLabel,
  quotationItemsGridApi,
  quotationItemsLoading,
  quotationItemsError,
  resetQuotationTabsState,
  applyWorkModeInitialState,
  createQuotationItemsDatasource,
  onQuotationItemsGridReady,
  quotationItemsGridActions,
  quotationItemsColumnDefs,
  normalizeSupplierTaxNoList,
  formatSupplierTaxNos,
  ensureSupplierNames,
  teardownSupplierPickerScroll,
  canLoadMoreSupplierPicker,
  onSupplierPickerViewportScroll,
  isScrollable,
  findSupplierPickerScrollEl,
  setupSupplierPickerScroll,
  autoloadPickerUntilScrollableOrLastPage,
  fetchSuppliersForPicker,
  supplierPickerGroups,
  rememberLockedSuppliers,
  mergeSupplierPickerSelection,
  openSupplierPickerForRow,
  applySupplierPickerToRow,
  onSupplierPickerUpdateOpen,
  QuotationItemSuppliersCellRenderer,
  refreshRequestItemsDrawerGrid,
  editItemColumnDefs,
  expiredDateValueModel,
  quotationExpiredDateValueModel,
  syncQuotationExpiredBaseline,
  quotationExpiredMinDate,
  mapApiFieldErrorToForm,
  applyFieldErrors,
  normalizeFieldValue,
  normalizeDateForApi,
  normalizePersonInChargeId,
  buildQuotationPayloadsFromAssignments,
  resolveAllItemSupplierAssignments,
  collectQuotationPayloadsAsync,
  buildUpdatePayloadAsync,
  loadEditBaselineFromServer,
  loadEditEmployeeOptions,
  onModalClosed,
  resetEditModalState,
  openEditModal,
  createEditItemsDatasource,
  onEditGridReady,
  deleteSingleEditRow,
  openCancelLineModal,
  confirmCancelLine,
  onQuotationReturned,
  onQuotationCancelled,
  confirmCancelQuotationFromModal,
  submitMarkedReturns,
  editItemsGridActions,
  editItemsGridContext,
  selectedPersonInChargeLabel,
  updateQuotationRequestInfo,
  itemPickerOpen,
  itemPickerGroups,
  itemPickerCurrentCode,
  itemPickerSearch,
  itemPickerLoading,
  itemPickerMountRef,
  onItemPickerUpdateOpen,
  applyItemPickerSelection
} = useQuotationPage()

const requestItemsDrawerOpen = ref(false)

watch(requestItemsDrawerOpen, (open) => {
  if (open) {
    refreshRequestItemsDrawerGrid()
  }
})

watch(editModalOpen, (open) => {
  if (!open) requestItemsDrawerOpen.value = false
})

const overlayStackConfirmUi = { overlay: 'z-[60]', content: 'z-[60]' }
</script>

<template>
  <div class="qr-page">
    <CommonAgGrid
      v-bind="quickView.grid"
      :pagination="true"
      :filters="true"
      :sortable="true"
      :actions="gridActions"
      :checkbox="false"
      :refresh="true"
      :loading="loading"
      :column-defs="columnDefs"
      :get-row-id="getRowId"
      tree-data="status"
    >
    </CommonAgGrid>

    <QuotationQuickView
      v-if="quickView.row"
      :view="quickView"
      :code="quickView.row.quotation_code ?? ''"
      :subtitle="[quickView.row.supplier_name, quickView.row.quotation_request_code].filter(Boolean).join(' · ')"
      :column-defs="quickViewColumnDefs"
    />
  </div>

  <CommonModal
    v-model:open="editModalOpen"
    size="fullscreen"
    :title="t('quotation.quotationDetailTitle')"
    @closed="onModalClosed"
  >
    <template #body>
      <div v-if="editLoading" class="qr-modal-body">
        <UCard class="qr-rfq-card" :ui="rfqCardUi">
          <template #header>
            <div class="qr-rfq-card__title-group">
              <USkeleton class="size-11 rounded-xl" />
              <div class="space-y-2">
                <USkeleton class="h-5 w-64" />
                <USkeleton class="h-4 w-40" />
              </div>
            </div>
          </template>
          <div class="qr-rfq-skeleton__body">
            <div class="qr-info-grid">
              <div v-for="i in 4" :key="`quotation-info-skeleton-${i}`" class="space-y-2">
                <USkeleton class="h-16 w-full rounded-lg" />
              </div>
            </div>
          </div>
        </UCard>

        <UCard class="qr-rfq-card" :ui="rfqCardUi">
          <template #header>
            <div class="qr-rfq-card__title-group">
              <USkeleton class="size-11 rounded-xl" />
              <div class="space-y-2">
                <USkeleton class="h-5 w-72" />
                <USkeleton class="h-4 w-44" />
              </div>
            </div>
          </template>
          <div class="qr-rfq-skeleton__body">
            <div class="qr-info-grid">
              <div v-for="i in 4" :key="`rfq-context-skeleton-${i}`" class="space-y-2">
                <USkeleton class="h-16 w-full rounded-lg" />
              </div>
            </div>
          </div>
        </UCard>

        <UCard class="shrink-0">
          <template #header>
            <USkeleton class="h-5 w-40" />
          </template>
          <div class="p-4 space-y-3">
            <USkeleton class="h-10 w-full" />
            <USkeleton class="h-10 w-full" />
            <USkeleton class="h-10 w-full" />
            <USkeleton class="h-10 w-3/4" />
          </div>
        </UCard>
      </div>

      <UAlert
        v-else-if="editError"
        color="error"
        icon="i-lucide-circle-alert"
        :title="t('common.loadErrorTitle')"
        :description="editError"
      />

      <div v-else class="flex flex-col gap-4">
        <UCard v-if="isRfqWorkMode" class="shrink-0">
          <UBadge v-if="isRfqCancelled" color="error" variant="subtle">
            {{ t('common.statusCancelled') }}
          </UBadge>
          <div v-else class="flex flex-wrap items-center gap-2">
            <template v-for="(step, index) in RFQ_LIFECYCLE_STEPS" :key="step.slug">
              <UBadge
                :color="lifecycleActiveIndex >= index ? 'primary' : 'neutral'"
                :variant="lifecycleActiveIndex === index ? 'solid' : 'subtle'"
              >
                {{ t(step.key) }}
              </UBadge>
              <UIcon
                v-if="index < RFQ_LIFECYCLE_STEPS.length - 1"
                name="i-lucide-chevron-right"
                class="size-4 text-dimmed"
              />
            </template>
          </div>
        </UCard>

        <div
          v-if="isRfqWorkMode"
          class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6"
        >
          <UCard :ui="{ body: 'p-3' }">
            <p class="text-xs text-dimmed">
              {{ t('quotation.summaryProducts') }}
            </p>
            <p class="text-xl font-semibold">
              {{ rfqSummary.products }}
            </p>
          </UCard>
          <UCard :ui="{ body: 'p-3' }">
            <p class="text-xs text-dimmed">
              {{ t('quotation.summarySuppliers') }}
            </p>
            <p class="text-xl font-semibold">
              {{ rfqSummary.suppliers }}
            </p>
          </UCard>
          <UCard :ui="{ body: 'p-3' }">
            <p class="text-xs text-dimmed">
              {{ t('quotation.summaryResponded') }}
            </p>
            <p class="text-xl font-semibold text-success">
              {{ rfqSummary.responded }}
            </p>
          </UCard>
          <UCard :ui="{ body: 'p-3' }">
            <p class="text-xs text-dimmed">
              {{ t('quotation.summaryPending') }}
            </p>
            <p class="text-xl font-semibold text-warning">
              {{ rfqSummary.pending }}
            </p>
          </UCard>
          <UCard :ui="{ body: 'p-3' }">
            <p class="text-xs text-dimmed">
              {{ t('common.statusNoQuote') }}
            </p>
            <p class="text-xl font-semibold">
              {{ rfqSummary.noQuote }}
            </p>
          </UCard>
          <UCard :ui="{ body: 'p-3' }">
            <p class="text-xs text-dimmed">
              {{ t('common.statusReturned') }}
            </p>
            <p class="text-xl font-semibold text-warning">
              {{ rfqSummary.returned }}
            </p>
          </UCard>
        </div>

        <UCard
          v-if="isQuotationWorkMode && focusQuotation"
          class="qr-rfq-card"
          :ui="rfqCardUi"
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
                  <p v-if="quotationDocSubtitle" class="qr-rfq-card__subtitle">
                    {{ quotationDocSubtitle }}
                  </p>
                </div>
              </div>
              <UBadge
                v-if="quotationStatusLabel"
                :color="statusBadgeColor(focusQuotationStatusSlug)"
                variant="subtle"
                class="qr-rfq-card__status"
              >
                {{ quotationStatusLabel }}
              </UBadge>
            </div>
          </template>

          <div class="qr-rfq-card__body">
            <div class="qr-info-grid">
              <template
                v-for="field in quotationHeaderFields"
                :key="field.key"
              >
                <div
                  v-if="!field.cancelOnly || focusQuotation.cancel_reason"
                  class="qr-info-field qr-info-field--plain"
                  :class="[
                    field.wide ? 'qr-info-field--wide' : '',
                    field.span2 ? 'qr-info-field--span-2' : '',
                    field.editable ? 'qr-info-field--editable' : ''
                  ]"
                >
                  <div
                    v-if="field.editable === 'quotation_expired_date' && isQuotationExpiredDateEditable"
                    class="qr-info-field__content"
                  >
                    <UFormField
                      :label="colLabel('expired_date')"
                      :error="editFieldErrors.quotation_expired_date"
                      class="space-y-1"
                    >
                      <UInputDate
                        v-model="quotationExpiredDateValueModel"
                        :min-value="quotationExpiredMinDate"
                        class="w-full"
                        icon="i-lucide-calendar"
                      />
                    </UFormField>
                  </div>

                  <div v-else class="qr-info-field__content">
                    <p class="qr-info-field__label">
                      {{ quotationHeaderFieldLabel(field) }}
                    </p>
                    <p
                      class="qr-info-field__value"
                      :class="{
                        'qr-info-field__value--mono': field.mono,
                        'qr-info-field__value--emphasis': field.emphasis,
                        'qr-info-field__value--pre': field.multiline
                      }"
                    >
                      {{ formatQuotationHeaderFieldValue(field) }}
                    </p>
                  </div>
                </div>
              </template>
            </div>

            <dl
              v-if="quotationDocumentTotalFields.length"
              class="qr-totals"
              :class="{ 'qr-totals--foreign': quotationDocumentTotalFields.length > 3 }"
            >
              <div
                v-for="field in quotationDocumentTotalFields"
                :key="field.key"
                class="qr-totals__item"
                :class="{ 'qr-totals__item--grand': field.key === 'total_amount' || field.key === 'total_original_amount' }"
              >
                <dt class="qr-totals__label">
                  {{ field.label }}
                </dt>
                <dd class="qr-totals__value">
                  {{ field.value }}
                </dd>
              </div>
            </dl>
          </div>
        </UCard>

        <UCard
          v-if="isRfqWorkMode"
          class="qr-rfq-card"
          :ui="rfqCardUi"
        >
          <template #header>
            <div class="qr-rfq-card__header-row">
              <div class="qr-rfq-card__title-group">
                <div class="qr-rfq-card__icon">
                  <UIcon name="i-lucide-file-input" class="size-5" />
                </div>
                <div class="min-w-0">
                  <p class="qr-rfq-card__title">
                    {{ isRfqWorkMode ? t('quotation.cardRequestInfo') : t('quotation.cardRfqContextHeaderInfo') }}
                  </p>
                  <div
                    v-if="isQuotationWorkMode"
                    class="qr-rfq-card__lifecycle"
                  >
                    <UBadge
                      v-if="isRfqCancelled"
                      color="error"
                      variant="subtle"
                      size="sm"
                    >
                      {{ t('common.statusCancelled') }}
                    </UBadge>
                    <template v-else>
                      <template
                        v-for="(step, index) in RFQ_LIFECYCLE_STEPS"
                        :key="step.slug"
                      >
                        <UBadge
                          size="sm"
                          :color="lifecycleActiveIndex >= index ? 'primary' : 'neutral'"
                          :variant="lifecycleActiveIndex === index ? 'solid' : 'subtle'"
                        >
                          {{ t(step.key) }}
                        </UBadge>
                        <UIcon
                          v-if="index < RFQ_LIFECYCLE_STEPS.length - 1"
                          name="i-lucide-chevron-right"
                          class="size-3.5 text-dimmed"
                        />
                      </template>
                    </template>
                  </div>
                  <p
                    v-if="isRfqWorkMode && rfqDocSubtitle"
                    class="qr-rfq-card__subtitle"
                  >
                    {{ rfqDocSubtitle }}
                  </p>
                </div>
              </div>
              <UBadge
                v-if="rfqStatusLabel"
                :color="statusBadgeColor(requestStatus)"
                variant="subtle"
                class="qr-rfq-card__status"
              >
                {{ rfqStatusLabel }}
              </UBadge>
            </div>
          </template>

          <div class="qr-rfq-card__body">
            <div class="qr-info-grid">
              <template
                v-for="field in rfqHeaderInfoFields"
                :key="field.key"
              >
                <div
                  v-if="!field.cancelOnly || editForm.cancel_reason"
                  class="qr-info-field"
                  :class="[
                    rfqHeaderInfoAccent(field.key).card,
                    field.wide ? 'qr-info-field--wide' : '',
                    field.editable ? 'qr-info-field--editable' : ''
                  ]"
                >
                  <div
                    class="qr-info-field__icon-box"
                    :class="rfqHeaderInfoAccent(field.key).iconBox"
                  >
                    <UIcon
                      :name="rfqHeaderFieldIcon(field.key)"
                      class="qr-info-field__icon"
                      :class="rfqHeaderInfoAccent(field.key).icon"
                    />
                  </div>

                  <div
                    v-if="isRfqWorkMode && field.editable === 'expired_date' && !isViewOnlyMode && isExpiredDateEditable"
                    class="qr-info-field__content"
                  >
                    <UFormField
                      :label="fieldLabel(field.key)"
                      :error="editFieldErrors.expired_date"
                      class="space-y-1"
                    >
                      <UInputDate
                        v-model="expiredDateValueModel"
                        :min-value="rfqExpiredMinDate"
                        class="w-full"
                        icon="i-lucide-calendar"
                      />
                    </UFormField>
                  </div>

                  <div
                    v-else-if="isRfqWorkMode && field.editable === 'person_in_charge' && !isViewOnlyMode && isPersonInChargeEditable"
                    class="qr-info-field__content"
                  >
                    <UFormField
                      :label="fieldLabel(field.key)"
                      :error="editFieldErrors.person_in_charge_user_id"
                      class="space-y-1"
                    >
                      <USelectMenu
                        v-model="selectedPersonInChargeId"
                        :items="editEmployeeOptions"
                        value-key="id"
                        label-key="label"
                        :loading="editEmployeeLoading"
                        :placeholder="t('quotation.placeholderPersonInCharge')"
                        class="w-full"
                        icon="i-lucide-user-search"
                      />
                    </UFormField>
                  </div>

                  <div v-else class="qr-info-field__content">
                    <p class="qr-info-field__label">
                      {{ fieldLabel(field.key) }}
                    </p>
                    <p
                      class="qr-info-field__value"
                      :class="{
                        'qr-info-field__value--mono': field.mono,
                        'qr-info-field__value--emphasis': field.emphasis,
                        'qr-info-field__value--pre': field.key === 'cancel_reason'
                      }"
                    >
                      {{ formatRfqHeaderFieldValue(field.key, field.format ?? 'text') }}
                    </p>
                  </div>
                </div>
              </template>
            </div>
          </div>
        </UCard>

        <div ref="tabContentRef" class="flex flex-col gap-3">
          <CommonModal
            v-model:open="supplierPickerOpen"
            size="md"
            :show-close="false"
            dismissible
            @update:open="onSupplierPickerUpdateOpen"
          >
            <template #body>
              <div ref="supplierPickerMountRef" class="supplier-picker-shell">
                <CommonCommandPalette
                  multiple
                  :model-value="supplierPickerDraftTaxNos"
                  :groups="supplierPickerGroups"
                  :placeholder="t('quotation.searchSupplierPlaceholder')"
                  :loading="supplierPickerLoading"
                  :search-term="supplierPickerSearch"
                  @update:search-term="(st) => { supplierPickerSearch = st }"
                  @update:model-value="(v) => mergeSupplierPickerSelection(v, supplierPickerEditingItemId)"
                />
              </div>
            </template>
          </CommonModal>

          <CommonModal
            v-model:open="itemPickerOpen"
            size="md"
            :title="t('quotation.itemPickerTitle')"
            :show-close="true"
            :dismissible="false"
            :ui="{ body: 'flex min-h-0 flex-1 flex-col overflow-hidden p-4 sm:p-6' }"
            @update:open="onItemPickerUpdateOpen"
          >
            <template #body>
              <div ref="itemPickerMountRef" class="supplier-picker-shell">
                <CommonCommandPalette
                  :model-value="itemPickerCurrentCode"
                  :groups="itemPickerGroups"
                  :placeholder="t('quotation.itemSelectSearchPlaceholder')"
                  :loading="itemPickerLoading"
                  :search-term="itemPickerSearch"
                  @update:search-term="(st) => { itemPickerSearch = st }"
                  @update:model-value="(v) => applyItemPickerSelection(v)"
                />
              </div>
            </template>
          </CommonModal>

          <div
            v-if="isQuotationWorkMode && focusQuotation"
            class="flex flex-col gap-4"
          >
            <!-- Without a PMSX quotation the row id is Bravo's and could match another quotation. -->
            <QuotationAttachments
              v-if="focusQuotation.id && focusQuotation.quotation_request_code"
              :quotation-id="focusQuotation.id"
              scope="internal"
            />
            <UAlert
              v-if="quotationItemsError"
              color="error"
              icon="i-lucide-circle-alert"
              :title="t('common.loadErrorTitle')"
              :description="quotationItemsError"
            />
            <CommonAgGrid
              v-else
              :key="String(focusQuotation.biz_doc_id_qr || focusQuotation.id)"
              :pagination="true"
              :filters="true"
              :sortable="true"
              :actions="quotationItemsGridActions"
              :checkbox="false"
              :refresh="true"
              :column-defs="quotationItemsColumnDefs"
              :get-row-class="(p: { data?: unknown }) => getQuotationRowClass(p.data as Record<string, unknown> | undefined)"
              @grid-ready="onQuotationItemsGridReady"
            />
          </div>

          <CommonAgGrid
            v-else-if="isRfqWorkMode"
            :pagination="true"
            :filters="true"
            :sortable="true"
            :actions="editItemsGridActions"
            :checkbox="false"
            :refresh="true"
            :loading="editItemsLoading"
            :column-defs="editItemColumnDefs"
            :context="editItemsGridContext"
            @grid-ready="onEditGridReady"
          />
        </div>
      </div>
    </template>
    <template
      v-if="showEditModalFooter"
      #footer
    >
      <div class="flex w-full flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap gap-2">
          <UButton
            v-if="canCancelRfq"
            :label="t('quotation.actionCancelRfq')"
            icon="i-lucide-ban"
            color="warning"
            variant="outline"
            @click="cancelRfqModalOpen = true"
          />
          <UButton
            v-if="canCancelQuotation"
            :label="t('quotation.actionCancelQuotation')"
            icon="i-lucide-ban"
            color="warning"
            variant="outline"
            @click="cancelQuotationModalOpen = true"
          />
        </div>
        <div class="flex flex-wrap items-center justify-end gap-2">
          <UButton
            v-if="canReturnQuotation && canSubmitMarkedReturns"
            :label="t('quotation.returnSubmitMarked')"
            icon="i-lucide-undo-2"
            color="neutral"
            variant="soft"
            :loading="returnSubmitting"
            :disabled="returnSubmitting"
            @click="submitMarkedReturns"
          />
          <UButton
            v-if="showUpdateButton"
            :label="t('quotation.update')"
            icon="i-lucide-save"
            color="primary"
            :loading="savingRequest"
            :disabled="savingRequest || sendingRfq"
            @click="updateQuotationRequestInfo"
          />
          <UButton
            v-if="canShowSendRfq"
            :label="t('quotation.actionSendFromModal')"
            icon="i-lucide-send"
            color="neutral"
            variant="soft"
            :loading="sendingRfq"
            :disabled="sendingRfq || savingRequest"
            @click="sendRfqFromModal"
          />
        </div>
      </div>
    </template>
  </CommonModal>

  <CommonDrawer
    v-if="editModalOpen"
    v-model:open="requestItemsDrawerOpen"
    stacked
  >
    <template #body>
      <div class="flex min-h-0 flex-1 flex-col gap-3 p-4">
        <CommonAgGrid
          :pagination="true"
          :filters="true"
          :sortable="true"
          :actions="editItemsGridActions"
          :checkbox="false"
          :refresh="true"
          :loading="editItemsLoading"
          :column-defs="editItemColumnDefs"
          :context="editItemsGridContext"
          @grid-ready="onEditGridReady"
        />
      </div>
    </template>
  </CommonDrawer>

  <CommonModal
    v-model:open="cancelQuotationModalOpen"
    size="md"
    :title="t('quotation.cancelQuotationTitle')"
    :ui="overlayStackConfirmUi"
    dismissible
  >
    <template #body>
      <UTextarea v-model="cancelQuotationReason" :rows="8" class="w-full" />
    </template>
    <template v-if="cancelQuotationReason.trim()" #footer>
      <UButton
        :label="t('quotation.cancelQuotationConfirm')"
        color="warning"
        icon="i-lucide-ban"
        :loading="cancelQuotationSubmitting"
        :disabled="cancelQuotationSubmitting"
        @click="confirmCancelQuotationFromModal"
      />
    </template>
  </CommonModal>

  <CommonModal v-model:open="cancelRfqModalOpen" size="md" :title="t('quotation.cancelRfqTitle')">
    <template #body>
      <UFormField :label="t('common.cancellationReason')" required>
        <UTextarea v-model="cancelRfqReason" :rows="3" class="w-full" />
      </UFormField>
    </template>
    <template #footer>
      <UButton
        :label="t('common.cancel')"
        color="neutral"
        variant="ghost"
        @click="cancelRfqModalOpen = false"
      />
      <UButton
        :label="t('quotation.cancelRfqConfirm')"
        color="warning"
        icon="i-lucide-ban"
        :loading="cancelRfqSubmitting"
        :disabled="!cancelRfqReason.trim() || cancelRfqSubmitting"
        @click="confirmCancelRfqFromModal"
      />
    </template>
  </CommonModal>

  <CommonModal
    v-model:open="qiCancelReasonModalOpen"
    size="md"
    :title="t('common.cancellationReason')"
    @update:open="(open) => { if (!open) closeQuotationItemCancelReasonModal() }"
  >
    <template #body>
      <UTextarea
        v-if="qiCancelReasonModalEditable"
        v-model="qiCancelReasonDraft"
        :rows="8"
        class="w-full"
        :placeholder="t('supplierPortal.textFieldModalPlaceholder')"
      />
      <p
        v-else
        class="whitespace-pre-wrap text-sm text-default"
      >
        {{ qiCancelReasonDraft }}
      </p>
    </template>
    <template v-if="qiCancelReasonModalEditable && qiCancelReasonDraft.trim()" #footer>
      <UButton
        :label="t('quotation.cancelLineConfirm')"
        color="warning"
        icon="i-lucide-ban"
        :loading="qiCancelLineSubmitting"
        :disabled="qiCancelLineSubmitting"
        @click="saveQuotationItemCancelReasonModal"
      />
    </template>
  </CommonModal>

  <CommonModal v-model:open="cancelLineModalOpen" size="md" :title="t('quotation.cancelLineTitle')">
    <template #body>
      <UFormField :label="t('common.cancellationReason')" required>
        <UTextarea v-model="cancelLineReason" :rows="3" class="w-full" />
      </UFormField>
    </template>
    <template #footer>
      <UButton
        :label="t('common.cancel')"
        color="neutral"
        variant="ghost"
        @click="cancelLineModalOpen = false"
      />
      <UButton
        :label="t('quotation.cancelLineConfirm')"
        color="warning"
        icon="i-lucide-ban"
        :disabled="!cancelLineReason.trim()"
        @click="confirmCancelLine"
      />
    </template>
  </CommonModal>

  <CommonModal
    v-model:open="listCancelModalOpen"
    size="md"
    :title="t('quotation.cancelQuotationTitle')"
    dismissible
  >
    <template #body>
      <UTextarea v-model="listCancelQuotationReason" :rows="8" class="w-full" />
    </template>
    <template v-if="listCancelQuotationReason.trim()" #footer>
      <UButton
        :label="t('quotation.cancelQuotationConfirm')"
        color="warning"
        icon="i-lucide-ban"
        :loading="listCancelSubmitting"
        :disabled="listCancelSubmitting"
        @click="confirmListCancelQuotation"
      />
    </template>
  </CommonModal>

  <CommonModal
    v-model:open="returnReasonModalOpen"
    size="md"
    :title="returnReasonModalTitle"
    :ui="overlayStackConfirmUi"
    dismissible
    @closed="onItemsTextModalClosed"
  >
    <template #body>
      <UTextarea
        v-if="returnReasonModalUseTextarea"
        v-model="returnReasonDraft"
        :rows="8"
        class="w-full"
        :placeholder="t('supplierPortal.textFieldModalPlaceholder')"
      />
      <p
        v-else
        class="whitespace-pre-wrap text-sm text-default"
      >
        {{ returnReasonDraft }}
      </p>
    </template>
    <template v-if="returnReasonModalShowSave" #footer>
      <UButton
        :label="t('common.agree')"
        color="neutral"
        variant="soft"
        icon="i-lucide-undo-2"
        @click="saveReturnReasonModal"
      />
    </template>
  </CommonModal>
</template>
