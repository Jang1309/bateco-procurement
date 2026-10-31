<script setup lang="ts">
import { computed } from 'vue'
import { useTranslation } from 'i18next-vue'

definePageMeta({
  layout: 'default',
  middleware: 'auth'
})

const { t } = useTranslation()
const auth = useAuth()

useHead(() => ({
  title: t('systemIntro.pageTitle')
}))

const highlights = computed(() => [
  {
    title: t('systemIntro.highlights.multiLayer.title'),
    description: t('systemIntro.highlights.multiLayer.description'),
    icon: 'i-lucide-badge-check'
  },
  {
    title: t('systemIntro.highlights.workflow.title'),
    description: t('systemIntro.highlights.workflow.description'),
    icon: 'i-lucide-badge-check'
  },
  {
    title: t('systemIntro.highlights.multilang.title'),
    description: t('systemIntro.highlights.multilang.description'),
    icon: 'i-lucide-languages'
  }
])

const overviewStats = computed(() => [
  {
    value: '02',
    label: t('systemIntro.stats.accessLayers')
  },
  {
    value: '01',
    label: t('systemIntro.stats.baseUnit')
  },
  {
    value: '03',
    label: t('systemIntro.stats.languages')
  },
  {
    value: t('systemIntro.stats.functionBasedValue'),
    label: t('systemIntro.stats.functionBased')
  }
])

const canManageAccessControl = computed(() => auth.hasModule('ACCESS_CONTROL'))

const permissionScopes = computed(() => [
  {
    title: t('systemIntro.permissionScopes.data.title'),
    description: t('systemIntro.permissionScopes.data.description')
  },
  {
    title: t('systemIntro.permissionScopes.document.title'),
    description: t('systemIntro.permissionScopes.document.description')
  },
  {
    title: t('systemIntro.permissionScopes.masterData.title'),
    description: t('systemIntro.permissionScopes.masterData.description')
  },
  {
    title: t('systemIntro.permissionScopes.report.title'),
    description: t('systemIntro.permissionScopes.report.description')
  }
])

const systemModules = computed(() => [
  {
    title: t('systemIntro.systemModules.baseUnit.title'),
    description: t('systemIntro.systemModules.baseUnit.description'),
    icon: 'i-lucide-briefcase'
  },
  {
    title: t('common.language'),
    description: t('systemIntro.systemModules.language.description'),
    icon: 'i-lucide-languages'
  },
  {
    title: t('systemIntro.systemModules.terms.title'),
    description: t('systemIntro.systemModules.terms.description'),
    icon: 'i-lucide-book-open'
  },
  {
    title: t('systemIntro.systemModules.symbols.title'),
    description: t('systemIntro.systemModules.symbols.description'),
    icon: 'i-lucide-map'
  }
])

const approvalFlows = computed(() => [
  {
    title: t('systemIntro.approvalFlows.pr.title'),
    description: t('systemIntro.approvalFlows.pr.description')
  },
  {
    title: t('systemIntro.approvalFlows.plan.title'),
    description: t('systemIntro.approvalFlows.plan.description')
  },
  {
    title: t('systemIntro.approvalFlows.quotation.title'),
    description: t('systemIntro.approvalFlows.quotation.description')
  },
  {
    title: t('systemIntro.approvalFlows.po.title'),
    description: t('systemIntro.approvalFlows.po.description')
  },
  {
    title: t('systemIntro.approvalFlows.vendorReview.title'),
    description: t('systemIntro.approvalFlows.vendorReview.description')
  }
])

const integrations = computed(() => [
  {
    title: t('systemIntro.integrations.portal.title'),
    description: t('systemIntro.integrations.portal.description')
  },
  {
    title: t('systemIntro.integrations.sap.title'),
    description: t('systemIntro.integrations.sap.description')
  },
  {
    title: t('systemIntro.integrations.email.title'),
    description: t('systemIntro.integrations.email.description')
  }
])
</script>

<template>
  <div class="space-y-6">
    <UCard
      :ui="{
        body: 'p-0 sm:p-0'
      }"
      class="overflow-hidden"
    >
      <div class="relative overflow-hidden bg-gradient-to-r from-primary-600 via-primary-500 to-indigo-500 px-6 py-10 sm:px-8 lg:px-10">
        <div class="relative z-10 max-w-4xl">
          <UBadge color="neutral" variant="soft" class="mb-4">
            {{ t('systemIntro.badge') }}
          </UBadge>

          <h1 class="text-2xl font-bold text-white sm:text-3xl lg:text-4xl">
            {{ t('systemIntro.heroTitle') }}
          </h1>

          <p class="mt-4 text-sm leading-6 text-white/90 sm:text-base">
            {{ t('systemIntro.heroDescription') }}
          </p>

          <div class="mt-6 flex flex-wrap gap-3">
            <UButton
              to="/"
              color="neutral"
              variant="solid"
              icon="i-lucide-house"
            >
              {{ t('systemIntro.goOverview') }}
            </UButton>
            <UButton
              to="/pmsx"
              color="neutral"
              variant="outline"
              icon="i-lucide-shopping-cart"
            >
              {{ t('systemIntro.goPmsx') }}
            </UButton>
            <UButton
              v-if="canManageAccessControl"
              to="/system-setup/access-control"
              color="neutral"
              variant="outline"
              icon="i-lucide-shield"
            >
              {{ t('accessControl.pageTitle') }}
            </UButton>
          </div>
        </div>

        <div class="pointer-events-none absolute -right-8 -top-8 h-40 w-40 rounded-full bg-white/10 blur-3xl" />
        <div class="pointer-events-none absolute bottom-0 left-20 h-28 w-28 rounded-full bg-white/10 blur-2xl" />
      </div>
    </UCard>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
      <UCard
        v-for="item in overviewStats"
        :key="item.label"
        class="rounded-3xl h-full"
      >
        <div class="flex h-full flex-col justify-between space-y-2">
          <p class="text-lg font-bold text-primary-600 dark:text-primary-400">
            {{ item.value }}
          </p>
          <p class="text-sm leading-6 text-gray-600 dark:text-gray-300">
            {{ item.label }}
          </p>
        </div>
      </UCard>
    </div>

    <div class="grid gap-4 md:grid-cols-3">
      <UCard
        v-for="item in highlights"
        :key="item.title"
        class="rounded-3xl"
      >
        <div class="flex items-start gap-4">
          <div class="flex h-11 w-11 items-center justify-center rounded-2xl bg-primary-50 text-primary-600 dark:bg-primary-500/10">
            <UIcon :name="item.icon" class="h-6 w-6" />
          </div>
          <div>
            <h2 class="text-base font-semibold text-gray-900 dark:text-white">
              {{ item.title }}
            </h2>
            <p class="mt-2 text-sm leading-6 text-gray-600 dark:text-gray-300">
              {{ item.description }}
            </p>
          </div>
        </div>
      </UCard>
    </div>

    <UCard class="rounded-3xl">
      <template #header>
        <div class="flex items-center gap-3">
          <UIcon name="i-lucide-lock" class="h-5 w-5 text-primary-500" />
          <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
            {{ t('systemIntro.sections.permissionScopes') }}
          </h2>
        </div>
      </template>

      <div class="grid gap-4 md:grid-cols-2">
        <div
          v-for="item in permissionScopes"
          :key="item.title"
          class="rounded-2xl bg-gray-50 p-5 dark:bg-gray-900"
        >
          <h3 class="text-base font-semibold text-gray-900 dark:text-white">
            {{ item.title }}
          </h3>
          <p class="mt-2 text-sm leading-6 text-gray-600 dark:text-gray-300">
            {{ item.description }}
          </p>
        </div>
      </div>
    </UCard>

    <UCard class="rounded-3xl">
      <template #header>
        <div class="flex items-center gap-3">
          <UIcon name="i-lucide-settings" class="h-5 w-5 text-primary-500" />
          <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
            {{ t('systemIntro.sections.systemModules') }}
          </h2>
        </div>
      </template>

      <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
        <div
          v-for="item in systemModules"
          :key="item.title"
          class="rounded-3xl border border-gray-200 bg-gray-50 p-5 dark:border-gray-800 dark:bg-gray-900"
        >
          <div class="flex h-11 w-11 items-center justify-center rounded-2xl bg-primary-50 text-primary-600 dark:bg-primary-500/10">
            <UIcon :name="item.icon" class="h-6 w-6" />
          </div>

          <h3 class="mt-4 text-base font-semibold text-gray-900 dark:text-white">
            {{ item.title }}
          </h3>
          <p class="mt-2 text-sm leading-6 text-gray-600 dark:text-gray-300">
            {{ item.description }}
          </p>
        </div>
      </div>
    </UCard>

    <UCard class="rounded-3xl">
      <template #header>
        <div class="flex items-center gap-3">
          <UIcon name="i-lucide-refresh-cw" class="h-5 w-5 text-primary-500" />
          <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
            {{ t('systemIntro.sections.approvalFlows') }}
          </h2>
        </div>
      </template>

      <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-5">
        <div
          v-for="item in approvalFlows"
          :key="item.title"
          class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-gray-900"
        >
          <h3 class="text-base font-semibold text-gray-900 dark:text-white">
            {{ item.title }}
          </h3>
          <p class="mt-2 text-sm leading-6 text-gray-600 dark:text-gray-300">
            {{ item.description }}
          </p>
        </div>
      </div>
    </UCard>

    <UCard class="rounded-3xl">
      <template #header>
        <div class="flex items-center gap-3">
          <UIcon name="i-lucide-link" class="h-5 w-5 text-primary-500" />
          <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
            {{ t('systemIntro.sections.integrations') }}
          </h2>
        </div>
      </template>

      <div class="grid gap-4 md:grid-cols-3">
        <div
          v-for="item in integrations"
          :key="item.title"
          class="rounded-2xl bg-gray-50 p-5 dark:bg-gray-900"
        >
          <h3 class="text-base font-semibold text-gray-900 dark:text-white">
            {{ item.title }}
          </h3>
          <p class="mt-2 text-sm leading-6 text-gray-600 dark:text-gray-300">
            {{ item.description }}
          </p>
        </div>
      </div>
    </UCard>
  </div>
</template>
