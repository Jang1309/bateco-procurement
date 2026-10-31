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
  detailColumnDefs,
  getDetailRowId,
  onDetailGridReady,
  onDetailFilterChanged,
  refreshDetailGrid,
  planHeaderRows,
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
              <div class="bp-plan-card__header-row">
                <div class="bp-plan-card__title-group">
                  <div class="bp-plan-card__icon">
                    <UIcon name="i-lucide-file-plus-2" class="size-5" />
                  </div>
                  <div class="bp-create-header-meta min-w-0">
                    <p class="bp-plan-card__title">
                      {{ t('requestInquiry.cardPlanInfo') }}
                    </p>
                    <div class="bp-create-header-meta__doc">
                      <UFormField
                        :error="createFieldErrors.doc_no"
                        class="bp-create-header-meta__field"
                      >
                        <UInput
                          v-model="createForm.doc_no"
                          class="w-full font-mono"
                          size="sm"
                          :placeholder="t('requestInquiry.placeholderDocNo')"
                        />
                      </UFormField>
                      <span class="bp-create-header-meta__sep" aria-hidden="true">·</span>
                      <UFormField
                        :error="createFieldErrors.doc_date"
                        class="bp-create-header-meta__field bp-create-header-meta__field--date"
                      >
                        <UInputDate
                          v-model="createForm.doc_date"
                          class="w-full"
                          size="sm"
                        />
                      </UFormField>
                    </div>
                  </div>
                </div>
                <UFormField
                  :error="createFieldErrors.doc_status"
                  class="bp-create-header-meta__status"
                >
                  <USelect
                    v-model="createForm.doc_status"
                    :items="docStatusOptions"
                    value-key="id"
                    label-key="name"
                    class="w-full min-w-44"
                    size="sm"
                    :placeholder="t('requestInquiry.placeholderDocStatus')"
                  />
                </UFormField>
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
                <div class="bp-info-grid">
                  <div
                    class="bp-info-field bp-info-field--editable"
                    :class="planHeaderInfoAccent('address').card"
                  >
                    <div
                      class="bp-info-field__icon-box"
                      :class="planHeaderInfoAccent('address').iconBox"
                    >
                      <UIcon
                        :name="planHeaderFieldIcon('address')"
                        class="bp-info-field__icon"
                        :class="planHeaderInfoAccent('address').icon"
                      />
                    </div>
                    <div class="bp-info-field__content">
                      <UFormField :label="colLabel('address')" class="w-full space-y-1">
                        <UTextarea
                          v-model="createForm.address"
                          class="w-full"
                          :placeholder="t('requestInquiry.placeholderAddress')"
                        />
                      </UFormField>
                    </div>
                  </div>

                  <div
                    class="bp-info-field bp-info-field--editable"
                    :class="planHeaderInfoAccent('port_of_loading').card"
                  >
                    <div
                      class="bp-info-field__icon-box"
                      :class="planHeaderInfoAccent('port_of_loading').iconBox"
                    >
                      <UIcon
                        :name="planHeaderFieldIcon('port_of_loading')"
                        class="bp-info-field__icon"
                        :class="planHeaderInfoAccent('port_of_loading').icon"
                      />
                    </div>
                    <div class="bp-info-field__content">
                      <UFormField :label="colLabel('port_of_loading')" class="w-full space-y-1">
                        <UTextarea
                          v-model="createForm.port_of_loading"
                          class="w-full"
                          :placeholder="t('requestInquiry.placeholderPortOfLoading')"
                        />
                      </UFormField>
                    </div>
                  </div>
                </div>

                <div class="bp-info-grid">
                  <div
                    class="bp-info-field bp-info-field--editable"
                    :class="planHeaderInfoAccent('description').card"
                  >
                    <div
                      class="bp-info-field__icon-box"
                      :class="planHeaderInfoAccent('description').iconBox"
                    >
                      <UIcon
                        :name="planHeaderFieldIcon('description')"
                        class="bp-info-field__icon"
                        :class="planHeaderInfoAccent('description').icon"
                      />
                    </div>
                    <div class="bp-info-field__content">
                      <UFormField :label="colLabel('description')" class="w-full space-y-1">
                        <UTextarea
                          v-model="createForm.description"
                          class="w-full"
                          :placeholder="t('requestInquiry.placeholderDescription')"
                        />
                      </UFormField>
                    </div>
                  </div>

                  <div class="bp-create-flags self-stretch">
                    <div
                      class="bp-info-field bp-info-field--flag"
                      :class="planHeaderInfoAccent('pur_hh').card"
                    >
                      <div
                        class="bp-info-field__icon-box"
                        :class="planHeaderInfoAccent('pur_hh').iconBox"
                      >
                        <UIcon
                          :name="planHeaderFieldIcon('pur_hh')"
                          class="bp-info-field__icon"
                          :class="planHeaderInfoAccent('pur_hh').icon"
                        />
                      </div>
                      <div class="bp-info-field__content">
                        <UCheckbox v-model="createForm.pur_hh" :label="colLabel('pur_hh')" />
                      </div>
                    </div>

                    <div
                      class="bp-info-field bp-info-field--flag"
                      :class="planHeaderInfoAccent('pur_tt').card"
                    >
                      <div
                        class="bp-info-field__icon-box"
                        :class="planHeaderInfoAccent('pur_tt').iconBox"
                      >
                        <UIcon
                          :name="planHeaderFieldIcon('pur_tt')"
                          class="bp-info-field__icon"
                          :class="planHeaderInfoAccent('pur_tt').icon"
                        />
                      </div>
                      <div class="bp-info-field__content">
                        <UCheckbox v-model="createForm.pur_tt" :label="colLabel('pur_tt')" />
                      </div>
                    </div>

                    <div
                      class="bp-info-field bp-info-field--flag"
                      :class="planHeaderInfoAccent('pur_nl').card"
                    >
                      <div
                        class="bp-info-field__icon-box"
                        :class="planHeaderInfoAccent('pur_nl').iconBox"
                      >
                        <UIcon
                          :name="planHeaderFieldIcon('pur_nl')"
                          class="bp-info-field__icon"
                          :class="planHeaderInfoAccent('pur_nl').icon"
                        />
                      </div>
                      <div class="bp-info-field__content">
                        <UCheckbox v-model="createForm.pur_nl" :label="colLabel('pur_nl')" />
                      </div>
                    </div>
                  </div>
                </div>

                <div class="bp-info-grid">
                  <div
                    class="bp-info-field bp-info-field--editable"
                    :class="planHeaderInfoAccent('customer_name').card"
                  >
                    <div
                      class="bp-info-field__icon-box"
                      :class="planHeaderInfoAccent('customer_name').iconBox"
                    >
                      <UIcon
                        :name="planHeaderFieldIcon('customer_name')"
                        class="bp-info-field__icon"
                        :class="planHeaderInfoAccent('customer_name').icon"
                      />
                    </div>
                    <div class="bp-info-field__content">
                      <UFormField
                        :label="colLabel('customer_name')"
                        required
                        :error="createFieldErrors.customer_id"
                        class="w-full space-y-1"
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
                    </div>
                  </div>

                  <div
                    class="bp-info-field bp-info-field--editable"
                    :class="planHeaderInfoAccent('purchase_officer_name').card"
                  >
                    <div
                      class="bp-info-field__icon-box"
                      :class="planHeaderInfoAccent('purchase_officer_name').iconBox"
                    >
                      <UIcon
                        :name="planHeaderFieldIcon('purchase_officer_name')"
                        class="bp-info-field__icon"
                        :class="planHeaderInfoAccent('purchase_officer_name').icon"
                      />
                    </div>
                    <div class="bp-info-field__content">
                      <UFormField
                        :label="colLabel('purchase_officer')"
                        required
                        :error="createFieldErrors.pur_employee_id"
                        class="w-full space-y-1"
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
                    </div>
                  </div>
                </div>

                <div class="bp-info-grid">
                  <div
                    class="bp-info-field bp-info-field--editable"
                    :class="planHeaderInfoAccent('employee_name').card"
                  >
                    <div
                      class="bp-info-field__icon-box"
                      :class="planHeaderInfoAccent('employee_name').iconBox"
                    >
                      <UIcon
                        :name="planHeaderFieldIcon('employee_name')"
                        class="bp-info-field__icon"
                        :class="planHeaderInfoAccent('employee_name').icon"
                      />
                    </div>
                    <div class="bp-info-field__content">
                      <UFormField :label="colLabel('request_creator')" class="w-full space-y-1">
                        <USelect
                          v-model="createForm.employee_id"
                          :items="employeeOptions"
                          value-key="id"
                          label-key="name"
                          class="w-full"
                          :placeholder="t('requestInquiry.placeholderEmployee')"
                        />
                      </UFormField>
                    </div>
                  </div>

                  <div
                    class="bp-info-field bp-info-field--editable"
                    :class="planHeaderInfoAccent('dept_name').card"
                  >
                    <div
                      class="bp-info-field__icon-box"
                      :class="planHeaderInfoAccent('dept_name').iconBox"
                    >
                      <UIcon
                        :name="planHeaderFieldIcon('dept_name')"
                        class="bp-info-field__icon"
                        :class="planHeaderInfoAccent('dept_name').icon"
                      />
                    </div>
                    <div class="bp-info-field__content">
                      <UFormField
                        :label="colLabel('division_name')"
                        required
                        :error="createFieldErrors.dept_id"
                        class="w-full space-y-1"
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
                    </div>
                  </div>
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

                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                  <UFormField :label="colLabel('item_code')" required class="sm:col-span-2 lg:col-span-1">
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

                  <UFormField :label="colLabel('project_name')">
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

                  <UFormField :label="colLabel('remark')" class="sm:col-span-2 lg:col-span-3">
                    <UInput v-model="line.remark" class="w-full" />
                  </UFormField>
                </div>
              </div>
            </div>
          </div>
        </div>

        <CommonModal
          v-model:open="linePickerOpen"
          size="md"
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
                    class="bp-info-field"
                    :class="[
                      planHeaderInfoAccent(field.key).card,
                      field.wide ? 'bp-info-field--wide' : ''
                    ]"
                  >
                    <div
                      class="bp-info-field__icon-box"
                      :class="planHeaderInfoAccent(field.key).iconBox"
                    >
                      <UIcon
                        :name="planHeaderFieldIcon(field.key)"
                        class="bp-info-field__icon"
                        :class="planHeaderInfoAccent(field.key).icon"
                      />
                    </div>
                    <div class="bp-info-field__content">
                      <p class="bp-info-field__label">
                        {{ colLabel(field.labelKey ?? field.key) }}
                      </p>
                      <p
                        v-if="field.format === 'flag'"
                        class="bp-info-field__value"
                      >
                        <UIcon
                          :name="isHeaderFlagYes(field.key) ? 'i-lucide-check' : 'i-lucide-x'"
                          class="bp-info-field__flag-icon"
                          :class="isHeaderFlagYes(field.key) ? 'bp-info-field__value--flag-yes' : 'bp-info-field__value--flag-no'"
                        />
                      </p>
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
              :column-defs="detailColumnDefs"
              :get-row-id="getDetailRowId"
              @grid-ready="onDetailGridReady"
              @filter-changed="onDetailFilterChanged"
            />
          </div>
        </div>
      </template>
    </CommonAgGrid>
  </div>
</template>
