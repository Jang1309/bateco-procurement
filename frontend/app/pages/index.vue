<script setup lang="ts">
import { useTranslation } from 'i18next-vue'

definePageMeta({
  layout: 'default',
  middleware: 'auth'
})

const { t } = useTranslation()

useHead(() => ({ title: t('overviewIntro.pageTitle') }))

const systems = computed(() => [
  {
    title: t('overviewIntro.systems.0.title'),
    subtitle: t('overviewIntro.systems.0.subtitle'),
    description:
      t('overviewIntro.systems.0.description'),
    icon: 'i-lucide-shopping-cart',
    to: '/pmsx',
    functions: [
      t('overviewIntro.systems.0.functions.0'),
      t('overviewIntro.systems.0.functions.1'),
      t('overviewIntro.systems.0.functions.2'),
      t('overviewIntro.systems.0.functions.3'),
      t('overviewIntro.systems.0.functions.4'),
      t('overviewIntro.systems.0.functions.5'),
      t('overviewIntro.systems.0.functions.6'),
      t('overviewIntro.systems.0.functions.7')
    ]
  },
  {
    title: t('overviewIntro.systems.1.title'),
    subtitle: t('overviewIntro.systems.1.subtitle'),
    description:
      t('overviewIntro.systems.1.description'),
    icon: 'i-lucide-database',
    to: '/database',
    functions: [
      t('overviewIntro.systems.1.functions.0'),
      t('overviewIntro.systems.1.functions.1'),
      t('overviewIntro.systems.1.functions.2'),
      t('overviewIntro.systems.1.functions.3'),
      t('overviewIntro.systems.1.functions.4'),
      t('overviewIntro.systems.1.functions.5'),
      t('overviewIntro.systems.1.functions.6')
    ]
  },
  {
    title: t('overviewIntro.systems.2.title'),
    subtitle: t('overviewIntro.systems.2.subtitle'),
    description:
      t('overviewIntro.systems.2.description'),
    icon: 'i-lucide-settings',
    to: '/system-setup',
    functions: [
      t('overviewIntro.systems.2.functions.0'),
      t('overviewIntro.systems.2.functions.1'),
      t('overviewIntro.systems.2.functions.2'),
      t('overviewIntro.systems.2.functions.3'),
      t('overviewIntro.systems.2.functions.4'),
      t('overviewIntro.systems.2.functions.5'),
      t('overviewIntro.systems.2.functions.6')
    ]
  }
])

const highlights = computed(() => [
  {
    title: t('overviewIntro.highlights.0.title'),
    description:
      t('overviewIntro.highlights.0.description'),
    icon: 'i-lucide-layout-dashboard'
  },
  {
    title: t('overviewIntro.highlights.1.title'),
    description:
      t('overviewIntro.highlights.1.description'),
    icon: 'i-lucide-sliders-horizontal'
  },
  {
    title: t('overviewIntro.highlights.2.title'),
    description:
      t('overviewIntro.highlights.2.description'),
    icon: 'i-lucide-badge-check'
  }
])

const implementation = computed(() => [
  {
    title: t('overviewIntro.implementation.0.title'),
    detail: t('overviewIntro.implementation.0.detail'),
    icon: 'i-lucide-shopping-cart'
  },
  {
    title: t('overviewIntro.implementation.1.title'),
    detail: t('overviewIntro.implementation.1.detail'),
    icon: 'i-lucide-globe'
  },
  {
    title: t('overviewIntro.implementation.2.title'),
    detail: t('overviewIntro.implementation.2.detail'),
    icon: 'i-lucide-refresh-cw'
  }
])

const overviewStats = computed(() => [
  {
    value: '03',
    label: t('overviewIntro.overviewStats.0.label')
  },
  {
    value: '01',
    label: t('overviewIntro.overviewStats.1.label')
  },
  {
    value: '03',
    label: t('overviewIntro.overviewStats.2.label')
  },
  {
    value: t('overviewIntro.overviewStats.3.value'),
    label: t('overviewIntro.overviewStats.3.label')
  }
])

const quickLinks = computed(() => [
  {
    title: t('overviewIntro.quickLinks.0.title'),
    to: '/pmsx',
    icon: 'i-lucide-shopping-cart'
  },
  {
    title: t('overviewIntro.quickLinks.1.title'),
    to: '/database',
    icon: 'i-lucide-database'
  },
  {
    title: t('overviewIntro.quickLinks.2.title'),
    to: '/system-setup',
    icon: 'i-lucide-settings'
  }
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
            Bateco Suppliers PROCUREMENT PLATFORM
          </UBadge>

          <h1 class="text-2xl font-semibold tracking-tight text-highlighted sm:text-3xl">
            {{ t('overviewIntro.heroTitle') }}
          </h1>

          <p class="mt-4 text-sm leading-6 text-muted sm:text-base">
            {{ t('overviewIntro.heroDescription') }}
          </p>

          <div class="mt-6 flex flex-wrap gap-3">
            <UButton
              to="/pmsx"
              color="primary"
              variant="solid"
              icon="i-lucide-arrow-right"
            >
              {{ t('overviewIntro.openPmsx') }}
            </UButton>
            <UButton
              to="/database"
              color="neutral"
              variant="outline"
              icon="i-lucide-database"
            >
              {{ t('overviewIntro.viewDatabase') }}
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
          <UIcon name="i-lucide-building-2" class="h-5 w-5 text-primary-500" />
          <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
            {{ t('overviewIntro.scopeHeading') }}
          </h2>
        </div>
      </template>

      <div class="grid gap-4 md:grid-cols-3">
        <div
          v-for="item in implementation"
          :key="item.title"
          class="rounded-lg border border-gray-200 bg-gray-50 p-5 dark:border-gray-800 dark:bg-gray-900"
        >
          <div class="flex items-center gap-3">
            <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-primary-50 text-primary-600 dark:bg-primary-500/10">
              <UIcon :name="item.icon" class="h-5 w-5" />
            </div>
            <div>
              <p class="font-semibold text-gray-900 dark:text-white">
                {{ item.title }}
              </p>
              <p class="text-sm text-gray-500 dark:text-gray-400">
                {{ item.detail }}
              </p>
            </div>
          </div>
        </div>
      </div>
    </UCard>

    <div class="space-y-6">
      <UCard
        v-for="system in systems"
        :key="system.title"
        class="rounded-xl"
      >
        <div class="grid gap-6 lg:grid-cols-[1fr_1.2fr]">
          <div>
            <div class="flex items-center gap-4">
              <div class="flex h-12 w-12 items-center justify-center rounded-lg bg-primary-50 text-primary-600 dark:bg-primary-500/10">
                <UIcon :name="system.icon" class="h-6 w-6" />
              </div>

              <div>
                <h2 class="text-xl font-semibold text-gray-900 dark:text-white">
                  {{ system.title }}
                </h2>
                <p class="text-sm text-gray-500 dark:text-gray-400">
                  {{ system.subtitle }}
                </p>
              </div>
            </div>

            <p class="mt-4 text-sm leading-6 text-gray-600 dark:text-gray-300">
              {{ system.description }}
            </p>

            <div class="mt-5 flex flex-wrap gap-3">
              <UButton
                :to="system.to"
                color="primary"
                variant="soft"
                icon="i-lucide-arrow-right"
              >
                {{ t('overviewIntro.viewDetails') }}
              </UButton>
            </div>
          </div>

          <div class="grid gap-3 sm:grid-cols-2">
            <div
              v-for="func in system.functions"
              :key="func"
              class="rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 dark:border-gray-800 dark:bg-gray-900"
            >
              <div class="flex items-start gap-3">
                <UIcon
                  name="i-lucide-circle-check"
                  class="mt-0.5 h-5 w-5 shrink-0 text-primary-500"
                />
                <p class="text-sm font-medium leading-6 text-gray-800 dark:text-gray-200">
                  {{ func }}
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
          <UIcon name="i-lucide-languages" class="h-5 w-5 text-primary-500" />
          <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
            {{ t('overviewIntro.operationsHeading') }}
          </h2>
        </div>
      </template>

      <div class="grid gap-4 md:grid-cols-3">
        <div class="rounded-lg bg-gray-50 p-4 dark:bg-gray-900">
          <p class="font-semibold text-gray-900 dark:text-white">
            {{ t('overviewIntro.baseUnitTitle') }}
          </p>
          <p class="mt-2 text-sm leading-6 text-gray-600 dark:text-gray-300">
            {{ t('overviewIntro.baseUnitDescription') }}
          </p>
        </div>

        <div class="rounded-lg bg-gray-50 p-4 dark:bg-gray-900">
          <p class="font-semibold text-gray-900 dark:text-white">
            {{ t('overviewIntro.languageTitle') }}
          </p>
          <p class="mt-2 text-sm leading-6 text-gray-600 dark:text-gray-300">
            {{ t('overviewIntro.languageDescription') }}
          </p>
        </div>

        <div class="rounded-lg bg-gray-50 p-4 dark:bg-gray-900">
          <p class="font-semibold text-gray-900 dark:text-white">
            {{ t('overviewIntro.permissionTitle') }}
          </p>
          <p class="mt-2 text-sm leading-6 text-gray-600 dark:text-gray-300">
            {{ t('overviewIntro.permissionDescription') }}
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
              {{ t('overviewIntro.quickNav') }}
            </UBadge>

            <h2 class="text-xl font-bold text-gray-900 dark:text-white sm:text-2xl">
              {{ t('overviewIntro.quickNavTitle') }}
            </h2>

            <p class="mt-3 text-sm leading-6 text-gray-600 dark:text-gray-300">
              {{ t('overviewIntro.quickNavDescription') }}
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
