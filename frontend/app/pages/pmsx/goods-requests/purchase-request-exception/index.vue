<script setup lang="ts">
import '../request-inquiry/request-inquiry.page.css'
import { useRequestInquiryPage } from '../request-inquiry/useRequestInquiryPage'

definePageMeta({ middleware: 'auth' })

const {
  t,
  colLabel,
  formatDate,
  planCardUi,
  listLoading,
  activeBizDocId,
  viewDetail,
  viewDetailLoading,
  viewDetailError,
  detailItemsLoading,
  detailLastError,
  gridActions,
  gridCreate,
  listColumnDefs,
  getListRowId,
  onListFilterChanged,
  detailGridActions,
  detailGridColumnDefs,
  itemQuotesOpen,
  itemQuotesInfo,
  loadItemQuotes,
  onDetailCellClicked,
  quickView,
  getDetailRowId,
  onDetailGridReady,
  onDetailFilterChanged,
  refreshDetailGrid,
  planHeaderRows,
  PLAN_HEADER_FLAG_KEYS,
  planDocSubtitle,
  planStatusLabel,
  planHeaderFieldIcon,
  planHeaderInfoAccent,
  formatHeaderFieldValue,
  isHeaderFlagYes,
  loadViewDetail,
  createSaving,
  createLookupsLoading,
  createFieldErrors,
  createForm,
  createLines,
  departmentOptions,
  employeeOptions,
  docStatusOptions,
  customerSelectItems,
  customerSearchTerm,
  customerSelectLoading,
  onCustomerSelectOpen,
  bindCustomerSelectMount,
  linePickerOpen,
  linePickerSearch,
  linePickerLoading,
  linePickerGroups,
  linePickerTitle,
  openLinePicker,
  onLinePickerUpdateOpen,
  applyLinePickerSelection,
  addCreateLine,
  removeCreateLine,
  clearCreateLineItem,
  clearCreateLineProduct,
  submitCreate,
  overlayStackModalUi
} = useRequestInquiryPage('nl')
</script>

<template>
  <div class="bp-page">
    <CommonAgGrid
      v-bind="quickView.grid"
      :pagination="true"
      :filters="true"
      :sortable="true"
      :actions="gridActions"
      :create="gridCreate"
      :checkbox="false"
      :refresh="true"
      :loading="listLoading"
      :column-defs="listColumnDefs"
      :get-row-id="getListRowId"
      tree-data="status"
      @filter-changed="onListFilterChanged"
    >
      <template #form-modal-create-header>
        {{ t('requestInquiry.createTitle') }}
      </template>

      <template #form-modal-create>
        <div class="bp-modal-body">
          <UCard class="bp-plan-card" :ui="planCardUi">
            <template #header>
              <div class="bp-plan-card__title-group items-center">
                <div class="bp-plan-card__icon">
                  <UIcon name="i-lucide-file-plus-2" class="size-5" />
                </div>
                <p class="bp-plan-card__title">
                  {{ t('requestInquiry.cardPlanInfo') }}
                </p>
              </div>
            </template>

            <div class="bp-plan-card__body">
              <div
                v-if="createLookupsLoading"
                class="bp-info-grid"
              >
                <USkeleton v-for="i in 8" :key="`create-header-skeleton-${i}`" class="h-16 w-full rounded-lg" />
              </div>

              <div v-else class="bp-create-form">
                <div class="bp-form-grid">
                  <UFormField :label="t('requestInquiry.docNo')" :error="createFieldErrors.doc_no">
                    <UInput
                      v-model="createForm.doc_no"
                      class="w-full font-mono"
                      :placeholder="t('requestInquiry.placeholderDocNo')"
                    />
                  </UFormField>

                  <UFormField :label="t('requestInquiry.docDate')" :error="createFieldErrors.doc_date">
                    <UInputDate v-model="createForm.doc_date" class="w-full" />
                  </UFormField>

                  <UFormField :label="t('common.status')" :error="createFieldErrors.doc_status">
                    <USelect
                      v-model="createForm.doc_status"
                      :items="docStatusOptions"
                      value-key="id"
                      label-key="name"
                      class="w-full"
                      :placeholder="t('requestInquiry.placeholderDocStatus')"
                    />
                  </UFormField>

                  <UFormField :label="colLabel('request_creator')">
                    <USelect
                      v-model="createForm.employee_id"
                      :items="employeeOptions"
                      value-key="id"
                      label-key="name"
                      class="w-full"
                      :placeholder="t('requestInquiry.placeholderEmployee')"
                    />
                  </UFormField>

                  <UFormField
                    :label="colLabel('customer_name')"
                    required
                    :error="createFieldErrors.customer_id"
                    class="sm:col-span-2"
                  >
                    <div
                      :ref="bindCustomerSelectMount"
                      class="w-full"
                    >
                      <USelectMenu
                        v-model="createForm.customer_id"
                        v-model:search-term="customerSearchTerm"
                        :items="customerSelectItems"
                        value-key="value"
                        label-key="label"
                        :loading="customerSelectLoading"
                        ignore-filter
                        class="w-full"
                        icon="i-lucide-building-2"
                        :placeholder="t('requestInquiry.customerPickerTitle')"
                        @update:open="onCustomerSelectOpen"
                      />
                    </div>
                  </UFormField>

                  <UFormField
                    :label="colLabel('division_name')"
                    required
                    :error="createFieldErrors.dept_id"
                  >
                    <USelect
                      v-model="createForm.dept_id"
                      :items="departmentOptions"
                      value-key="id"
                      label-key="name"
                      class="w-full"
                      :placeholder="t('requestInquiry.placeholderDept')"
                    />
                  </UFormField>

                  <UFormField
                    :label="colLabel('purchase_officer')"
                    required
                    :error="createFieldErrors.pur_employee_id"
                  >
                    <USelect
                      v-model="createForm.pur_employee_id"
                      :items="employeeOptions"
                      value-key="id"
                      label-key="name"
                      class="w-full"
                      :placeholder="t('requestInquiry.placeholderPurEmployee')"
                    />
                  </UFormField>

                  <!-- Không bọc UFormField: nó gán chung một id cho mọi input con, làm label của cả 3 checkbox trỏ vào ô đầu -->
                  <fieldset class="sm:col-span-2 lg:col-span-4">
                    <legend class="bp-create-flags__legend">
                      {{ t('requestInquiry.requestType') }}
                    </legend>
                    <div class="bp-create-flags">
                      <UCheckbox v-model="createForm.pur_hh" :label="colLabel('pur_hh')" />
                      <UCheckbox v-model="createForm.pur_tt" :label="colLabel('pur_tt')" />
                      <UCheckbox v-model="createForm.pur_nl" :label="colLabel('pur_nl')" />
                    </div>
                  </fieldset>
                </div>

                <div class="bp-form-grid">
                  <UFormField :label="colLabel('description')" class="sm:col-span-2 lg:col-span-4">
                    <UTextarea
                      v-model="createForm.description"
                      :rows="2"
                      autoresize
                      class="w-full"
                      :placeholder="t('requestInquiry.placeholderDescription')"
                    />
                  </UFormField>

                  <UFormField :label="colLabel('address')" class="sm:col-span-2">
                    <UTextarea
                      v-model="createForm.address"
                      :rows="2"
                      autoresize
                      class="w-full"
                      :placeholder="t('requestInquiry.placeholderAddress')"
                    />
                  </UFormField>

                  <UFormField :label="colLabel('port_of_loading')" class="sm:col-span-2">
                    <UTextarea
                      v-model="createForm.port_of_loading"
                      :rows="2"
                      autoresize
                      class="w-full"
                      :placeholder="t('requestInquiry.placeholderPortOfLoading')"
                    />
                  </UFormField>
                </div>
              </div>
            </div>
          </UCard>

          <div class="bp-detail-panel">
            <div class="bp-create-lines-toolbar">
              <p class="bp-create-lines-title">
                {{ t('requestInquiry.createLinesTitle') }}
              </p>
              <UButton
                :label="t('requestInquiry.addLine')"
                icon="i-lucide-plus"
                color="neutral"
                variant="soft"
                @click="addCreateLine"
              />
            </div>

            <UAlert
              v-if="createFieldErrors.items"
              color="error"
              icon="i-lucide-circle-alert"
              :title="createFieldErrors.items"
            />

            <div class="bp-create-lines">
              <div
                v-for="(line, index) in createLines"
                :key="line.key"
                class="bp-create-line"
              >
                <div class="bp-create-line__head">
                  <span class="bp-create-line__index">#{{ index + 1 }}</span>
                  <UButton
                    icon="i-lucide-trash-2"
                    color="error"
                    variant="ghost"
                    size="sm"
                    :disabled="createLines.length <= 1"
                    @click="removeCreateLine(line.key)"
                  />
                </div>

                <div class="bp-form-grid">
                  <UFormField :label="colLabel('item_code')" required class="sm:col-span-2">
                    <div class="flex gap-2">
                      <UInput
                        :model-value="line.item_label"
                        class="w-full"
                        readonly
                        :placeholder="t('requestInquiry.placeholderItem')"
                        @click="openLinePicker('item', line.key)"
                      />
                      <UButton
                        icon="i-lucide-search"
                        color="neutral"
                        variant="outline"
                        @click="openLinePicker('item', line.key)"
                      />
                      <UButton
                        v-if="line.item_id"
                        icon="i-lucide-x"
                        color="neutral"
                        variant="ghost"
                        @click="clearCreateLineItem(line.key)"
                      />
                    </div>
                  </UFormField>

                  <UFormField :label="colLabel('project_name')" class="sm:col-span-2">
                    <div class="flex gap-2">
                      <UInput
                        :model-value="line.product_label"
                        class="w-full"
                        readonly
                        :placeholder="t('requestInquiry.placeholderProject')"
                        @click="openLinePicker('product', line.key)"
                      />
                      <UButton
                        icon="i-lucide-search"
                        color="neutral"
                        variant="outline"
                        @click="openLinePicker('product', line.key)"
                      />
                      <UButton
                        v-if="line.product_id"
                        icon="i-lucide-x"
                        color="neutral"
                        variant="ghost"
                        @click="clearCreateLineProduct(line.key)"
                      />
                    </div>
                  </UFormField>

                  <UFormField :label="colLabel('unit')">
                    <UInput v-model="line.unit" class="w-full" />
                  </UFormField>

                  <UFormField :label="colLabel('quantity9')" required>
                    <UInput
                      v-model.number="line.quantity9"
                      type="number"
                      min="0"
                      step="any"
                      class="w-full"
                    />
                  </UFormField>

                  <UFormField :label="colLabel('current_quantity')">
                    <UInput
                      v-model.number="line.current_quantity"
                      type="number"
                      step="any"
                      class="w-full"
                    />
                  </UFormField>

                  <UFormField :label="colLabel('estimated_quotation_date')">
                    <UInputDate v-model="line.estimated_quotation_date" class="w-full" />
                  </UFormField>

                  <UFormField :label="colLabel('estimated_time_delivery')">
                    <UInputDate v-model="line.estimated_time_delivery" class="w-full" />
                  </UFormField>

                  <UFormField :label="colLabel('specifications')" class="sm:col-span-2 lg:col-span-3">
                    <UInput v-model="line.specifications" class="w-full" />
                  </UFormField>

                  <UFormField :label="colLabel('remark')" class="sm:col-span-2 lg:col-span-4">
                    <UInput v-model="line.remark" class="w-full" />
                  </UFormField>
                </div>
              </div>
            </div>
          </div>
        </div>

        <CommonModal
          v-model:open="linePickerOpen"
          size="2xl"
          :title="linePickerTitle"
          :show-close="true"
          :dismissible="false"
          :ui="{ ...overlayStackModalUi, body: 'flex min-h-0 flex-1 flex-col overflow-hidden p-4 sm:p-6' }"
          @update:open="onLinePickerUpdateOpen"
        >
          <template #body>
            <div class="supplier-picker-shell">
              <CommonCommandPalette
                model-value=""
                :groups="linePickerGroups"
                :placeholder="t('requestInquiry.pickerSearchPlaceholder')"
                :loading="linePickerLoading"
                :search-term="linePickerSearch"
                @update:search-term="(st) => { linePickerSearch = st }"
                @update:model-value="(v) => applyLinePickerSelection(v)"
              />
            </div>
          </template>
        </CommonModal>
      </template>

      <template #form-modal-create-footer="{ close }">
        <div class="flex w-full justify-end gap-2">
          <UButton
            :label="t('common.cancel')"
            color="neutral"
            variant="outline"
            :disabled="createSaving"
            @click="close()"
          />
          <UButton
            :label="t('common.save')"
            icon="i-lucide-save"
            :loading="createSaving"
            @click="submitCreate(close)"
          />
        </div>
      </template>

      <template #form-modal-edit-header>
        {{ t('requestInquiry.viewTitle') }}
      </template>

      <template #form-modal-edit>
        <div v-if="viewDetailLoading" class="bp-modal-body">
          <UCard class="bp-plan-card" :ui="planCardUi">
            <template #header>
              <div class="bp-plan-card__title-group">
                <USkeleton class="size-10 rounded-lg" />
                <div class="space-y-2">
                  <USkeleton class="h-5 w-64" />
                  <USkeleton class="h-4 w-40" />
                </div>
              </div>
            </template>
            <div class="bp-plan-skeleton__body">
              <div class="bp-section">
                <div class="bp-info-grid">
                  <USkeleton v-for="i in 5" :key="`bp-info-skeleton-${i}`" class="h-16 w-full rounded-lg" />
                </div>
                <USkeleton class="h-16 w-full rounded-lg" />
              </div>
            </div>
          </UCard>

          <UCard class="bp-skeleton-grid">
            <template #header>
              <USkeleton class="h-5 w-48" />
            </template>
            <div class="bp-skeleton-grid__body">
              <USkeleton class="h-10 w-full" />
              <USkeleton class="h-10 w-full" />
              <USkeleton class="h-10 w-full" />
            </div>
          </UCard>
        </div>

        <UAlert
          v-else-if="viewDetailError"
          color="error"
          icon="i-lucide-circle-alert"
          :title="t('common.loadErrorTitle')"
          :description="viewDetailError"
          :actions="[{
            label: t('common.retry'),
            onClick: () => {
              if (activeBizDocId) void loadViewDetail(activeBizDocId)
            }
          }]"
        />

        <div v-else-if="viewDetail" class="bp-modal-body">
          <UCard class="bp-plan-card" :ui="planCardUi">
            <template #header>
              <div class="bp-plan-card__header-row">
                <div class="bp-plan-card__title-group">
                  <div class="bp-plan-card__icon">
                    <UIcon name="i-lucide-file-spreadsheet" class="size-5" />
                  </div>
                  <div class="min-w-0">
                    <p class="bp-plan-card__title">
                      {{ t('requestInquiry.cardPlanInfo') }}
                    </p>
                    <p v-if="planDocSubtitle" class="bp-plan-card__subtitle">
                      {{ planDocSubtitle }}
                    </p>
                  </div>
                </div>
                <UBadge
                  v-if="planStatusLabel"
                  color="primary"
                  variant="subtle"
                  class="bp-plan-card__status"
                >
                  {{ planStatusLabel }}
                </UBadge>
              </div>
            </template>

            <div class="bp-plan-card__body">
              <section class="bp-section">
                <div
                  v-for="(row, rowIndex) in planHeaderRows"
                  :key="`bp-header-row-${rowIndex}`"
                  :class="row.className"
                >
                  <div
                    v-for="field in row.fields"
                    :key="field.key"
                    class="bp-dl-item"
                    :class="field.className"
                  >
                    <p class="bp-info-field__label">
                      {{ field.format === 'flags' ? t('requestInquiry.requestType') : colLabel(field.labelKey ?? field.key) }}
                    </p>
                    <div
                      v-if="field.format === 'flags'"
                      class="bp-dl-item__flags"
                    >
                      <UBadge
                        v-for="flagKey in PLAN_HEADER_FLAG_KEYS"
                        :key="flagKey"
                        :color="isHeaderFlagYes(flagKey) ? 'primary' : 'neutral'"
                        :variant="isHeaderFlagYes(flagKey) ? 'subtle' : 'outline'"
                        :icon="isHeaderFlagYes(flagKey) ? 'i-lucide-check' : 'i-lucide-minus'"
                        :class="{ 'bp-dl-item__flag--off': !isHeaderFlagYes(flagKey) }"
                      >
                        {{ colLabel(flagKey) }}
                      </UBadge>
                    </div>
                    <p
                      v-else
                      class="bp-info-field__value"
                      :class="{
                        'bp-info-field__value--mono': field.mono,
                        'bp-info-field__value--emphasis': field.emphasis
                      }"
                    >
                      {{ formatHeaderFieldValue(field.key, field.format) }}
                    </p>
                  </div>
                </div>
              </section>
            </div>
          </UCard>

          <div class="bp-detail-panel">
            <UAlert
              v-if="detailLastError"
              color="error"
              icon="i-lucide-circle-alert"
              :title="t('common.loadErrorTitle')"
              :description="detailLastError"
              :actions="[{ label: t('common.retry'), onClick: () => refreshDetailGrid() }]"
            />

            <CommonAgGrid
              :pagination="true"
              :filters="true"
              :sortable="true"
              :actions="detailGridActions"
              :checkbox="false"
              :loading="detailItemsLoading"
              :column-defs="detailGridColumnDefs"
              :get-row-id="getDetailRowId"
              @grid-ready="onDetailGridReady"
              @filter-changed="onDetailFilterChanged"
            />
          </div>
        </div>
      </template>
    </CommonAgGrid>

    <QuotationQuickView
      v-if="quickView.row"
      :view="quickView"
      :code="String(quickView.row.doc_no ?? '')"
      :subtitle="[quickView.row.customer_name, quickView.row.employee_name].filter(Boolean).join(' · ')"
      :column-defs="detailGridColumnDefs"
      @cell-clicked="onDetailCellClicked"
    />

    <QuotationItemSupplierQuotesModal
      v-model:open="itemQuotesOpen"
      :item-code="itemQuotesInfo.code"
      :item-name="itemQuotesInfo.name"
      :meta="itemQuotesInfo.meta"
      :load="loadItemQuotes"
    />
  </div>
</template>
