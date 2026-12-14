<script setup lang="ts">
import { useTranslation } from 'i18next-vue'

definePageMeta({
  layout: 'supplier',
  middleware: 'auth'
})

const { t } = useTranslation()

useHead(() => ({ title: t('supplierIntro.pageTitle') }))

function introCard(key: string) {
  return {
    title: t(`supplierIntro.${key}.title`),
    description: t(`supplierIntro.${key}.description`)
  }
}

const highlights = computed(() =>
  ['i-lucide-globe', 'i-lucide-eye', 'i-lucide-refresh-cw']
    .map((icon, i) => ({ icon, ...introCard(`highlights.${i}`) }))
)

const overviewStats = computed(() =>
  ['Portal', 'RFQ', 'PO', 'Delivery']
    .map((value, i) => ({ value, label: t(`supplierIntro.stats.${i}`) }))
)

const supplierModules = computed(() =>
  ['i-lucide-file-text', 'i-lucide-circle-minus', 'i-lucide-file-pen', 'i-lucide-shopping-cart', 'i-lucide-truck', 'i-lucide-users-round']
    .map((icon, i) => ({
      icon,
      ...introCard(`modules.${i}`),
      points: [0, 1, 2, 3].map(p => t(`supplierIntro.modules.${i}.points.${p}`))
    }))
)

const workflows = computed(() =>
  Array.from({ length: 8 }, (_, i) => ({ step: `0${i + 1}`, ...introCard(`workflows.${i}`) }))
)

const rules = computed(() =>
  ['i-lucide-timer', 'i-lucide-lock', 'i-lucide-shield-check', 'i-lucide-history']
    .map((icon, i) => ({ icon, ...introCard(`rules.${i}`) }))
)

const quickLinks = computed(() => [
  { title: t('supplierIntro.openPmsx'), to: '/pmsx', icon: 'i-lucide-shopping-cart' },
  { title: t('supplierIntro.viewDatabase'), to: '/database', icon: 'i-lucide-database' },
  { title: t('supplierIntro.backHome'), to: '/', icon: 'i-lucide-house' }
])
</script>

<template>
  <div class="space-y-6">
    <UCard
      :ui="({
        body: { base: 'p-0 sm:p-0' },
        rounded: 'rounded-xl',
        ring: 'ring-1 ring-gray-200 dark:ring-gray-800',
        divide: 'divide-y divide-gray-200 dark:divide-gray-800'
      } as any)"
      class="overflow-hidden"
    >
      <div
        class="relative overflow-hidden border-b border-default bg-elevated/50 px-6 py-10 sm:px-8 lg:px-10"
      >
        <div class="relative z-10 max-w-4xl">
          <UBadge color="neutral" variant="soft" class="mb-4">
            PORTAL SUPPLIER
          </UBadge>

          <h1 class="text-2xl font-semibold tracking-tight text-highlighted sm:text-3xl">
            {{ t('supplierIntro.heroTitle') }}
          </h1>

          <p class="mt-4 text-sm leading-6 text-muted sm:text-base">
            {{ t('supplierIntro.heroDescription') }}
          </p>

          <div class="mt-6 flex flex-wrap gap-3">
            <UButton
              to="/"
              color="primary"
              variant="solid"
              icon="i-lucide-house"
            >
              {{ t('supplierIntro.backHome') }}
            </UButton>
            <UButton
              to="/pmsx"
              color="neutral"
              variant="outline"
              icon="i-lucide-shopping-cart"
            >
              {{ t('supplierIntro.viewPmsx') }}
            </UButton>
          </div>
        </div>
      </div>
    </UCard>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
      <UCard
        v-for="item in overviewStats"
        :key="item.label"
        class="rounded-xl h-full"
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
        class="rounded-xl"
      >
        <div class="flex items-start gap-4">
          <div class="flex h-11 w-11 items-center justify-center rounded-lg bg-primary-50 text-primary-600 dark:bg-primary-500/10">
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

    <div class="space-y-6">
      <UCard
        v-for="module in supplierModules"
        :key="module.title"
        class="rounded-xl"
      >
        <div class="grid gap-6 lg:grid-cols-[1fr_1.1fr]">
          <div>
            <div class="flex items-center gap-4">
              <div class="flex h-12 w-12 items-center justify-center rounded-lg bg-primary-50 text-primary-600 dark:bg-primary-500/10">
                <UIcon :name="module.icon" class="h-6 w-6" />
              </div>
              <div>
                <h2 class="text-xl font-semibold text-gray-900 dark:text-white">
                  {{ module.title }}
                </h2>
                <p class="mt-1 text-sm leading-6 text-gray-500 dark:text-gray-400">
                  {{ t('supplierIntro.moduleSubtitle') }}
                </p>
              </div>
            </div>

            <p class="mt-4 text-sm leading-6 text-gray-600 dark:text-gray-300">
              {{ module.description }}
            </p>
          </div>

          <div class="grid gap-3 sm:grid-cols-2">
            <div
              v-for="point in module.points"
              :key="point"
              class="rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 dark:border-gray-800 dark:bg-gray-900"
            >
              <div class="flex items-start gap-3">
                <UIcon name="i-lucide-circle-check" class="mt-0.5 h-5 w-5 shrink-0 text-primary-500" />
                <p class="text-sm font-medium leading-6 text-gray-800 dark:text-gray-200">
                  {{ point }}
                </p>
              </div>
            </div>
          </div>
        </div>
      </UCard>
    </div>

    <UCard class="rounded-xl">
      <template #header>
        <div class="flex items-center gap-3">
          <UIcon name="i-lucide-arrow-left-right" class="h-5 w-5 text-primary-500" />
          <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
            {{ t('supplierIntro.workflowHeading') }}
          </h2>
        </div>
      </template>

      <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
        <div
          v-for="item in workflows"
          :key="item.step"
          class="rounded-xl border border-gray-200 bg-gray-50 p-5 dark:border-gray-800 dark:bg-gray-900"
        >
          <div class="flex items-center gap-3">
            <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-primary-600 text-sm font-bold text-white">
              {{ item.step }}
            </div>
            <h3 class="text-base font-semibold text-gray-900 dark:text-white">
              {{ item.title }}
            </h3>
          </div>

          <p class="mt-4 text-sm leading-6 text-gray-600 dark:text-gray-300">
            {{ item.description }}
          </p>
        </div>
      </div>
    </UCard>

    <UCard class="rounded-xl">
      <template #header>
        <div class="flex items-center gap-3">
          <UIcon name="i-lucide-scale" class="h-5 w-5 text-primary-500" />
          <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
            {{ t('supplierIntro.rulesHeading') }}
          </h2>
        </div>
      </template>

      <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
        <div
          v-for="item in rules"
          :key="item.title"
          class="rounded-lg bg-gray-50 p-5 dark:bg-gray-900"
        >
          <div class="flex h-11 w-11 items-center justify-center rounded-lg bg-primary-50 text-primary-600 dark:bg-primary-500/10">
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

    <UCard
      :ui="({
        rounded: 'rounded-xl',
        ring: 'ring-1 ring-primary-200 dark:ring-primary-900'
      } as any)"
      class="overflow-hidden"
    >
      <div class="bg-primary-50 px-6 py-8 dark:bg-primary-500/10 sm:px-8">
        <div class="flex flex-col gap-6 lg:flex-row lg:items-center lg:justify-between">
          <div class="max-w-3xl">
            <UBadge color="primary" variant="soft" class="mb-3">
              {{ t('supplierIntro.quickNav') }}
            </UBadge>

            <h2 class="text-xl font-bold text-gray-900 dark:text-white sm:text-2xl">
              {{ t('supplierIntro.quickNavTitle') }}
            </h2>

            <p class="mt-3 text-sm leading-6 text-gray-600 dark:text-gray-300">
              {{ t('supplierIntro.quickNavDescription') }}
            </p>
          </div>

          <div class="flex flex-wrap gap-3">
            <UButton
              v-for="item in quickLinks"
              :key="item.title"
              :to="item.to"
              color="primary"
              variant="solid"
              :icon="item.icon"
            >
              {{ item.title }}
            </UButton>
          </div>
        </div>
      </div>
    </UCard>
  </div>
</template>
