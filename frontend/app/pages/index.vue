<script setup lang="ts">
definePageMeta({
  layout: 'default',
  middleware: 'auth'
})

useHead({
  title: 'Tổng quan hệ thống Bateco Suppliers'
})

const systems = [
  {
    title: 'PMSX',
    subtitle: 'Phân hệ quản lý mua hàng',
    description:
      'Quản lý xuyên suốt nghiệp vụ mua sắm từ yêu cầu hỏi hàng, PR, RFQ, báo giá, so sánh lựa chọn nhà cung cấp, đơn mua hàng, giao hàng, thanh toán và báo cáo.',
    icon: 'i-lucide-shopping-cart',
    to: '/pmsx',
    functions: [
      'Yêu cầu hỏi hàng',
      'PR',
      'RFQ',
      'Báo giá',
      'Quotation review / Purchasing',
      'Đơn hàng mua',
      'Biên bản giao hàng',
      'Đề nghị thanh toán'
    ]
  },
  {
    title: 'Dữ liệu cơ sở',
    subtitle: 'Master data dùng chung',
    description:
      'Quản trị toàn bộ dữ liệu nền như maker, nhà cung cấp, sản phẩm, đơn vị tính, nhóm sản phẩm, tiền tệ và các danh mục dùng chung phục vụ hệ thống.',
    icon: 'i-lucide-database',
    to: '/database',
    functions: [
      'Danh mục phòng ban',
      'Danh mục người dùng',
      'Danh mục công ty',
      'Đơn vị tiền tệ và tỷ giá',
      'Maker',
      'Nhà cung cấp',
      'Sản phẩm'
    ]
  },
  {
    title: 'Thiết lập hệ thống',
    subtitle: 'Phân quyền và vận hành',
    description:
      'Thiết lập người dùng, phân quyền truy cập, đơn vị cơ sở, ngôn ngữ hiển thị và các quy tắc vận hành, duyệt và kiểm soát trên hệ thống.',
    icon: 'i-lucide-settings',
    to: '/system-setup',
    functions: [
      'Tài khoản nội bộ và khác',
      'Phân quyền theo phòng ban / chức vụ / chức năng',
      'Đơn vị cơ sở',
      'Ngôn ngữ hệ thống',
      'Luồng phê duyệt',
      'Kiểm soát vận hành',
      'Kết nối Portal và RPA'
    ]
  }
]

const highlights = [
  {
    title: 'Tập trung quy trình',
    description:
      'Toàn bộ hoạt động mua sắm được tổ chức trên một nền tảng thống nhất, giảm thao tác rời rạc giữa các bộ phận.',
    icon: 'i-lucide-layout-dashboard'
  },
  {
    title: 'Chuẩn hóa dữ liệu',
    description:
      'Dữ liệu maker, nhà cung cấp, sản phẩm và các danh mục dùng chung được quản lý đồng bộ để hỗ trợ nhập liệu chính xác.',
    icon: 'i-lucide-sliders-horizontal'
  },
  {
    title: 'Kiểm soát phân quyền',
    description:
      'Phân quyền theo phòng ban, chức vụ và chức năng; mỗi user chỉ thấy module và thao tác được cấp.',
    icon: 'i-lucide-badge-check'
  }
]

const implementation = [
  {
    title: 'PMSx',
    detail: 'Quản lý mua hàng',
    icon: 'i-lucide-shopping-cart'
  },
  {
    title: 'Portal',
    detail: 'Cổng làm việc cho nhà cung cấp Bateco Suppliers',
    icon: 'i-lucide-globe'
  },
  {
    title: 'RPA',
    detail: 'Tích hợp BRAVO cho nghiệp vụ mua hàng',
    icon: 'i-lucide-refresh-cw'
  }
]

const overviewStats = [
  {
    value: '03',
    label: 'Nhóm nền tảng triển khai'
  },
  {
    value: '01',
    label: 'Đơn vị cơ sở vận hành'
  },
  {
    value: '03',
    label: 'Ngôn ngữ hiển thị'
  },
  {
    value: 'Tập trung',
    label: 'Dữ liệu và quy trình thống nhất'
  }
]

const quickLinks = [
  {
    title: 'Xem phân hệ PMSX',
    to: '/pmsx',
    icon: 'i-lucide-shopping-cart'
  },
  {
    title: 'Xem dữ liệu cơ sở',
    to: '/database',
    icon: 'i-lucide-database'
  },
  {
    title: 'Xem thiết lập hệ thống',
    to: '/system-setup',
    icon: 'i-lucide-settings'
  }
]
</script>

<template>
  <div class="space-y-6">
    <UCard
      :ui="({
        body: { base: 'p-0 sm:p-0' },
        rounded: 'rounded-3xl',
        ring: 'ring-1 ring-gray-200 dark:ring-gray-800',
        divide: 'divide-y divide-gray-200 dark:divide-gray-800'
      } as any)"
      class="overflow-hidden"
    >
      <div class="relative overflow-hidden bg-gradient-to-r from-primary-600 via-primary-500 to-indigo-500 px-6 py-10 sm:px-8 lg:px-10">
        <div class="relative z-10 max-w-4xl">
          <UBadge color="neutral" variant="soft" class="mb-4">
            Bateco Suppliers PROCUREMENT PLATFORM
          </UBadge>

          <h1 class="text-2xl font-bold text-white sm:text-3xl lg:text-4xl">
            Tổng quan hệ thống quản lý mua sắm, dữ liệu và vận hành
          </h1>

          <p class="mt-4 text-sm leading-6 text-white/90 sm:text-base">
            Hệ thống được triển khai cho Bateco Suppliers nhằm số hóa toàn bộ chuỗi nghiệp vụ mua hàng,
            đồng thời chuẩn hóa dữ liệu nền, thiết lập phân quyền và kết nối quy trình nội bộ
            với Portal nhà cung cấp và tích hợp BRAVO.
          </p>

          <div class="mt-6 flex flex-wrap gap-3">
            <UButton
              to="/pmsx"
              color="neutral"
              variant="solid"
              icon="i-lucide-arrow-right"
            >
              Mở phân hệ PMSX
            </UButton>
            <UButton
              to="/database"
              color="neutral"
              variant="outline"
              icon="i-lucide-database"
            >
              Xem dữ liệu cơ sở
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
          <UIcon name="i-lucide-building-2" class="h-5 w-5 text-primary-500" />
          <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
            Phạm vi triển khai
          </h2>
        </div>
      </template>

      <div class="grid gap-4 md:grid-cols-3">
        <div
          v-for="item in implementation"
          :key="item.title"
          class="rounded-2xl border border-gray-200 bg-gray-50 p-5 dark:border-gray-800 dark:bg-gray-900"
        >
          <div class="flex items-center gap-3">
            <div class="flex h-10 w-10 items-center justify-center rounded-2xl bg-primary-50 text-primary-600 dark:bg-primary-500/10">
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
        class="rounded-3xl"
      >
        <div class="grid gap-6 lg:grid-cols-[1fr_1.2fr]">
          <div>
            <div class="flex items-center gap-4">
              <div class="flex h-12 w-12 items-center justify-center rounded-2xl bg-primary-50 text-primary-600 dark:bg-primary-500/10">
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
                Xem chi tiết
              </UButton>
            </div>
          </div>

          <div class="grid gap-3 sm:grid-cols-2">
            <div
              v-for="func in system.functions"
              :key="func"
              class="rounded-2xl border border-gray-200 bg-gray-50 px-4 py-3 dark:border-gray-800 dark:bg-gray-900"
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

    <UCard class="rounded-3xl">
      <template #header>
        <div class="flex items-center gap-3">
          <UIcon name="i-lucide-languages" class="h-5 w-5 text-primary-500" />
          <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
            Vận hành hệ thống
          </h2>
        </div>
      </template>

      <div class="grid gap-4 md:grid-cols-3">
        <div class="rounded-2xl bg-gray-50 p-4 dark:bg-gray-900">
          <p class="font-semibold text-gray-900 dark:text-white">
            Đơn vị cơ sở
          </p>
          <p class="mt-2 text-sm leading-6 text-gray-600 dark:text-gray-300">
            Hệ thống tổ chức dữ liệu theo đơn vị cơ sở độc lập để kiểm soát dữ liệu phát sinh riêng biệt.
          </p>
        </div>

        <div class="rounded-2xl bg-gray-50 p-4 dark:bg-gray-900">
          <p class="font-semibold text-gray-900 dark:text-white">
            Ngôn ngữ
          </p>
          <p class="mt-2 text-sm leading-6 text-gray-600 dark:text-gray-300">
            Hỗ trợ hiển thị tiếng Việt, tiếng Anh và tiếng Nhật để phù hợp môi trường vận hành đa ngôn ngữ.
          </p>
        </div>

        <div class="rounded-2xl bg-gray-50 p-4 dark:bg-gray-900">
          <p class="font-semibold text-gray-900 dark:text-white">
            Phân quyền
          </p>
          <p class="mt-2 text-sm leading-6 text-gray-600 dark:text-gray-300">
            Quản lý quyền theo phòng ban → phân hệ, phòng ban + chức vụ → module và người dùng → chức năng.
          </p>
        </div>
      </div>
    </UCard>

    <UCard
      :ui="({
        rounded: 'rounded-3xl',
        ring: 'ring-1 ring-primary-200 dark:ring-primary-900'
      } as any)"
      class="overflow-hidden"
    >
      <div class="bg-primary-50 px-6 py-8 dark:bg-primary-500/10 sm:px-8">
        <div class="flex flex-col gap-6 lg:flex-row lg:items-center lg:justify-between">
          <div class="max-w-3xl">
            <UBadge color="primary" variant="soft" class="mb-3">
              Điều hướng nhanh
            </UBadge>

            <h2 class="text-xl font-bold text-gray-900 dark:text-white sm:text-2xl">
              Truy cập nhanh các trang giới thiệu của hệ thống
            </h2>

            <p class="mt-3 text-sm leading-6 text-gray-600 dark:text-gray-300">
              Sử dụng các trang giới thiệu để trình bày phạm vi dự án, phân hệ PMSX,
              dữ liệu cơ sở và thiết lập vận hành nội bộ.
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
