<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import type { QuotationItemForReply } from '~/composables/useQuotationManagement'
import './quotation-request.page.css'
import { rfqCardUi, useQuotationRequestPage } from './useQuotationRequestPage'

definePageMeta({ middleware: 'auth' })

const {
  t,
  formatDate,
  formatDateTime,
  formatNumber,
  formKey,
  formatQuotationStatus,
  getQuotationRowClass,
  RFQ_LIFECYCLE_STEPS,
  rfqHeaderInfoFields,
  rfqSummaryStatFields,
  quotationHeaderFields,
  quotationDocumentTotalFields,
  rfqStatusLabel,
  quotationDocSubtitle,
  quotationStatusLabel,
  rfqHeaderFieldIcon,
  rfqHeaderInfoAccent,
  formatRfqHeaderFieldValue,
  formatQuotationHeaderFieldValue,
  quotationHeaderFieldLabel,
  auth,
  quotationApi,
  lookupApi,
  toast,
  colLabel,
  isInternalQuotationManager,
  listLoading,
  listInitialized,
  toolbarStatus,
  editModalOpen,
  editRequestId,
  listCancelModalOpen,
  listCancelRequestId,
  listCancelReason,
  listCancelSubmitting,
  listSendingRfqId,
  listGrid,
  statusTabItems,
  activeStatusTab,
  listColumnDefs,
  quickView,
  quickViewColumnDefs,
  gridCreate,
  gridActions,
  createActiveStep,
  createStepItems,
  itemQuotesOpen,
  itemQuotesInfo,
  loadItemQuotes,
  openItemQuotesFromCell,
  createFilters,
  productGroupOptions,
  manufacturerOptions,
  createEmployeeOptions,
  createLoadingLookups,
  createBuyerPIC,
  createGroupGridApi,
  createGroupLastError,
  createGroupGridLoading,
  createGroupGridInitialized,
  createAssignedRowsCount,
  createSelectedRowsCount,
  createSubmitting,
  createShowAssigneeColumn,
  createAssignedRowsById,
  createAssigneeSelectKey,
  createPreviousSelectedRowsCount,
  createSelectedItemGroupCodes,
  createSelectedManufacturerCodes,
  createSelectedDateRange,
  createValidatingStepOne,
  createStepOneFieldErrors,
  createCanAssign,
  createShowAssignControls,
  createShowStepTwoFooterActions,
  createSelectedBuyer,
  createSelectedBuyerName,
  createSelectedBuyerUserId,
  createCanSubmit,
  createGroupColumnDefs,
  completeTargetRequestId,
  completingRequest,
  editGridApi,
  editLoading,
  editError,
  editForm,
  editFieldErrors,
  deletingItems,
  editEmployeeOptions,
  editEmployeeLoading,
  selectedPersonInChargeId,
  supplierNameCache,
  supplierNameLoadingMap,
  supplierPickerOpen,
  supplierPickerSearch,
  supplierPickerRows,
  supplierPickerLoading,
  supplierPickerDraftTaxNos,
  confirmSupplierPicker,
  sendRfqUnassignedCount,
  supplierPickerPage,
  supplierPickerLastPage,
  supplierPickerPageSize,
  supplierPickerMountRef,
  supplierPickerEditingItemIds,
  supplierPickerBulkMode,
  supplierPickerShowProductTooltips,
  editItemsSelectedCount,
  editItemsSelectedDeletableCount,
  editItemsRowSelection,
  supplierTaxNosByItemId,
  lockedSupplierTaxNosByItemId,
  editBaseline,
  readonlyEditFields,
  hiddenEditFields,
  editFieldKeys,
  editReadonlyFields,
  editWritableFields,
  fieldLabel,
  requestStatus,
  canEditSuppliers,
  canRemoveSupplierAssignment,
  showItemsActionsColumn,
  canSaveRequest,
  isViewOnlyMode,
  rfqExpiredDate,
  isExpiredDateEditable,
  isPersonInChargeEditable,
  canCompleteRequest,
  showCompleteBlockedHint,
  canSendRfq,
  canCancelRfq,
  lifecycleActiveIndex,
  isRfqCancelled,
  currentSupplierAssignments,
  hasPersonInChargeChanges,
  hasExpiredDateChanges,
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
  quotationsTabGridRef,
  quotationDetailFormOpen,
  canReturnQuotation,
  canCancelQuotation,
  markedReturnRowIds,
  returnSubmitting,
  hasMarkedReturnRows,
  canSubmitMarkedReturns,
  cancelReasonModalOpen,
  cancelReasonDraft,
  cancelReasonModalEditable,
  cancelLineSubmitting,
  canBulkCancelSelectedItems,
  canBulkDeleteSelectedItems,
  saveCancelReasonModal,
  closeCancelReasonModal,
  openCancelForSelectedItems,
  confirmDeleteSelectedItems,
  editItemsGridCreateConfig,
  addItemsGridCreateConfig,
  addItemsRefreshDatasource,
  onAddItemsGridReady,
  onAddItemsSelectionChanged,
  submitAddItems,
  addItemsDrawerOpen,
  addItemsFilters,
  addItemsFieldErrors,
  addItemsGridLoading,
  addItemsSubmitting,
  addItemsColumnDefs,
  addItemsRowSelection,
  editTabs,
  activeEditTab,
  tabContentRef,
  quotationsGridApi,
  quotationsError,
  selectedQuotation,
  focusQuotation,
  focusCurrency,
  focusSupplierLabel,
  focusCurrencyLabel,
  focusQuoterLabel,
  quotationExpiredDateDraft,
  quotationExpiredBaseline,
  isQuotationExpiredDateEditable,
  hasQuotationExpiredDateChanges,
  showQuotationExpiredUpdateButton,
  quotationItemsGridApi,
  quotationItemsError,
  getRelatedQuotationRowId,
  getQuotationItemRowId,
  quotationsColumnDefs,
  quotationsTabGridActions,
  quotationItemsGridActions,
  quotationItemsColumnDefs,
  supplierPickerGroups,
  itemPickerOpen,
  itemPickerGroups,
  itemPickerCurrentCode,
  itemPickerSearch,
  itemPickerLoading,
  itemPickerMountRef,
  onItemPickerUpdateOpen,
  applyItemPickerSelection,
  editItemColumnDefs,
  editSourceDocs,
  activeSourceDocCode,
  toggleSourceDocFilter,
  expiredDateValueModel,
  quotationExpiredDateValueModel,
  editItemsGridActions,
  editItemsGridContext,
  selectedPersonInChargeLabel,
  createListDatasource,
  getListRowId,
  getRowId,
  getRowStatus,
  onGridEdit,
  openListCancelRfqModal,
  completeQuotationRequestFromList,
  handleQuotationChanged,
  stepTwoTextCell,
  resetCreateModalState,
  getCreateStepTwoRowId,
  getEditItemRowId,
  toLookupCodeList,
  normalizeNullableText,
  normalizeRowId,
  normalizeRowIdList,
  buildRowIdKey,
  normalizeNullableNumber,
  normalizeStepTwoRow,
  hasRequiredItemData,
  createGroupDatasource,
  setCreateGroupDatasource,
  onCreateGroupGridReady,
  refreshCreateGroupGrid,
  applyCreateStepTwoStateFromFilters,
  goToCreateStepOne,
  updateCreateAssignedRowsCount,
  collectCreateSelectedStepTwoNodes,
  assignCreateBuyerPIC,
  onCreateGroupSelectionChanged,
  buildStepTwoRequestItems,
  buildStepTwoRequests,
  statusBadgeColor,
  mergeSupplierAssignments,
  supplierAssignmentTaxNoKey,
  supplierAssignmentMapsEqual,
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
  resetQuotationTabsState,
  createQuotationsDatasource,
  onQuotationsGridReady,
  createQuotationItemsDatasource,
  onQuotationItemsGridReady,
  reloadQuotationItemsGrid,
  applyQuotationDetailRow,
  onQuotationDetailFormClosed,
  getQuotationRowStatus,
  openEvaluationTabCancelQuotationModal,
  normalizeSupplierTaxNoList,
  formatSupplierTaxNos,
  teardownSupplierPickerScroll,
  canLoadMoreSupplierPicker,
  onSupplierPickerViewportScroll,
  isScrollable,
  findSupplierPickerScrollEl,
  rememberLockedSuppliers,
  mergeSupplierPickerSelection,
  openSupplierPickerForRow,
  openSupplierPickerForSelectedItems,
  supplierPickerTooltipForItem,
  onEditItemsSelectionChanged,
  applySupplierPickerToRow,
  onSupplierPickerUpdateOpen,
  resolveEditItemCancelReason,
  resolveEditItemSupplierNames,
  getEditItemSupplierTaxNos,
  statusField,
  strField,
  numField,
  syncQuotationExpiredBaseline,
  mapApiFieldErrorToForm,
  applyFieldErrors,
  normalizeFieldValue,
  normalizeDateForApi,
  normalizePersonInChargeId,
  buildQuotationPayloadsFromAssignments,
  onModalClosed,
  resetEditModalState,
  createEditItemsDatasource,
  onEditGridReady,
  onQuotationReturned,
  onQuotationCancelled,
  sendRfqFromList,
  confirmListCancelRfq,
  refreshCreateLookups,
  goToCreateStepTwo,
  submitCreateQuotationRequests,
  loadRfqSummary,
  sendRfqFromModal,
  confirmCancelRfqFromModal,
  ensureSupplierNames,
  setupSupplierPickerScroll,
  fetchSuppliersForPicker,
  resolveAllItemSupplierAssignments,
  collectQuotationPayloadsAsync,
  buildUpdatePayloadAsync,
  loadEditBaselineFromServer,
  loadEditEmployeeOptions,
  openEditModal,
  deleteSingleEditRow,
  confirmCancelQuotationFromModal,
  submitMarkedReturns,
  executeCompleteQuotationRequest,
  completeQuotationRequestFromModal,
  saveQuotationExpiredDate,
  updateQuotationRequestInfo
} = useQuotationRequestPage()

const selectedStatusItem = computed(() =>
  (statusTabItems.value ?? []).find(item => item.value === activeStatusTab.value)
)

const statusSelectWidthCh = computed(() => {
  const labels = (statusTabItems.value ?? []).map(item => String(item.label ?? '').trim())
  const longest = labels.reduce((max, s) => Math.max(max, s.length), 0)
  return Math.min(42, Math.max(18, longest + 8))
})

const relatedQuotationsDrawerOpen = ref(false)
const quotationItemsFormFooterVisible = computed(() =>
  canCancelQuotation.value
  || (canReturnQuotation.value && canSubmitMarkedReturns.value)
  || showQuotationExpiredUpdateButton.value
)
const overlayStackDrawerFormUi = { overlay: 'z-[58]', content: 'z-[58]' }
const overlayStackConfirmUi = { overlay: 'z-[60]', content: 'z-[60]' }

function openRelatedQuotationsDrawer() {
  void nextTick(() => {
    relatedQuotationsDrawerOpen.value = true
  })
}

function openCancelQuotationModal() {
  void nextTick(() => {
    cancelQuotationModalOpen.value = true
  })
}

watch(editModalOpen, (open) => {
  if (!open) {
    relatedQuotationsDrawerOpen.value = false
  }
})

watch(relatedQuotationsDrawerOpen, (open) => {
  if (open) return
  onQuotationDetailFormClosed()
  resetQuotationTabsState()
})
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
      :create="gridCreate"
      :loading="listLoading"
      :column-defs="listColumnDefs"
      :get-row-id="getListRowId"
      :tree-data="activeStatusTab === 'all' ? 'status' : false"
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
      <template #form-modal-create>
        <div :key="formKey" class="flex min-h-0 flex-1 flex-col">
          <UStepper
            v-model="createActiveStep"
            :items="createStepItems"
            disabled
            class="min-h-0 flex-1"
          >
            <template #content="{ item }">
              <div v-if="item.value === 'step-1'" class="space-y-6">
                <div v-if="createLoadingLookups" class="flex flex-col gap-4">
                  <div class="space-y-2">
                    <USkeleton class="h-3 w-24" />
                    <USkeleton class="h-10 w-full" />
                  </div>
                  <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div v-for="i in 2" :key="`step1-skeleton-${i}`" class="space-y-2">
                      <USkeleton class="h-3 w-24" />
                      <USkeleton class="h-10 w-full" />
                    </div>
                  </div>
                </div>

                <div v-else class="flex flex-col gap-4">
                  <UFormField
                    :label="t('quotation.fieldDateRange')"
                    :error="createStepOneFieldErrors.dateRange"
                    required
                    class="w-full"
                  >
                    <CommonInputDateRange v-model="createFilters.dateRange" />
                  </UFormField>

                  <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <UFormField :label="t('quotation.fieldProductGroup')">
                      <USelect
                        v-model="createFilters.productGroup"
                        :items="productGroupOptions"
                        value-key="code"
                        label-key="name"
                        :loading="createLoadingLookups"
                        multiple
                        class="w-full"
                        :placeholder="t('quotation.placeholderProductGroup')"
                        icon="i-lucide-search"
                      />
                    </UFormField>

                    <UFormField :label="t('common.manufacturer')">
                      <USelect
                        v-model="createFilters.manufacturer"
                        :items="manufacturerOptions"
                        value-key="code"
                        label-key="name"
                        :loading="createLoadingLookups"
                        multiple
                        class="w-full"
                        :placeholder="t('quotation.placeholderManufacturer')"
                        icon="i-lucide-search"
                      />
                    </UFormField>
                  </div>
                </div>
              </div>

              <div v-else class="flex flex-col gap-4">
                <UAlert
                  v-if="createGroupLastError"
                  color="error"
                  icon="i-lucide-circle-alert"
                  :title="t('common.loadErrorTitle')"
                  :description="createGroupLastError"
                  :actions="[{ label: t('common.retry'), onClick: refreshCreateGroupGrid }]"
                />

                <CommonAgGrid
                  :pagination="true"
                  :filters="true"
                  :sortable="true"
                  :checkbox="true"
                  :loading="createGroupGridLoading"
                  :column-defs="createGroupColumnDefs"
                  :get-row-id="getCreateStepTwoRowId"
                  :row-selection="{ mode: 'multiRow' }"
                  @grid-ready="onCreateGroupGridReady"
                  @selection-changed="onCreateGroupSelectionChanged"
                />
              </div>
            </template>
          </UStepper>
        </div>
      </template>

      <template #form-modal-create-footer="{ close }">
        <div v-if="createActiveStep === 'step-1'" class="flex justify-end">
          <UButton
            class="ml-auto"
            :label="t('quotation.nextStep')"
            icon="i-lucide-arrow-right"
            size="lg"
            :loading="createValidatingStepOne"
            @click="goToCreateStepTwo"
          />
        </div>

        <div v-else class="flex w-full flex-col gap-3 sm:flex-row sm:items-end">
          <div class="flex shrink-0 items-center">
            <UButton
              :label="t('common.back')"
              color="neutral"
              variant="outline"
              icon="i-lucide-arrow-left"
              @click="goToCreateStepOne"
            />
          </div>

          <div v-if="createShowStepTwoFooterActions" class="flex flex-1 flex-col gap-3 sm:flex-row sm:items-end sm:justify-end">
            <div v-if="createShowAssignControls">
              <USelectMenu
                :key="createAssigneeSelectKey"
                v-model="createBuyerPIC"
                :items="createEmployeeOptions"
                value-key="id"
                label-key="label"
                class="w-full"
                :placeholder="t('quotation.placeholderAssignee')"
                icon="i-lucide-search"
              />
            </div>

            <UButton
              v-if="createShowAssignControls && createCanAssign"
              :label="t('quotation.assignButton')"
              icon="i-lucide-user-check"
              @click="assignCreateBuyerPIC"
            />
            <UButton
              v-if="createAssignedRowsCount > 0"
              :label="t('common.createNew')"
              icon="i-lucide-file-plus"
              :loading="createSubmitting"
              :disabled="!createCanSubmit"
              @click="async () => { if (await submitCreateQuotationRequests()) close() }"
            />
          </div>
        </div>
      </template>
    </CommonAgGrid>

    <QuotationQuickView
      v-if="quickView.row"
      :view="quickView"
      :code="String(quickView.row.quotation_request_code ?? '')"
      :subtitle="Array.isArray(quickView.row.source_codes) && quickView.row.source_codes.length ? `${t('quotation.columnSourceCode')}: ${quickView.row.source_codes.join(', ')}` : undefined"
      :column-defs="quickViewColumnDefs"
      @cell-clicked="openItemQuotesFromCell"
    />
  </div>

  <CommonModal
    v-model:open="editModalOpen"
    size="fullscreen"
    :title="t('quotation.rfqDetailModalTitle')"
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
            <div class="qr-section">
              <USkeleton class="h-3 w-28" />
              <div class="qr-info-grid">
                <div v-for="i in 4" :key="`qr-info-skeleton-${i}`" class="space-y-2">
                  <USkeleton class="h-16 w-full rounded-lg" />
                </div>
              </div>
            </div>
            <div class="qr-rfq-skeleton__summary">
              <USkeleton class="h-3 w-28" />
              <div class="qr-summary-grid">
                <USkeleton v-for="i in 6" :key="`qr-summary-skeleton-${i}`" class="h-20 w-full rounded-lg" />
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

      <div v-else class="qr-modal-body">
        <section class="qr-section qr-section--summary">
          <div class="qr-section__heading">
            <span class="qr-section__accent qr-section__accent--summary" />
            <p class="qr-section__title">
              {{ t('quotation.headerSectionSummary') }}
            </p>
          </div>

          <div class="qr-summary-grid">
            <div
              v-for="stat in rfqSummaryStatFields"
              :key="stat.key"
              class="qr-summary-card"
              :class="stat.card"
            >
              <div class="qr-summary-card__head">
                <div class="qr-summary-card__icon-box" :class="stat.iconBox">
                  <UIcon :name="stat.icon" class="qr-summary-card__icon" :class="stat.iconClass" />
                </div>
                <p class="qr-summary-card__label">
                  {{ t(stat.labelKey) }}
                </p>
              </div>
              <p class="qr-summary-card__value" :class="stat.valueClass">
                {{ rfqSummary[stat.key] }}
              </p>
            </div>
          </div>
        </section>

        <UAlert
          v-if="showCompleteBlockedHint"
          color="warning"
          variant="soft"
          icon="i-lucide-alert-circle"
          :description="t('quotation.completeBlockedHint')"
        />

        <UCard class="qr-rfq-card" :ui="rfqCardUi">
          <template #header>
            <div class="qr-rfq-card__header-row">
              <div class="qr-rfq-card__title-group">
                <div class="qr-rfq-card__icon">
                  <UIcon name="i-lucide-file-input" class="size-5" />
                </div>
                <div class="min-w-0">
                  <p class="qr-rfq-card__title">
                    {{ t('quotation.cardRfqHeaderInfo') }}
                  </p>
                  <div class="qr-rfq-card__lifecycle">
                    <UBadge
                      v-if="isRfqCancelled"
                      color="error"
                      variant="subtle"
                      size="sm"
                    >
                      {{ t('common.statusCancelled') }}
                    </UBadge>
                    <template v-else>
                      <template v-for="(step, index) in RFQ_LIFECYCLE_STEPS" :key="step.slug">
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
                  v-if="!field.cancelOnly || isRfqCancelled"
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

                  <div v-if="field.editable === 'expired_date' && !isViewOnlyMode && isExpiredDateEditable" class="qr-info-field__content">
                    <UFormField
                      :label="fieldLabel(field.key)"
                      :error="editFieldErrors.expired_date"
                      class="space-y-1"
                    >
                      <UInputDate
                        v-model="expiredDateValueModel"
                        class="w-full"
                        icon="i-lucide-calendar"
                      />
                    </UFormField>
                  </div>

                  <div v-else-if="field.editable === 'person_in_charge' && !isViewOnlyMode && isPersonInChargeEditable" class="qr-info-field__content">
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

        <UCard
          v-if="editSourceDocs.length > 0"
          :ui="{ body: 'p-0 sm:p-0' }"
        >
          <template #header>
            <p class="text-sm font-semibold text-highlighted">
              {{ t('quotation.sourceDocsTitle', { count: editSourceDocs.length }) }}
            </p>
          </template>
          <!-- About three blocks tall, with the next one peeking out, so many sources never push the item grid away -->
          <ul class="max-h-80 divide-y divide-default overflow-y-auto">
            <li
              v-for="doc in editSourceDocs"
              :key="doc.code"
              class="relative space-y-3 px-4 py-3"
              :class="doc.code && activeSourceDocCode === doc.code ? 'bg-primary/10' : ''"
            >
              <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <span class="text-sm font-semibold text-primary">{{ doc.code || '—' }}</span>
                <span class="text-sm font-semibold text-highlighted">{{ doc.projectName || '—' }}</span>
                <!-- after:inset-0 stretches the button so the whole block is clickable -->
                <UButton
                  v-if="doc.code && (editSourceDocs.length > 1 || activeSourceDocCode === doc.code)"
                  class="ms-auto after:absolute after:inset-0"
                  size="xs"
                  color="primary"
                  :variant="activeSourceDocCode === doc.code ? 'solid' : 'soft'"
                  :icon="activeSourceDocCode === doc.code ? 'i-lucide-filter-x' : 'i-lucide-filter'"
                  :label="t(activeSourceDocCode === doc.code ? 'quotation.sourceDocFilterClear' : 'quotation.sourceDocFilter')"
                  @click="toggleSourceDocFilter(doc.code)"
                />
              </div>
              <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2 lg:grid-cols-[2fr_3fr_auto_auto]">
                <div>
                  <dt class="text-xs text-muted">
                    {{ colLabel('customer_name') }}
                  </dt>
                  <dd class="mt-0.5 text-highlighted">
                    {{ doc.customerName || '—' }}
                  </dd>
                </div>
                <div>
                  <dt class="text-xs text-muted">
                    {{ colLabel('request_description') }}
                  </dt>
                  <dd class="mt-0.5 text-highlighted">
                    {{ doc.description || '—' }}
                  </dd>
                </div>
                <div class="whitespace-nowrap">
                  <dt class="text-xs text-muted">
                    {{ colLabel('estimated_quotation_date') }}
                  </dt>
                  <dd class="mt-0.5 text-highlighted">
                    {{ formatDate(doc.quoteBy) || '—' }}
                  </dd>
                </div>
                <div class="whitespace-nowrap">
                  <dt class="text-xs text-muted">
                    {{ colLabel('estimated_time_delivery') }}
                  </dt>
                  <dd class="mt-0.5 text-highlighted">
                    {{ formatDate(doc.deliverBy) || '—' }}
                  </dd>
                </div>
              </dl>
            </li>
          </ul>
        </UCard>

        <div ref="tabContentRef" class="flex flex-col gap-3">
          <CommonModal
            v-model:open="supplierPickerOpen"
            size="5xl"
            :title="t('quotation.addSupplierTooltip')"
            :show-close="true"
            :dismissible="true"
            :ui="{ body: 'flex min-h-0 flex-1 flex-col overflow-hidden p-4 sm:p-6' }"
            @update:open="onSupplierPickerUpdateOpen"
          >
            <template #footer>
              <div class="flex w-full justify-end gap-2">
                <UButton
                  :label="t('common.cancel')"
                  color="neutral"
                  variant="ghost"
                  @click="onSupplierPickerUpdateOpen(false)"
                />
                <UButton
                  :label="t('common.confirm')"
                  icon="i-lucide-check"
                  color="primary"
                  @click="confirmSupplierPicker"
                />
              </div>
            </template>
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
                  @update:model-value="(v) => mergeSupplierPickerSelection(
                    v,
                    supplierPickerEditingItemIds.length === 1
                      ? (supplierPickerEditingItemIds[0] ?? null)
                      : null
                  )"
                >
                  <template #item-label="{ item }">
                    <UTooltip
                      :text="supplierPickerTooltipForItem(item)"
                      :disabled="!supplierPickerShowProductTooltips || !supplierPickerTooltipForItem(item)"
                      :content="{ side: 'right', collisionPadding: 12 }"
                      :ui="{
                        content: 'h-auto max-h-[min(50vh,20rem)] max-w-xs overflow-y-auto px-2.5 py-1.5',
                        text: 'whitespace-pre-line break-words text-wrap'
                      }"
                    >
                      <span class="block max-w-full truncate font-medium text-default">{{ item.label }}</span>
                    </UTooltip>
                    <span
                      v-if="item.suffix"
                      class="block truncate text-xs text-muted"
                    >{{ item.suffix }}</span>
                  </template>
                </CommonCommandPalette>
              </div>
            </template>
          </CommonModal>

          <CommonAgGrid
            :pagination="true"
            :filters="true"
            :sortable="true"
            :actions="editItemsGridActions"
            :checkbox="canEditSuppliers"
            :row-selection="editItemsRowSelection"
            :get-row-id="getEditItemRowId"
            :refresh="true"
            :create="editItemsGridCreateConfig"
            :column-defs="editItemColumnDefs"
            :context="editItemsGridContext"
            @grid-ready="onEditGridReady"
            @selection-changed="onEditItemsSelectionChanged"
          >
            <template #extra-actions>
              <UButton
                v-if="canEditSuppliers && editItemsSelectedCount > 0"
                :label="t('quotation.assignSuppliersBulk')"
                icon="i-lucide-plus"
                color="primary"
                size="lg"
                @click="openSupplierPickerForSelectedItems"
              />
              <UPopover
                v-if="canBulkDeleteSelectedItems"
                arrow
                :dismissible="false"
                :content="{ side: 'bottom', align: 'end' }"
              >
                <UButton
                  :label="t('common.delete')"
                  icon="i-lucide-trash-2"
                  color="error"
                  size="lg"
                />
                <template #content="{ close }">
                  <div class="w-64 space-y-3 p-3">
                    <p class="text-sm text-muted">
                      {{ t('quotation.deleteLinesBulkConfirm', { count: editItemsSelectedDeletableCount }) }}
                    </p>
                    <div class="flex items-center justify-between gap-2">
                      <UButton
                        size="xs"
                        color="error"
                        icon="i-lucide-trash-2"
                        :loading="deletingItems"
                        :disabled="deletingItems"
                        @click="async () => { await confirmDeleteSelectedItems(); close() }"
                      >
                        {{ t('common.delete') }}
                      </UButton>
                      <UButton
                        size="xs"
                        variant="ghost"
                        :disabled="deletingItems"
                        @click="close"
                      >
                        {{ t('common.cancel') }}
                      </UButton>
                    </div>
                  </div>
                </template>
              </UPopover>
              <UButton
                v-if="canBulkCancelSelectedItems"
                :label="t('common.cancel')"
                icon="i-lucide-ban"
                color="warning"
                size="lg"
                @click="openCancelForSelectedItems"
              />
              <UButton
                :label="t('quotation.tabRelatedQuotations')"
                icon="i-lucide-file-stack"
                color="info"
                size="lg"
                @click="openRelatedQuotationsDrawer"
              />
            </template>
          </CommonAgGrid>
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
            @click="() => { cancelRfqModalOpen = true }"
          />
        </div>
        <div class="flex flex-wrap items-center justify-end gap-2">
          <UButton
            v-if="canCompleteRequest"
            :label="t('quotation.completeRequest')"
            icon="i-lucide-circle-check"
            color="success"
            :loading="completingRequest && completeTargetRequestId === editRequestId"
            :disabled="completingRequest"
            @click="completeQuotationRequestFromModal"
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
          <UPopover
            v-if="canShowSendRfq && sendRfqUnassignedCount > 0"
            arrow
            :content="{ side: 'top', align: 'end' }"
          >
            <UButton
              :label="t('quotation.actionSendFromModal')"
              icon="i-lucide-send"
              color="neutral"
              variant="soft"
              :loading="sendingRfq"
              :disabled="sendingRfq || savingRequest"
            />
            <template #content="{ close }">
              <div class="w-72 space-y-3 p-3">
                <p class="text-sm text-muted">
                  {{ t('quotation.sendPartialConfirm', { count: sendRfqUnassignedCount }) }}
                </p>
                <div class="flex justify-end gap-2">
                  <UButton
                    size="xs"
                    color="neutral"
                    variant="ghost"
                    :label="t('common.cancel')"
                    @click="close()"
                  />
                  <UButton
                    size="xs"
                    icon="i-lucide-send"
                    :label="t('quotation.actionSendFromModal')"
                    @click="() => { close(); sendRfqFromModal() }"
                  />
                </div>
              </div>
            </template>
          </UPopover>
          <UButton
            v-else-if="canShowSendRfq"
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
    v-model:open="relatedQuotationsDrawerOpen"
    stacked
  >
    <template #body>
      <div class="flex min-h-0 flex-1 flex-col gap-3 p-4">
        <UAlert
          v-if="quotationsError"
          color="error"
          icon="i-lucide-circle-alert"
          :title="t('common.loadErrorTitle')"
          :description="quotationsError"
          :actions="[{ label: t('common.retry'), onClick: () => quotationsGridApi?.purgeInfiniteCache() }]"
        />

        <CommonAgGridFormFooterScope
          v-if="relatedQuotationsDrawerOpen && editRequestId"
          :visible="quotationItemsFormFooterVisible"
        >
          <CommonAgGrid
            ref="quotationsTabGridRef"
            :pagination="true"
            :filters="true"
            :sortable="true"
            :actions="quotationsTabGridActions"
            :checkbox="false"
            :refresh="true"
            :column-defs="quotationsColumnDefs"
            :get-row-id="getRelatedQuotationRowId"
            :form-modal-ui="overlayStackDrawerFormUi"
            :get-row-class="(p: { data?: unknown }) => getQuotationRowClass(p.data as Record<string, unknown> | undefined)"
            @grid-ready="onQuotationsGridReady"
            @form-modal-closed="onQuotationDetailFormClosed"
          >
            <template #form-modal-edit-header>
              {{ t('quotation.quotationDetailTitle') }}
            </template>

            <template #form-modal-edit>
              <UAlert
                v-if="quotationItemsError"
                color="error"
                icon="i-lucide-circle-alert"
                :title="t('common.loadErrorTitle')"
                :description="quotationItemsError"
              />
              <div v-else-if="focusQuotation" class="flex flex-col gap-4">
                <UCard class="qr-rfq-card" :ui="rfqCardUi">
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
                        :color="statusBadgeColor(focusQuotation.status)"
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
                          class="qr-info-field"
                          :class="[
                            rfqHeaderInfoAccent(field.key).card,
                            field.wide ? 'qr-info-field--wide' : '',
                            field.span2 ? 'qr-info-field--span-2' : '',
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
                                'qr-info-field__value--pre': field.key === 'cancel_reason' || field.multiline
                              }"
                            >
                              {{ formatQuotationHeaderFieldValue(field) }}
                            </p>
                          </div>
                        </div>
                      </template>

                      <div
                        v-for="field in quotationDocumentTotalFields"
                        :key="field.key"
                        class="qr-info-field"
                        :class="rfqHeaderInfoAccent('total_amount').card"
                      >
                        <div
                          class="qr-info-field__icon-box"
                          :class="rfqHeaderInfoAccent('total_amount').iconBox"
                        >
                          <UIcon
                            name="i-lucide-calculator"
                            class="qr-info-field__icon"
                            :class="rfqHeaderInfoAccent('total_amount').icon"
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

                <QuotationAttachments
                  :quotation-id="focusQuotation.id"
                  scope="internal"
                />

                <CommonModal
                  v-model:open="itemPickerOpen"
                  size="md"
                  :title="t('quotation.itemPickerTitle')"
                  :show-close="true"
                  :dismissible="false"
                  :ui="{ ...overlayStackConfirmUi, body: 'flex min-h-0 flex-1 flex-col overflow-hidden p-4 sm:p-6' }"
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

                <CommonAgGrid
                  :pagination="true"
                  :filters="true"
                  :sortable="true"
                  :actions="quotationItemsGridActions"
                  :checkbox="false"
                  :refresh="true"
                  :column-defs="quotationItemsColumnDefs"
                  :get-row-id="getQuotationItemRowId"
                  :get-row-class="(p: { data?: unknown }) => getQuotationRowClass(p.data as Record<string, unknown> | undefined)"
                  @grid-ready="onQuotationItemsGridReady"
                />
              </div>
            </template>

            <template
              v-if="quotationItemsFormFooterVisible"
              #form-modal-edit-footer
            >
              <div class="flex w-full flex-wrap items-center justify-end gap-2">
                <UButton
                  v-if="canCancelQuotation"
                  :label="t('quotation.actionCancelQuotation')"
                  icon="i-lucide-ban"
                  color="warning"
                  variant="outline"
                  @click="openCancelQuotationModal"
                />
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
                  v-if="showQuotationExpiredUpdateButton"
                  :label="t('quotation.update')"
                  icon="i-lucide-save"
                  color="primary"
                  :loading="savingRequest"
                  :disabled="savingRequest"
                  @click="saveQuotationExpiredDate"
                />
              </div>
            </template>
          </CommonAgGrid>
        </CommonAgGridFormFooterScope>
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

  <CommonModal
    v-model:open="cancelRfqModalOpen"
    size="md"
    :title="t('quotation.cancelRfqTitle')"
    :ui="overlayStackConfirmUi"
    dismissible
  >
    <template #body>
      <UTextarea v-model="cancelRfqReason" :rows="8" class="w-full" />
    </template>
    <template v-if="cancelRfqReason.trim()" #footer>
      <UButton
        :label="t('quotation.cancelRfqConfirm')"
        color="warning"
        icon="i-lucide-ban"
        :loading="cancelRfqSubmitting"
        :disabled="cancelRfqSubmitting"
        @click="confirmCancelRfqFromModal"
      />
    </template>
  </CommonModal>

  <CommonModal
    v-model:open="cancelReasonModalOpen"
    size="md"
    :title="t('common.cancellationReason')"
    :ui="overlayStackConfirmUi"
    @update:open="(open) => { if (!open) closeCancelReasonModal() }"
  >
    <template #body>
      <UTextarea
        v-if="cancelReasonModalEditable"
        v-model="cancelReasonDraft"
        :rows="8"
        class="w-full"
        :placeholder="t('supplierPortal.textFieldModalPlaceholder')"
      />
      <p
        v-else
        class="whitespace-pre-wrap text-sm text-default"
      >
        {{ cancelReasonDraft }}
      </p>
    </template>
    <template v-if="cancelReasonModalEditable && cancelReasonDraft.trim()" #footer>
      <UButton
        :label="t('quotation.cancelLineConfirm')"
        color="warning"
        icon="i-lucide-ban"
        :loading="cancelLineSubmitting"
        :disabled="cancelLineSubmitting"
        @click="saveCancelReasonModal"
      />
    </template>
  </CommonModal>

  <CommonModal
    v-model:open="qiCancelReasonModalOpen"
    size="md"
    :title="t('common.cancellationReason')"
    :ui="overlayStackConfirmUi"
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

  <CommonDrawer
    v-model:open="addItemsDrawerOpen"
    stacked
  >
    <template #body>
      <div class="flex min-h-0 flex-1 flex-col gap-4 p-4">
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
          <UFormField
            :label="t('quotation.fieldDateRange')"
            :error="addItemsFieldErrors.dateRange"
            required
            class="md:col-span-2 xl:col-span-1"
          >
            <CommonInputDateRange v-model="addItemsFilters.dateRange" />
          </UFormField>

          <UFormField
            :label="t('quotation.fieldProductGroup')"
            :error="addItemsFieldErrors.productGroup"
          >
            <USelect
              v-model="addItemsFilters.productGroup"
              :items="productGroupOptions"
              value-key="code"
              label-key="name"
              :loading="createLoadingLookups"
              multiple
              class="w-full"
              :placeholder="t('quotation.placeholderProductGroup')"
              icon="i-lucide-search"
            />
          </UFormField>

          <UFormField
            :label="t('common.manufacturer')"
            :error="addItemsFieldErrors.manufacturer"
          >
            <USelect
              v-model="addItemsFilters.manufacturer"
              :items="manufacturerOptions"
              value-key="code"
              label-key="name"
              :loading="createLoadingLookups"
              multiple
              class="w-full"
              :placeholder="t('quotation.placeholderManufacturer')"
              icon="i-lucide-search"
            />
          </UFormField>
        </div>

        <UFormField :error="addItemsFieldErrors.items">
          <div class="min-h-0 flex-1">
            <CommonAgGrid
              :pagination="true"
              :filters="true"
              :sortable="true"
              :checkbox="true"
              :loading="addItemsGridLoading"
              :refresh="addItemsRefreshDatasource"
              :create="addItemsGridCreateConfig"
              :column-defs="addItemsColumnDefs"
              :get-row-id="getCreateStepTwoRowId"
              :row-selection="addItemsRowSelection"
              @grid-ready="onAddItemsGridReady"
              @selection-changed="onAddItemsSelectionChanged"
              @create="submitAddItems"
            />
          </div>
        </UFormField>
      </div>
    </template>
  </CommonDrawer>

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

  <CommonModal
    v-model:open="listCancelModalOpen"
    size="md"
    :title="t('quotation.cancelRfqTitle')"
    dismissible
  >
    <template #body>
      <UTextarea v-model="listCancelReason" :rows="8" class="w-full" />
    </template>
    <template v-if="listCancelReason.trim()" #footer>
      <UButton
        :label="t('quotation.cancelRfqConfirm')"
        color="warning"
        icon="i-lucide-ban"
        :loading="listCancelSubmitting"
        :disabled="listCancelSubmitting"
        @click="confirmListCancelRfq"
      />
    </template>
  </CommonModal>
  <!-- Last on purpose: portals mount in template order, so this must come after the fullscreen RFQ modal to stack above it. -->
  <QuotationItemSupplierQuotesModal
    v-model:open="itemQuotesOpen"
    :item-code="itemQuotesInfo.code"
    :item-name="itemQuotesInfo.name"
    :meta="itemQuotesInfo.meta"
    :load="loadItemQuotes"
  />
</template>
