<script setup lang="ts">
import { useTranslation } from 'i18next-vue'

definePageMeta({
  layout: 'default',
  middleware: 'auth'
})

const { t } = useTranslation()

useHead(() => ({ title: t('pmsxIntro.pageTitle') }))

const highlights = computed(() => [
  {
    title: t('pmsxIntro.highlights.0.title'),
    description:
      t('pmsxIntro.highlights.0.description'),
    icon: 'i-lucide-refresh-cw'
  },
  {
    title: t('pmsxIntro.highlights.1.title'),
    description:
      t('pmsxIntro.highlights.1.description'),
    icon: 'i-lucide-badge-check'
  },
  {
    title: t('pmsxIntro.highlights.2.title'),
    description:
      t('pmsxIntro.highlights.2.description'),
    icon: 'i-lucide-link'
  }
])

const overviewStats = computed(() => [
  {
    value: '10+',
    label: t('pmsxIntro.overviewStats.0.label')
  },
  {
    value: 'Multi-step',
    label: t('pmsxIntro.overviewStats.1.label')
  },
  {
    value: 'Portal',
    label: t('pmsxIntro.overviewStats.2.label')
  },
  {
    value: 'Dashboard',
    label: t('pmsxIntro.overviewStats.3.label')
  }
])

const modules = computed(() => [
  {
    title: t('pmsxIntro.modules.0.title'),
    description:
      t('pmsxIntro.modules.0.description'),
    icon: 'i-lucide-calendar',
    points: [
      t('pmsxIntro.modules.0.points.0'),
      t('pmsxIntro.modules.0.points.1'),
      t('pmsxIntro.modules.0.points.2'),
      t('pmsxIntro.modules.0.points.3')
    ]
  },
  {
    title: t('pmsxIntro.modules.1.title'),
    description:
      t('pmsxIntro.modules.1.description'),
    icon: 'i-lucide-file-text',
    points: [
      t('pmsxIntro.modules.1.points.0'),
      t('pmsxIntro.modules.1.points.1'),
      t('pmsxIntro.modules.1.points.2'),
      t('pmsxIntro.modules.1.points.3')
    ]
  },
  {
    title: t('pmsxIntro.modules.2.title'),
    description:
      t('pmsxIntro.modules.2.description'),
    icon: 'i-lucide-inbox',
    points: [
      t('pmsxIntro.modules.2.points.0'),
      t('pmsxIntro.modules.2.points.1'),
      t('pmsxIntro.modules.2.points.2'),
      t('pmsxIntro.modules.2.points.3')
    ]
  },
  {
    title: t('pmsxIntro.modules.3.title'),
    description:
      t('pmsxIntro.modules.3.description'),
    icon: 'i-lucide-banknote',
    points: [
      t('pmsxIntro.modules.3.points.0'),
      t('pmsxIntro.modules.3.points.1'),
      t('pmsxIntro.modules.3.points.2'),
      t('pmsxIntro.modules.3.points.3')
    ]
  },
  {
    title: t('pmsxIntro.modules.4.title'),
    description:
      t('pmsxIntro.modules.4.description'),
    icon: 'i-lucide-scale',
    points: [
      t('pmsxIntro.modules.4.points.0'),
      t('pmsxIntro.modules.4.points.1'),
      t('pmsxIntro.modules.4.points.2'),
      t('pmsxIntro.modules.4.points.3')
    ]
  },
  {
    title: t('pmsxIntro.modules.5.title'),
    description:
      t('pmsxIntro.modules.5.description'),
    icon: 'i-lucide-shopping-cart',
    points: [
      t('pmsxIntro.modules.5.points.0'),
      t('pmsxIntro.modules.5.points.1'),
      t('pmsxIntro.modules.5.points.2'),
      t('pmsxIntro.modules.5.points.3')
    ]
  },
  {
    title: t('pmsxIntro.modules.6.title'),
    description:
      t('pmsxIntro.modules.6.description'),
    icon: 'i-lucide-truck',
    points: [
      t('pmsxIntro.modules.6.points.0'),
      t('pmsxIntro.modules.6.points.1'),
      t('pmsxIntro.modules.6.points.2'),
      t('pmsxIntro.modules.6.points.3')
    ]
  },
  {
    title: t('pmsxIntro.modules.7.title'),
    description:
      t('pmsxIntro.modules.7.description'),
    icon: 'i-lucide-credit-card',
    points: [
      t('pmsxIntro.modules.7.points.0'),
      t('pmsxIntro.modules.7.points.1'),
      t('pmsxIntro.modules.7.points.2'),
      t('pmsxIntro.modules.7.points.3')
    ]
  },
  {
    title: t('pmsxIntro.modules.8.title'),
    description:
      t('pmsxIntro.modules.8.description'),
    icon: 'i-lucide-triangle-alert',
    points: [
      t('pmsxIntro.modules.8.points.0'),
      t('pmsxIntro.modules.8.points.1'),
      t('pmsxIntro.modules.8.points.2'),
      t('pmsxIntro.modules.8.points.3')
    ]
  },
  {
    title: t('pmsxIntro.modules.9.title'),
    description:
      t('pmsxIntro.modules.9.description'),
    icon: 'i-lucide-clipboard-check',
    points: [
      t('pmsxIntro.modules.9.points.0'),
      t('pmsxIntro.modules.9.points.1'),
      t('pmsxIntro.modules.9.points.2'),
      t('pmsxIntro.modules.9.points.3')
    ]
  }
])

const workflows = computed(() => [
  {
    step: '01',
    title: t('pmsxIntro.workflows.0.title'),
    description:
      t('pmsxIntro.workflows.0.description')
  },
  {
    step: '02',
    title: t('pmsxIntro.workflows.1.title'),
    description:
      t('pmsxIntro.workflows.1.description')
  },
  {
    step: '03',
    title: t('pmsxIntro.workflows.2.title'),
    description:
      t('pmsxIntro.workflows.2.description')
  },
  {
    step: '04',
    title: t('pmsxIntro.workflows.3.title'),
    description:
      t('pmsxIntro.workflows.3.description')
  },
  {
    step: '05',
    title: t('pmsxIntro.workflows.4.title'),
    description:
      t('pmsxIntro.workflows.4.description')
  },
  {
    step: '06',
    title: t('pmsxIntro.workflows.5.title'),
    description:
      t('pmsxIntro.workflows.5.description')
  },
  {
    step: '07',
    title: t('pmsxIntro.workflows.6.title'),
    description:
      t('pmsxIntro.workflows.6.description')
  },
  {
    step: '08',
    title: t('pmsxIntro.workflows.7.title'),
    description:
      t('pmsxIntro.workflows.7.description')
  }
])

const reports = computed(() => [
  {
    title: t('pmsxIntro.reports.0.title'),
    description:
      t('pmsxIntro.reports.0.description'),
    icon: 'i-lucide-bar-chart'
  },
  {
    title: t('pmsxIntro.reports.1.title'),
    description:
      t('pmsxIntro.reports.1.description'),
    icon: 'i-lucide-pie-chart'
  },
  {
    title: t('pmsxIntro.reports.2.title'),
    description:
      t('pmsxIntro.reports.2.description'),
    icon: 'i-lucide-banknote'
  },
  {
    title: t('pmsxIntro.reports.3.title'),
    description:
      t('pmsxIntro.reports.3.description'),
    icon: 'i-lucide-chart-line'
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
      <div
        class="relative overflow-hidden border-b border-default bg-elevated/50 px-6 py-10 sm:px-8 lg:px-10"
      >
        <div class="relative z-10 max-w-4xl">
          <UBadge color="neutral" variant="soft" class="mb-4">
            {{ t('pmsxIntro.badge') }}
          </UBadge>

          <h1 class="text-2xl font-semibold tracking-tight text-highlighted sm:text-3xl">
            {{ t('pmsxIntro.heroTitle') }}
          </h1>

          <p class="mt-4 text-sm leading-6 text-muted sm:text-base">
            {{ t('pmsxIntro.heroDescription') }}
          </p>

          <div class="mt-6 flex flex-wrap gap-3">
            <UButton
              to="/"
              color="primary"
              variant="solid"
              icon="i-lucide-house"
            >
              {{ t('pmsxIntro.backHome') }}
            </UButton>
            <UButton
              to="/database"
              color="neutral"
              variant="outline"
              icon="i-lucide-database"
            >
              {{ t('pmsxIntro.viewDatabase') }}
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
        v-for="module in modules"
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
                  {{ t('pmsxIntro.moduleSubtitle') }}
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
            {{ t('pmsxIntro.workflowHeading') }}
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
          <UIcon name="i-lucide-bar-chart" class="h-5 w-5 text-primary-500" />
          <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
            {{ t('pmsxIntro.reportsHeading') }}
          </h2>
        </div>
      </template>

      <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
        <div
          v-for="item in reports"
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
  </div>
</template>
