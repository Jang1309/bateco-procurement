<script setup lang="ts">
import type { SupplierListUser } from '~/composables/useSystemUsers'
import './supplier-profile.page.css'
import { useSupplierProfilePage } from './useSupplierProfilePage'

definePageMeta({ layout: 'supplier', middleware: 'auth' })

const {
  t,
  spCardUi,
  supplierProfileSections,
  supplierFieldIcon,
  supplierFieldAccent,
  supplierCompanyActionLabel,
  supplierCompanyActionIcon,
  supplierFieldFormError,
  supplierFieldDisplayValue,
  supplierBirthDateForInput,
  bankSelectItems,
  bankSearchTerm,
  bindBankSelectMount,
  banksLoading,
  onBankSelectOpen,
  supplierLoading,
  supplierError,
  supplierData,
  supplierEditing,
  supplierUpdating,
  supplierForm,
  canEditSupplierCompany,
  onSupplierCompanyActionClick,
  employeeLoadError,
  employeeListLoading,
  employeeColumnDefs,
  employeeGridActions,
  employeeGridCreate,
  employeeModalOpen,
  employeeFormModalTitle,
  employeeFormKey,
  employeeForm,
  employeeUserFormRef,
  employeeEditingId,
  employeeDetailLoading,
  employeeFormReadOnly,
  displayFieldText,
  employeeViewLanguageLabel,
  employeeViewStatusLabel,
  employeeViewDirectManagerLabel,
  employeeViewIndirectManagerLabel,
  employeeProfileImageDisplay,
  employeeProfileImagePending,
  employeeFieldErrors,
  employeeLanguageItems,
  employeeStatusItems,
  employeeSaving,
  submitEmployeeForm,
} = useSupplierProfilePage()
</script>

<template>
  <div class="sp-page">
    <UCard
      v-if="supplierLoading"
      class="qr-rfq-card shrink-0"
      :ui="spCardUi"
    >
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
          <div v-for="i in 6" :key="`sp-skeleton-${i}`" class="space-y-2">
            <USkeleton class="h-16 w-full rounded-lg" />
          </div>
        </div>
      </div>
    </UCard>

    <UAlert
      v-else-if="supplierError"
      color="error"
      icon="i-lucide-circle-alert"
      :title="t('common.loadErrorTitle')"
      :description="supplierError"
    />

    <template v-else-if="supplierData">
      <UCard class="qr-rfq-card shrink-0" :ui="spCardUi">
        <template #header>
          <div class="qr-rfq-card__header-row">
            <div class="qr-rfq-card__title-group">
              <div class="qr-rfq-card__icon">
                <UIcon name="i-lucide-building-2" class="size-5" />
              </div>
              <div class="min-w-0">
                <p class="qr-rfq-card__title">
                  {{ t('nav.supplierInfo') }}
                </p>
                <p class="qr-rfq-card__subtitle">
                  {{ t('pmsxSupplier.companyCardSubtitle') }}
                </p>
              </div>
            </div>
            <UButton
              v-if="canEditSupplierCompany"
              :label="supplierCompanyActionLabel"
              :icon="supplierCompanyActionIcon"
              :loading="supplierUpdating"
              color="primary"
              variant="soft"
              class="qr-rfq-card__status shrink-0"
              @click="onSupplierCompanyActionClick"
            />
          </div>
        </template>

        <div class="qr-rfq-card__body sp-profile-sections">
          <section
            v-for="section in supplierProfileSections"
            :key="section.key"
            class="qr-section"
          >
            <div class="qr-section__heading">
              <span class="qr-section__accent qr-section__accent--general" />
              <p class="qr-section__title">
                {{ section.title }}
              </p>
            </div>
            <div
              v-for="(row, rowIndex) in section.rows"
              :key="`${section.key}-row-${rowIndex}`"
              class="qr-info-grid"
              :class="`qr-info-grid--${row.columns}`"
            >
              <div
                v-for="field in row.fields"
                :key="field.key"
                class="qr-info-field"
                :class="[
                  supplierFieldAccent(field.key).card,
                  field.span === 2 ? 'qr-info-field--span-2' : '',
                  supplierEditing ? 'qr-info-field--editable' : ''
                ]"
              >
                <div
                  class="qr-info-field__icon-box"
                  :class="supplierFieldAccent(field.key).iconBox"
                >
                  <UIcon
                    :name="supplierFieldIcon(field.key)"
                    class="qr-info-field__icon"
                    :class="supplierFieldAccent(field.key).icon"
                  />
                </div>
                <div class="qr-info-field__content">
                  <template v-if="supplierEditing">
                    <UFormField
                      :label="field.label"
                      :error="supplierFieldFormError(field.key)"
                      :required="field.key === 'code' || field.key === 'name'"
                      class="w-full space-y-1"
                    >
                      <UInputDate
                        v-if="field.inputType === 'date'"
                        v-model="supplierBirthDateForInput"
                        icon="i-lucide-calendar"
                        class="w-full"
                      />
                      <div
                        v-else-if="field.inputType === 'bank'"
                        :ref="bindBankSelectMount"
                        class="w-full"
                      >
                        <USelectMenu
                          v-model="supplierForm.bank_id"
                          v-model:search-term="bankSearchTerm"
                          :items="bankSelectItems"
                          value-key="value"
                          label-key="label"
                          :loading="banksLoading"
                          ignore-filter
                          class="w-full"
                          icon="i-lucide-landmark"
                          :placeholder="t('pmsxSupplier.bankSearchPlaceholder')"
                          @update:open="onBankSelectOpen"
                        />
                      </div>
                      <UTextarea
                        v-else-if="field.multiline"
                        v-model="supplierForm[field.key]"
                        class="w-full"
                      />
                      <UInput
                        v-else
                        v-model="supplierForm[field.key]"
                        class="w-full"
                        :type="field.email ? 'email' : 'text'"
                        :maxlength="field.email ? 255 : undefined"
                        :required="field.key === 'code' || field.key === 'name'"
                      />
                    </UFormField>
                  </template>
                  <template v-else>
                    <p class="qr-info-field__label">
                      {{ field.label }}
                    </p>
                    <p
                      class="qr-info-field__value"
                      :class="field.multiline ? 'whitespace-pre-wrap' : 'break-all'"
                    >
                      {{ supplierFieldDisplayValue(field.key) }}
                    </p>
                  </template>
                </div>
              </div>
            </div>
          </section>
        </div>
      </UCard>

      <UCard class="qr-rfq-card sp-employees-card shrink-0" :ui="spCardUi">
        <template #header>
          <div class="qr-rfq-card__header-row">
            <div class="qr-rfq-card__title-group">
              <div class="qr-rfq-card__icon">
                <UIcon name="i-lucide-users" class="size-5" />
              </div>
              <div class="min-w-0">
                <p class="qr-rfq-card__title">
                  {{ t('pmsxSupplier.employeeTitle') }}
                </p>
                <p class="qr-rfq-card__subtitle">
                  {{ t('pmsxSupplier.employeeCardSubtitle') }}
                </p>
              </div>
            </div>
          </div>
        </template>

        <div class="qr-rfq-card__body sp-employees-card__grid">
          <UAlert
            v-if="employeeLoadError"
            color="error"
            icon="i-lucide-circle-alert"
            :title="t('common.loadErrorTitle')"
            :description="employeeLoadError"
          />
          <CommonAgGrid
            :pagination="true"
            :filters="true"
            :sortable="true"
            :actions="employeeGridActions"
            :checkbox="false"
            :refresh="true"
            :create="employeeGridCreate"
            :loading="employeeListLoading"
            :column-defs="employeeColumnDefs"
            :get-row-id="(p: { data?: SupplierListUser }) => (p.data?.id != null ? String(p.data.id) : '')"
          />
        </div>
      </UCard>

      <CommonModal
        v-model:open="employeeModalOpen"
        size="2xl"
        :title="employeeFormModalTitle"
      >
        <template #body>
          <UForm
            :key="employeeFormKey"
            ref="employeeUserFormRef"
            :state="employeeForm"
            class="w-full"
          >
            <div v-if="employeeEditingId != null && employeeDetailLoading" class="space-y-4 py-2">
              <USkeleton class="h-10 w-full" />
              <USkeleton class="h-10 w-full" />
              <USkeleton class="h-10 w-3/4" />
            </div>
            <div v-else-if="employeeFormReadOnly" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
              <UFormField :label="t('common.language')">
                <p class="px-0 py-2 text-sm">
                  {{ employeeViewLanguageLabel }}
                </p>
              </UFormField>
              <UFormField :label="t('common.directManager')">
                <p class="px-0 py-2 text-sm break-all">
                  {{ employeeViewDirectManagerLabel }}
                </p>
              </UFormField>
              <UFormField :label="t('systemSetup.internalBravoIndirectManager')">
                <p class="px-0 py-2 text-sm break-all">
                  {{ employeeViewIndirectManagerLabel }}
                </p>
              </UFormField>
              <UFormField :label="t('common.fullName')">
                <p class="px-0 py-2 text-sm break-all">
                  {{ displayFieldText(employeeForm.name) }}
                </p>
              </UFormField>
              <UFormField :label="t('common.email')">
                <p class="px-0 py-2 text-sm break-all">
                  {{ displayFieldText(employeeForm.email) }}
                </p>
              </UFormField>
              <UFormField :label="t('common.phone')">
                <p class="px-0 py-2 text-sm break-all">
                  {{ displayFieldText(employeeForm.tel) }}
                </p>
              </UFormField>
              <UFormField :label="t('common.status')">
                <p class="px-0 py-2 text-sm">
                  {{ employeeViewStatusLabel }}
                </p>
              </UFormField>
              <div v-if="employeeProfileImageDisplay" class="sm:col-span-2 lg:col-span-3">
                <p class="mb-2 text-sm text-dimmed">
                  {{ t('profileImage.avatarAlt') }}
                </p>
                <img :src="employeeProfileImageDisplay" alt="" class="max-h-40 rounded-md border object-contain">
              </div>
            </div>
            <div v-else class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
              <UFormField
                name="username"
                :label="t('common.username')"
                :error="employeeFieldErrors.username"
                required
              >
                <UInput
                  v-model="employeeForm.username"
                  autocomplete="off"
                  class="w-full"
                  :maxlength="100"
                />
              </UFormField>
              <UFormField
                name="password"
                :label="t('common.password')"
                :error="employeeFieldErrors.password"
                :required="employeeEditingId == null"
              >
                <UInput
                  v-model="employeeForm.password"
                  type="password"
                  :placeholder="employeeEditingId != null ? t('systemSetup.passwordHint') : ''"
                  :autocomplete="employeeEditingId == null ? 'new-password' : 'off'"
                  class="w-full"
                />
              </UFormField>
              <UFormField name="language" :label="t('common.language')" :error="employeeFieldErrors.language">
                <USelect
                  v-model="employeeForm.language"
                  :items="employeeLanguageItems"
                  value-key="value"
                  label-key="label"
                  class="w-full"
                />
              </UFormField>
              <UFormField name="name" :label="t('common.fullName')" :error="employeeFieldErrors.name" required>
                <UInput v-model="employeeForm.name" class="w-full" />
              </UFormField>
              <UFormField
                name="email"
                :label="t('common.email')"
                :error="employeeFieldErrors.email"
                required
              >
                <UInput
                  v-model="employeeForm.email"
                  type="email"
                  autocomplete="off"
                  class="w-full"
                  :maxlength="255"
                />
              </UFormField>
              <UFormField
                name="tel"
                :label="t('common.phone')"
                :error="employeeFieldErrors.tel"
              >
                <UInput v-model="employeeForm.tel" class="w-full" maxlength="50" />
              </UFormField>
              <UFormField name="status" :label="t('common.status')" :error="employeeFieldErrors.status">
                <USelect
                  v-model="employeeForm.status"
                  :items="employeeStatusItems"
                  value-key="value"
                  label-key="label"
                  class="w-full"
                />
              </UFormField>
              <FileImageField
                name="image"
                v-model="employeeProfileImagePending"
                :preview-src="employeeProfileImageDisplay"
                :error="employeeFieldErrors.image"
                @clear-error="employeeFieldErrors.image = ''"
              />
            </div>
          </UForm>
        </template>

        <template v-if="canEditSupplierCompany" #footer>
          <UButton
            :loading="employeeSaving"
            :disabled="employeeSaving || employeeDetailLoading"
            icon="i-lucide-save"
            @click="submitEmployeeForm"
          >
            {{ t('common.save') }}
          </UButton>
        </template>
      </CommonModal>
    </template>
  </div>
</template>
