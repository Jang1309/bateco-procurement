<script setup lang="ts">
import './quotation-review.page.css'
import { REVIEW_LIFECYCLE_STEPS, rfqCardUi, useQuotationReviewPage } from './useQuotationReviewPage'

definePageMeta({ middleware: 'auth' })

const {
  t,
  formatQuotationReviewStatus,
  loading,
  activeStatusTab,
  statusTabItems,
  selectedStatusItem,
  statusSelectWidthCh,
  columnDefs,
  quickView,
  quickViewColumnDefs,
  getRowId,
  gridActions,
  gridCreate,
  createRfqId,
  createCriteriaIds,
  createRfqOptions,
  createCriteriaOptions,
  createLoadingOptions,
  createSubmitting,
  submitCreate,
  criteriaModalOpen,
  criteriaLoading,
  criteriaSaving,
  criteriaDeletingId,
  criteriaCatalog,
  criterionFormOpen,
  criterionFormMode,
  criterionForm,
  criterionFormErrors,
  criterionFormCanSave,
  openCriteriaModal,
  openCriterionCreateForm,
  openCriterionEditForm,
  saveCriterionForm,
  confirmDeleteCriterion,
  workModalOpen,
  workModalTitle,
  workLoading,
  workError,
  workReview,
  workDetail,
  workCriteria,
  workMode,
  workIsEditable,
  workCanEnterSelectionMode,
  enterSupplierSelectionMode,
  isReviewEvaluating,
  showCandidateEvaluationDetails,
  showWorkModalFooter,
  canRunReviewEvaluation,
  canRefreshReviewEvaluation,
  canSaveReviewSelections,
  canSubmitReview,
  canApproveReview,
  canRejectReview,
  canCancelReview,
  reviewStatus,
  workSaving,
  workSubmitting,
  workApproving,
  workRejecting,
  workEvaluating,
  workAllSuppliersSelected,
  workHeaderFields,
  headerFieldAccent,
  workItemMatrixColumnDefs,
  createWorkItemCandidatesDatasource,
  formatReviewItemTitle,
  formatReviewItemCodeLine,
  getWorkItemRowId,
  getWorkItemMatrixRowClassFor,
  onWorkItemGridReady,
  syncWorkItemMatrixSelection,
  onWorkItemSelectionChanged,
  workItemMatrixActions,
  candidateEvaluationDetailOpen,
  candidateEvaluationDetail,
  comparisonModalOpen,
  comparisonModalItem,
  openComparisonModal,
  comparisonMatrixLoading,
  comparisonPivotColumnDefs,
  comparisonPivotRows,
  getComparisonRowId,
  getWorkItemRecommendedSupplierName,
  getWorkItemSelectedSupplierName,
  workItemNeedsReason,
  remarkByItemId,
  setRemark,
  reviewStatusBadgeColor,
  saveWorkSelections,
  submitWorkReview,
  openSubmitModal,
  submitModalOpen,
  submitDescription,
  approveWorkReview,
  openRejectModal,
  rejectModalOpen,
  rejectReason,
  confirmReject,
  rerunEvaluation,
  refreshWorkDetail,
  cancelModalOpen,
  cancelReason,
  cancelSubmitting,
  confirmCancel,
  openCancelModalFromWork,
  isReviewCancelled,
  isReviewRejected,
  lifecycleActiveIndex,
  workSummary,
  workSummaryStatFields
} = useQuotationReviewPage()
</script>

<template>
  <div class="qrev-page">
    <CommonAgGrid
      v-bind="quickView.grid"
      :pagination="true"
      :filters="true"
      :sortable="true"
      :actions="gridActions"
      :checkbox="false"
      :refresh="true"
      :create="gridCreate"
      :loading="loading"
      :column-defs="columnDefs"
      :get-row-id="getRowId"
      :tree-data="activeStatusTab === 'all' ? 'status' : false"
    >
      <template #extra-actions>
        <UButton
          :label="t('quotationReview.criteriaManage')"
          icon="i-lucide-sparkles"
          size="lg"
          variant="outline"
          @click="openCriteriaModal"
        />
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
        <UFormField :label="t('quotationReview.createRfqLabel')" required>
          <USelectMenu
            v-model="createRfqId"
            :items="createRfqOptions"
            value-key="value"
            :loading="createLoadingOptions"
            :placeholder="t('quotationReview.createRfqPlaceholder')"
            class="w-full"
          />
        </UFormField>
        <UFormField :label="t('common.criteria')" required class="mt-3">
          <USelectMenu
            v-model="createCriteriaIds"
            :items="createCriteriaOptions"
            value-key="value"
            multiple
            :loading="createLoadingOptions"
            :placeholder="t('quotationReview.createCriteriaPlaceholder')"
            class="w-full"
          />
        </UFormField>
        <p class="mt-2 text-sm text-muted">
          {{ t('quotationReview.createHint') }}
        </p>
      </template>
      <template #form-modal-create-footer>
        <UButton
          :label="t('quotationReview.createAndEvaluate')"
          icon="i-lucide-sparkles"
          :loading="createSubmitting"
          :disabled="createSubmitting"
          @click="submitCreate"
        />
      </template>
    </CommonAgGrid>

    <QuotationQuickView
      v-if="quickView.row"
      :view="quickView"
      :code="quickView.row.code"
      :subtitle="quickView.row.quotation_request_code"
      :column-defs="quickViewColumnDefs"
    />
  </div>

  <CommonModal
    v-model:open="workModalOpen"
    size="fullscreen"
    :title="workModalTitle"
  >
    <template #body>
      <div v-if="workLoading" class="qrev-modal-body">
        <UCard class="qr-rfq-card" :ui="rfqCardUi">
          <template #header>
            <USkeleton class="h-5 w-64" />
          </template>
          <div class="space-y-3 p-4">
            <USkeleton class="h-10 w-full" />
            <USkeleton class="h-10 w-full" />
          </div>
        </UCard>
      </div>

      <UAlert
        v-else-if="workError"
        color="error"
        icon="i-lucide-circle-alert"
        :title="t('common.loadErrorTitle')"
        :description="workError"
      />

      <div v-else-if="workReview" class="qrev-modal-body">
        <div v-if="isReviewEvaluating" class="qrev-evaluating-panel">
          <div class="flex items-center gap-3">
            <UIcon name="i-lucide-loader-circle" class="size-5 shrink-0 animate-spin text-primary" />
            <div class="min-w-0 flex-1">
              <p class="text-sm font-medium">
                {{ t('common.statusEvaluating') }}
              </p>
              <p class="text-sm text-muted">
                {{ t('quotationReview.evaluatingHint') }}
              </p>
            </div>
          </div>
          <UProgress class="mt-3" />
        </div>

        <UAlert
          v-else-if="workIsEditable"
          color="primary"
          variant="subtle"
          icon="i-lucide-mouse-pointer-click"
          :title="t('common.selectSupplier')"
          :description="t('quotationReview.selectionHint')"
        />

        <section class="qr-section qr-section--summary">
          <div class="qr-section__heading">
            <span class="qr-section__accent qr-section__accent--summary" />
            <p class="qr-section__title">
              {{ t('quotationReview.headerSectionSummary') }}
            </p>
          </div>
          <div class="qrev-summary-grid">
            <div
              v-for="stat in workSummaryStatFields"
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
                {{ workSummary[stat.key] }}
              </p>
            </div>
          </div>
        </section>

        <UCard class="qr-rfq-card" :ui="rfqCardUi">
          <template #header>
            <div class="qr-rfq-card__header-row">
              <div class="qr-rfq-card__title-group">
                <div class="qr-rfq-card__icon">
                  <UIcon name="i-lucide-clipboard-check" class="size-5" />
                </div>
                <div class="min-w-0">
                  <p class="qr-rfq-card__title">
                    {{ t('quotationReview.cardHeader') }}
                  </p>
                  <div class="qr-rfq-card__lifecycle">
                    <UBadge v-if="isReviewCancelled" color="error" variant="subtle" size="sm">
                      {{ t('common.statusCancelled') }}
                    </UBadge>
                    <UBadge v-else-if="isReviewRejected" color="error" variant="subtle" size="sm">
                      {{ t('quotationReview.statusRejected') }}
                    </UBadge>
                    <template v-else>
                      <template v-for="(step, index) in REVIEW_LIFECYCLE_STEPS" :key="step.slug">
                        <UBadge
                          size="sm"
                          :color="lifecycleActiveIndex >= index ? 'primary' : 'neutral'"
                          :variant="lifecycleActiveIndex === index ? 'solid' : 'subtle'"
                        >
                          {{ t(step.key) }}
                        </UBadge>
                        <UIcon
                          v-if="index < REVIEW_LIFECYCLE_STEPS.length - 1"
                          name="i-lucide-chevron-right"
                          class="size-3.5 text-dimmed"
                        />
                      </template>
                    </template>
                  </div>
                </div>
              </div>
              <UBadge
                v-if="workReview.status"
                :color="reviewStatusBadgeColor(workReview.status)"
                variant="subtle"
                class="qr-rfq-card__status"
              >
                {{ formatQuotationReviewStatus(workReview.status, t, workReview.status_label, {
                  qcDocStatus: workReview.qc_doc_status ?? null,
                  approvalStage: workPermissions?.approval_stage ?? null
                }) }}
              </UBadge>
            </div>
          </template>

          <UAlert
            v-if="workPermissions?.qc_bravo_unavailable"
            color="warning"
            variant="subtle"
            :title="t('quotationReview.bravoUnavailableWarning')"
            class="mb-3"
          />
          <UAlert
            v-if="workPermissions?.submit_in_progress"
            color="info"
            variant="subtle"
            :title="t('quotationReview.submitInProgress')"
            class="mb-3"
          />
          <UAlert
            v-if="workPermissions?.approval_in_progress"
            color="info"
            variant="subtle"
            :title="t('quotationReview.approvalInProgress')"
            class="mb-3"
          />

          <div class="qr-rfq-card__body">
            <div class="qr-section">
              <div class="qr-section__heading">
                <span class="qr-section__accent qr-section__accent--general" />
                <p class="qr-section__title">
                  {{ t('common.sectionGeneral') }}
                </p>
              </div>
              <div class="qr-info-grid">
                <div
                  v-for="field in workHeaderFields"
                  :key="field.key"
                  class="qr-info-field"
                  :class="headerFieldAccent(field.tone).card"
                >
                  <div class="qr-info-field__icon-box" :class="headerFieldAccent(field.tone).iconBox">
                    <UIcon :name="field.icon" class="qr-info-field__icon" :class="headerFieldAccent(field.tone).icon" />
                  </div>
                  <div class="qr-info-field__content">
                    <p class="qr-info-field__label">
                      {{ field.label }}
                    </p>
                    <p
                      class="qr-info-field__value"
                      :class="{ 'qr-info-field__value--mono': field.mono, 'qr-info-field__value--emphasis': field.emphasis }"
                    >
                      {{ field.value }}
                    </p>
                  </div>
                </div>
              </div>
            </div>

            <div v-if="workReview.ai_summary" class="qr-section">
              <div class="qr-info-field qr-info-field--wide qr-accent-card--violet">
                <div class="qr-info-field__icon-box qr-accent-icon-box--violet">
                  <UIcon name="i-lucide-sparkles" class="qr-info-field__icon qr-accent-icon--violet" />
                </div>
                <div class="qr-info-field__content">
                  <p class="qr-info-field__label">
                    {{ t('quotationReview.fieldAiSummary') }}
                  </p>
                  <p class="qr-info-field__value qr-info-field__value--pre">
                    {{ workReview.ai_summary }}
                  </p>
                </div>
              </div>
            </div>

            <div v-if="workCriteria.length > 0" class="qr-section">
              <p class="mb-2 text-sm font-medium text-muted">
                {{ t('quotationReview.criteriaSection') }}
              </p>
              <div class="flex flex-wrap gap-2">
                <UBadge
                  v-for="criterion in workCriteria"
                  :key="criterion.criterion_id ?? criterion.id"
                  color="primary"
                  variant="subtle"
                >
                  {{ criterion.criterion_name || criterion.name }}
                </UBadge>
              </div>
            </div>

            <div v-if="workReview.rejection_reason" class="qr-section">
              <UAlert color="error" variant="subtle" icon="i-lucide-message-square-warning">
                <template #title>
                  {{ t('quotationReview.fieldRejectReason') }}
                </template>
                <template #description>
                  {{ workReview.rejection_reason }}
                </template>
              </UAlert>
            </div>
          </div>
        </UCard>

        <div class="qrev-items-heading">
          <div class="qr-section__heading">
            <span class="qr-section__accent qr-section__accent--summary" />
            <p class="qr-section__title">
              {{ t('quotationReview.itemsSection') }}
              <span class="ml-2 font-normal normal-case tracking-normal text-muted">
                ({{ workDetail?.items?.length ?? 0 }})
              </span>
            </p>
          </div>
        </div>

        <UCard
          v-for="item in workDetail?.items ?? []"
          :key="item.id"
          class="qr-rfq-card shrink-0"
          :ui="rfqCardUi"
        >
          <template #header>
            <div class="qr-rfq-card__header-row">
              <div class="qr-rfq-card__title-group">
                <div class="qr-item-detail-card__icon">
                  <UIcon name="i-lucide-package" class="size-5" />
                </div>
                <div class="min-w-0 flex-1">
                  <p class="qr-item-detail-card__title">
                    {{ formatReviewItemTitle(item) }}
                  </p>
                  <p v-if="formatReviewItemCodeLine(item)" class="qr-item-detail-card__subtitle">
                    {{ formatReviewItemCodeLine(item) }}
                  </p>
                  <div v-if="getWorkItemSelectedSupplierName(item)" class="mt-2">
                    <span class="qrev-selected-chip">
                      <UIcon name="i-lucide-badge-check" class="size-3.5 shrink-0" />
                      <span class="truncate">
                        {{ t('quotationReview.selectedSupplier') }}:
                        {{ getWorkItemSelectedSupplierName(item) }}
                      </span>
                    </span>
                  </div>
                </div>
              </div>
              <UButton
                v-if="showCandidateEvaluationDetails"
                :label="t('quotationReview.actionCompareDetail')"
                icon="i-lucide-git-compare"
                size="sm"
                variant="outline"
                :disabled="item.candidates.length === 0"
                @click="openComparisonModal(item)"
              />
            </div>
          </template>

          <div class="qr-rfq-card__body space-y-4">
            <UAlert
              v-if="showCandidateEvaluationDetails && getWorkItemRecommendedSupplierName(item)"
              color="info"
              variant="subtle"
              icon="i-lucide-sparkles"
              :title="t('quotationReview.systemSuggestSupplier', { name: getWorkItemRecommendedSupplierName(item) })"
            >
              <template v-if="item.recommendation_reason" #description>
                {{ item.recommendation_reason }}
              </template>
            </UAlert>

            <CommonAgGrid
              :key="`candidate-${item.id}-${workIsEditable ? 'edit' : 'view'}-${workReview?.updated_at}`"
              :refresh="() => createWorkItemCandidatesDatasource(item)"
              :pagination="true"
              :filters="true"
              :sortable="true"
              :checkbox="false"
              :radio="workIsEditable"
              :actions="showCandidateEvaluationDetails ? workItemMatrixActions(item) : false"
              :loading="workSaving || workSubmitting || isReviewEvaluating"
              :column-defs="workItemMatrixColumnDefs"
              :get-row-id="getWorkItemRowId"
              :get-row-class="getWorkItemMatrixRowClassFor(item)"
              @grid-ready="onWorkItemGridReady(item, $event)"
              @model-updated="syncWorkItemMatrixSelection(item)"
              @selection-changed="onWorkItemSelectionChanged(item, $event)"
            />

            <UFormField
              v-if="workIsEditable && workItemNeedsReason(item)"
              :label="t('quotationReview.fieldSelectionReason')"
            >
              <UTextarea
                :model-value="remarkByItemId[item.id] ?? ''"
                :rows="2"
                class="w-full"
                @update:model-value="setRemark(item.id, String($event ?? ''))"
              />
            </UFormField>
            <div v-else-if="item.remark" class="text-sm">
              <span class="text-muted">{{ t('quotationReview.fieldSelectionReason') }}:</span>
              {{ item.remark }}
            </div>
          </div>
        </UCard>
      </div>
    </template>

    <template
      v-if="showWorkModalFooter"
      #footer
    >
      <div class="flex w-full flex-wrap items-center justify-end gap-2">
        <UButton
          v-if="canRunReviewEvaluation"
          :label="t('quotationReview.actionRunEvaluation')"
          icon="i-lucide-sparkles"
          color="primary"
          :loading="workEvaluating"
          @click="rerunEvaluation"
        />
        <UButton
          v-if="canRefreshReviewEvaluation"
          :label="t('common.refresh')"
          icon="i-lucide-refresh-cw"
          variant="soft"
          color="neutral"
          @click="refreshWorkDetail"
        />
        <UButton
          v-if="workCanEnterSelectionMode"
          :label="t('common.selectSupplier')"
          icon="i-lucide-mouse-pointer-click"
          color="primary"
          @click="enterSupplierSelectionMode"
        />
        <UButton
          v-if="canSaveReviewSelections"
          :label="t('common.save')"
          icon="i-lucide-save"
          color="primary"
          variant="soft"
          :loading="workSaving"
          :disabled="workSaving"
          @click="saveWorkSelections"
        />
        <UButton
          v-if="canSubmitReview"
          :label="t('quotationReview.actionSubmit')"
          icon="i-lucide-send"
          color="primary"
          :disabled="workSubmitting || isReviewEvaluating"
          @click="openSubmitModal"
        />
        <UButton
          v-if="canApproveReview"
          :label="t('quotationReview.actionApprove')"
          icon="i-lucide-check-check"
          color="primary"
          :loading="workApproving"
          @click="approveWorkReview"
        />
        <UButton
          v-if="canRejectReview"
          :label="t('quotationReview.actionReject')"
          icon="i-lucide-x"
          color="error"
          :loading="workRejecting"
          @click="openRejectModal"
        />
        <UButton
          v-if="canCancelReview"
          :label="t('quotationReview.actionCancel')"
          icon="i-lucide-ban"
          color="warning"
          :loading="cancelSubmitting"
          :disabled="cancelSubmitting"
          @click="openCancelModalFromWork"
        />
      </div>
    </template>
  </CommonModal>

  <CommonModal
    v-model:open="candidateEvaluationDetailOpen"
    size="md"
    :title="t('quotationReview.strengthsAndWeaknesses')"
    dismissible
    :ui="{ overlay: 'z-[60]', content: 'z-[60]' }"
  >
    <template #body>
      <div v-if="candidateEvaluationDetail" class="space-y-4">
        <ul v-if="candidateEvaluationDetail.analysis?.strengths?.length" class="list-disc pl-5 text-sm text-success">
          <li
            v-for="(s, i) in candidateEvaluationDetail.analysis.strengths"
            :key="`s-${candidateEvaluationDetail.id}-${i}`"
          >
            {{ s }}
          </li>
        </ul>
        <ul v-if="candidateEvaluationDetail.analysis?.weaknesses?.length" class="list-disc pl-5 text-sm text-warning">
          <li
            v-for="(w, i) in candidateEvaluationDetail.analysis.weaknesses"
            :key="`w-${candidateEvaluationDetail.id}-${i}`"
          >
            {{ w }}
          </li>
        </ul>
      </div>
    </template>
  </CommonModal>

  <CommonDrawer
    v-model:open="comparisonModalOpen"
  >
    <template #body>
      <div v-if="comparisonModalItem" class="space-y-4 p-4">
        <div class="qrev-score-breakdown">
          <CommonAgGrid
            :key="`compare-${comparisonModalItem.id}`"
            :row-data="comparisonPivotRows"
            :loading="comparisonMatrixLoading"
            :filters="true"
            :sortable="true"
            :checkbox="false"
            :column-defs="comparisonPivotColumnDefs"
            :get-row-id="getComparisonRowId"
          />
        </div>
      </div>
    </template>
  </CommonDrawer>

  <CommonModal
    v-model:open="rejectModalOpen"
    size="md"
    :title="t('quotationReview.rejectTitle')"
    dismissible
  >
    <template #body>
      <UTextarea v-model="rejectReason" :rows="8" class="w-full" />
    </template>
    <template v-if="rejectReason.trim()" #footer>
      <UButton
        :label="t('quotationReview.actionReject')"
        color="error"
        icon="i-lucide-x"
        :loading="workRejecting"
        :disabled="workRejecting"
        @click="confirmReject"
      />
    </template>
  </CommonModal>

  <CommonModal
    v-model:open="submitModalOpen"
    size="md"
    :title="t('quotationReview.submitTitle')"
    dismissible
  >
    <template #body>
      <UFormField :label="t('common.content')">
        <UTextarea
          v-model="submitDescription"
          :rows="8"
          class="w-full"
          :placeholder="t('quotationReview.submitDescriptionPlaceholder')"
        />
      </UFormField>
    </template>
    <template #footer>
      <UButton
        :label="t('quotationReview.actionSubmit')"
        icon="i-lucide-send"
        color="primary"
        :loading="workSubmitting"
        :disabled="workSubmitting"
        @click="submitWorkReview"
      />
    </template>
  </CommonModal>

  <CommonModal
    v-model:open="cancelModalOpen"
    size="md"
    :title="t('quotationReview.cancelTitle')"
    dismissible
  >
    <template #body>
      <UTextarea v-model="cancelReason" :rows="8" class="w-full" />
    </template>
    <template v-if="cancelReason.trim()" #footer>
      <UButton
        :label="t('quotationReview.cancelConfirm')"
        color="warning"
        icon="i-lucide-ban"
        :loading="cancelSubmitting"
        :disabled="cancelSubmitting"
        @click="confirmCancel"
      />
    </template>
  </CommonModal>

  <CommonModal v-model:open="criteriaModalOpen" size="xl" :title="t('quotationReview.criteriaManage')">
    <template #body>
      <div class="mb-4 flex items-center justify-between gap-2">
        <p class="text-sm text-muted">
          {{ t('quotationReview.criteriaManageHint') }}
        </p>
        <UButton
          :label="t('quotationReview.criteriaAdd')"
          icon="i-lucide-plus"
          size="sm"
          @click="openCriterionCreateForm"
        />
      </div>
      <div v-if="criteriaLoading" class="flex justify-center py-8">
        <UIcon name="i-lucide-loader-circle" class="size-6 animate-spin text-muted" />
      </div>
      <div v-else-if="criteriaCatalog.length === 0" class="py-8 text-center text-sm text-muted">
        {{ t('quotationReview.criteriaEmpty') }}
      </div>
      <div v-else class="space-y-3">
        <UCard
          v-for="criterion in criteriaCatalog"
          :key="criterion.id"
          :ui="{ body: 'p-4 sm:p-4' }"
        >
          <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0 flex-1">
              <span class="font-medium">{{ criterion.name || criterion.criterion_name }}</span>
            </div>
            <div class="flex shrink-0 gap-2">
              <UButton
                icon="i-lucide-pencil"
                size="sm"
                variant="outline"
                @click="openCriterionEditForm(criterion)"
              />
              <UButton
                icon="i-lucide-trash-2"
                size="sm"
                color="error"
                variant="outline"
                :loading="criteriaDeletingId === criterion.id"
                @click="confirmDeleteCriterion(criterion)"
              />
            </div>
          </div>
        </UCard>
      </div>
    </template>
  </CommonModal>

  <CommonModal
    v-model:open="criterionFormOpen"
    size="lg"
    :title="criterionFormMode === 'create' ? t('quotationReview.criteriaAdd') : t('quotationReview.criteriaEditTitle')"
  >
    <template #body>
      <div class="space-y-3">
        <UFormField :label="t('quotationReview.criteriaFieldName')" required :error="criterionFormErrors.name">
          <UInput v-model="criterionForm.name" class="w-full" />
        </UFormField>
        <UFormField :label="t('quotationReview.criteriaFieldPrompt')" required :error="criterionFormErrors.prompt">
          <UTextarea v-model="criterionForm.prompt" :rows="5" class="w-full font-mono text-sm" />
        </UFormField>
      </div>
    </template>
    <template v-if="criterionFormCanSave" #footer>
      <UButton
        :label="t('common.save')"
        icon="i-lucide-save"
        color="primary"
        :loading="criteriaSaving"
        @click="saveCriterionForm"
      />
    </template>
  </CommonModal>
</template>

<style scoped>
:deep(.ag-row-selected-soft) {
  background-color: color-mix(in srgb, var(--ui-primary) 8%, transparent);
}
:deep(.ag-row-recommended) {
  background-color: color-mix(in srgb, var(--ui-info) 10%, transparent);
}
:deep(.qrev-wrap-cell-text) {
  white-space: pre-line;
  line-height: 1.4;
  padding-block: 8px;
}
</style>
