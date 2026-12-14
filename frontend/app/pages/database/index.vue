<script setup lang="ts">
import { useTranslation } from 'i18next-vue'

definePageMeta({
  layout: 'default',
  middleware: 'auth'
})

const { t } = useTranslation()

useHead(() => ({ title: t('databaseIntro.pageTitle') }))

const highlights = computed(() => [
  {
    title: t('databaseIntro.highlights.0.title'),
    description:
      t('databaseIntro.highlights.0.description'),
    icon: 'i-lucide-database'
  },
  {
    title: t('databaseIntro.highlights.1.title'),
    description:
      t('databaseIntro.highlights.1.description'),
    icon: 'i-lucide-sliders-horizontal'
  },
  {
    title: t('databaseIntro.highlights.2.title'),
    description:
      t('databaseIntro.highlights.2.description'),
    icon: 'i-lucide-link'
  }
])

const overviewStats = computed(() => [
  {
    value: '20',
    label: t('databaseIntro.overviewStats.0.label')
  },
  {
    value: 'Maker',
    label: t('databaseIntro.overviewStats.1.label')
  },
  {
    value: 'Supplier',
    label: t('databaseIntro.overviewStats.2.label')
  },
  {
    value: 'Item',
    label: t('databaseIntro.overviewStats.3.label')
  }
])

const sharedCatalogs = computed(() => [
  t('databaseIntro.sharedCatalogs.0'),
  t('databaseIntro.sharedCatalogs.1'),
  t('databaseIntro.sharedCatalogs.2'),
  t('databaseIntro.sharedCatalogs.3'),
  t('databaseIntro.sharedCatalogs.4'),
  t('databaseIntro.sharedCatalogs.5'),
  t('databaseIntro.sharedCatalogs.6'),
  t('databaseIntro.sharedCatalogs.7'),
  t('databaseIntro.sharedCatalogs.8'),
  t('databaseIntro.sharedCatalogs.9'),
  t('databaseIntro.sharedCatalogs.10'),
  t('databaseIntro.sharedCatalogs.11'),
  t('databaseIntro.sharedCatalogs.12'),
  t('databaseIntro.sharedCatalogs.13'),
  t('databaseIntro.sharedCatalogs.14'),
  t('databaseIntro.sharedCatalogs.15'),
  t('databaseIntro.sharedCatalogs.16'),
  t('databaseIntro.sharedCatalogs.17'),
  t('databaseIntro.sharedCatalogs.18')
])

const makerFeatures = computed(() => [
  t('databaseIntro.makerFeatures.0'),
  t('databaseIntro.makerFeatures.1'),
  t('databaseIntro.makerFeatures.2'),
  t('databaseIntro.makerFeatures.3')
])

const supplierSections = computed(() => [
  {
    title: t('databaseIntro.supplierSections.0.title'),
    points: [
      t('databaseIntro.supplierSections.0.points.0'),
      t('databaseIntro.supplierSections.0.points.1'),
      t('databaseIntro.supplierSections.0.points.2'),
      t('databaseIntro.supplierSections.0.points.3')
    ]
  },
  {
    title: t('databaseIntro.supplierSections.1.title'),
    points: [
      t('databaseIntro.supplierSections.1.points.0'),
      t('databaseIntro.supplierSections.1.points.1'),
      t('databaseIntro.supplierSections.1.points.2'),
      t('databaseIntro.supplierSections.1.points.3'),
      t('databaseIntro.supplierSections.1.points.4')
    ]
  },
  {
    title: t('databaseIntro.supplierSections.2.title'),
    points: [
      t('databaseIntro.supplierSections.2.points.0'),
      t('databaseIntro.supplierSections.2.points.1'),
      t('databaseIntro.supplierSections.2.points.2'),
      t('databaseIntro.supplierSections.2.points.3')
    ]
  },
  {
    title: t('databaseIntro.supplierSections.3.title'),
    points: [
      t('databaseIntro.supplierSections.3.points.0'),
      t('databaseIntro.supplierSections.3.points.1'),
      t('databaseIntro.supplierSections.3.points.2'),
      t('databaseIntro.supplierSections.3.points.3')
    ]
  }
])

const productSections = computed(() => [
  {
    title: t('databaseIntro.productSections.0.title'),
    description:
      t('databaseIntro.productSections.0.description'),
    icon: 'i-lucide-layout-grid'
  },
  {
    title: t('databaseIntro.productSections.1.title'),
    description:
      t('databaseIntro.productSections.1.description'),
    icon: 'i-lucide-info'
  },
  {
    title: t('databaseIntro.productSections.2.title'),
    description:
      t('databaseIntro.productSections.2.description'),
    icon: 'i-lucide-package'
  },
  {
    title: t('databaseIntro.productSections.3.title'),
    description:
      t('databaseIntro.productSections.3.description'),
    icon: 'i-lucide-image'
  },
  {
    title: t('databaseIntro.productSections.4.title'),
    description:
      t('databaseIntro.productSections.4.description'),
    icon: 'i-lucide-tag'
  },
  {
    title: t('databaseIntro.productSections.5.title'),
    description:
      t('databaseIntro.productSections.5.description'),
    icon: 'i-lucide-clock'
  }
])

const productFields = computed(() => [
  t('databaseIntro.productFields.0'),
  t('databaseIntro.productFields.1'),
  t('databaseIntro.productFields.2'),
  t('databaseIntro.productFields.3'),
  t('databaseIntro.productFields.4'),
  t('databaseIntro.productFields.5'),
  t('databaseIntro.productFields.6'),
  t('databaseIntro.productFields.7'),
  t('databaseIntro.productFields.8'),
  t('databaseIntro.productFields.9'),
  t('databaseIntro.productFields.10'),
  t('databaseIntro.productFields.11'),
  t('databaseIntro.productFields.12')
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
      <div class="relative overflow-hidden border-b border-default bg-elevated/50 px-6 py-10 sm:px-8 lg:px-10">
        <div class="relative z-10 max-w-4xl">
          <UBadge color="neutral" variant="soft" class="mb-4">
            {{ t('databaseIntro.badge') }}
          </UBadge>

          <h1 class="text-2xl font-semibold tracking-tight text-highlighted sm:text-3xl">
            {{ t('databaseIntro.heroTitle') }}
          </h1>

          <p class="mt-4 text-sm leading-6 text-muted sm:text-base">
            {{ t('databaseIntro.heroDescription') }}
          </p>

          <div class="mt-6 flex flex-wrap gap-3">
            <UButton
              to="/"
              color="primary"
              variant="solid"
              icon="i-lucide-house"
            >
              {{ t('databaseIntro.backHome') }}
            </UButton>
            <UButton
              to="/pmsx"
              color="neutral"
              variant="outline"
              icon="i-lucide-shopping-cart"
            >
              {{ t('databaseIntro.viewPmsx') }}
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

    <UCard class="rounded-xl">
      <template #header>
        <div class="flex items-center gap-3">
          <UIcon name="i-lucide-list" class="h-5 w-5 text-primary-500" />
          <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
            {{ t('databaseIntro.catalogsHeading') }}
          </h2>
        </div>
      </template>

      <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <div
          v-for="item in sharedCatalogs"
          :key="item"
          class="rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 dark:border-gray-800 dark:bg-gray-900"
        >
          <div class="flex items-start gap-3">
            <UIcon name="i-lucide-circle-check" class="mt-0.5 h-5 w-5 shrink-0 text-primary-500" />
            <p class="text-sm font-medium leading-6 text-gray-800 dark:text-gray-200">
              {{ item }}
            </p>
          </div>
        </div>
      </div>
    </UCard>

    <UCard class="rounded-xl">
      <template #header>
        <div class="flex items-center gap-3">
          <UIcon name="i-lucide-hammer" class="h-5 w-5 text-primary-500" />
          <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
            {{ t('databaseIntro.makerHeading') }}
          </h2>
        </div>
      </template>

      <div class="grid gap-4 md:grid-cols-2">
        <div
          v-for="item in makerFeatures"
          :key="item"
          class="rounded-lg bg-gray-50 p-5 dark:bg-gray-900"
        >
          <div class="flex items-start gap-3">
            <UIcon name="i-lucide-circle-check" class="mt-0.5 h-5 w-5 shrink-0 text-primary-500" />
            <p class="text-sm leading-6 text-gray-700 dark:text-gray-300">
              {{ item }}
            </p>
          </div>
        </div>
      </div>
    </UCard>

    <UCard class="rounded-xl">
      <template #header>
        <div class="flex items-center gap-3">
          <UIcon name="i-lucide-store" class="h-5 w-5 text-primary-500" />
          <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
            {{ t('databaseIntro.supplierHeading') }}
          </h2>
        </div>
      </template>

      <div class="grid gap-4 md:grid-cols-2">
        <div
          v-for="section in supplierSections"
          :key="section.title"
          class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-gray-900"
        >
          <h3 class="text-base font-semibold text-gray-900 dark:text-white">
            {{ section.title }}
          </h3>

          <div class="mt-4 space-y-3">
            <div
              v-for="point in section.points"
              :key="point"
              class="flex items-start gap-3"
            >
              <UIcon name="i-lucide-circle-check" class="mt-0.5 h-5 w-5 shrink-0 text-primary-500" />
              <p class="text-sm leading-6 text-gray-600 dark:text-gray-300">
                {{ point }}
              </p>
            </div>
          </div>
        </div>
      </div>
    </UCard>

    <UCard class="rounded-xl">
      <template #header>
        <div class="flex items-center gap-3">
          <UIcon name="i-lucide-box" class="h-5 w-5 text-primary-500" />
          <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
            {{ t('databaseIntro.productHeading') }}
          </h2>
        </div>
      </template>

      <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        <div
          v-for="item in productSections"
          :key="item.title"
          class="rounded-xl border border-gray-200 bg-gray-50 p-5 dark:border-gray-800 dark:bg-gray-900"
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

      <div class="mt-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <div
          v-for="field in productFields"
          :key="field"
          class="rounded-lg border border-gray-200 bg-white px-4 py-3 dark:border-gray-800 dark:bg-gray-950"
        >
          <div class="flex items-start gap-3">
            <UIcon name="i-lucide-tag" class="mt-0.5 h-5 w-5 shrink-0 text-primary-500" />
            <p class="text-sm font-medium leading-6 text-gray-800 dark:text-gray-200">
              {{ field }}
            </p>
          </div>
        </div>
      </div>
    </UCard>
  </div>
</template>
