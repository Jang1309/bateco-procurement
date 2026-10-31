<script setup lang="ts">
definePageMeta({
  layout: 'supplier',
  middleware: 'auth'
})

useHead({
  title: 'Giới thiệu Portal nhà cung cấp'
})

const highlights = [
  {
    title: 'Làm việc trực tuyến với kinh doanh',
    description:
      'Nhà cung cấp có thể tiếp nhận yêu cầu báo giá, phản hồi báo giá, xác nhận PO và gửi thông tin giao hàng trực tiếp trên Portal.',
    icon: 'i-lucide-globe'
  },
  {
    title: 'Theo dõi đúng phạm vi của mình',
    description:
      'Mỗi tài khoản nhà cung cấp chỉ xem và xử lý các báo giá, đơn hàng và biên bản liên quan đến chính nhà cung cấp đó.',
    icon: 'i-lucide-eye'
  },
  {
    title: 'Giảm trao đổi thủ công',
    description:
      'Portal giúp giảm phụ thuộc vào email rời rạc, chuẩn hóa thông tin phản hồi và giúp Buyer theo dõi trạng thái xử lý tập trung.',
    icon: 'i-lucide-refresh-cw'
  }
]

const overviewStats = [
  {
    value: 'Portal',
    label: 'Cổng làm việc dành cho nhà cung cấp'
  },
  {
    value: 'RFQ',
    label: 'Tiếp nhận và phản hồi yêu cầu báo giá'
  },
  {
    value: 'PO',
    label: 'Xác nhận hoặc từ chối đơn hàng mua'
  },
  {
    value: 'Delivery',
    label: 'Tạo và gửi thông tin giao hàng'
  }
]

const supplierModules = [
  {
    title: 'Báo giá',
    description:
      'Nhà cung cấp tiếp nhận yêu cầu báo giá từ kinh doanh, nhập thông tin chào giá cho vật tư hàng hóa hoặc dịch vụ và gửi phản hồi về Buyer PIC.',
    icon: 'i-lucide-file-text',
    points: [
      'Xem danh sách báo giá được gửi đến',
      'Vào chi tiết từng báo giá',
      'Phản hồi đơn giá, thuế, lead time, MOQ và remark',
      'Gửi báo giá về Buyer PIC'
    ]
  },
  {
    title: 'Không báo giá',
    description:
      'Trong trường hợp không thể cung cấp một sản phẩm hoặc dịch vụ, nhà cung cấp có thể phản hồi không báo giá để hệ thống ghi nhận trạng thái xử lý.',
    icon: 'i-lucide-circle-minus',
    points: [
      'Chọn không báo giá cho từng dòng sản phẩm',
      'Ghi nhận trạng thái dòng báo giá là hủy',
      'Không tiếp tục phản hồi cho dòng đã không báo giá',
      'Buyer nhận được thông tin để loại khỏi so sánh'
    ]
  },
  {
    title: 'Chỉnh sửa và gửi lại báo giá',
    description:
      'Khi báo giá còn trong hạn phản hồi và chưa bị khóa bởi bước so sánh, nhà cung cấp có thể cập nhật lại nội dung báo giá và gửi lại cho Buyer.',
    icon: 'i-lucide-file-pen',
    points: [
      'Gỡ báo giá đã gửi để phản hồi lại',
      'Cập nhật thông tin báo giá khi còn hạn',
      'Lưu lịch sử các lần phản hồi',
      'Bị khóa phản hồi khi hết due date hoặc đã làm Quotation review'
    ]
  },
  {
    title: 'Đơn hàng mua',
    description:
      'Sau khi PO được phát hành, nhà cung cấp nhận thông báo, kiểm tra nội dung đơn hàng và thực hiện xác nhận hoặc từ chối PO trên Portal.',
    icon: 'i-lucide-shopping-cart',
    points: [
      'Xem danh sách PO của nhà cung cấp',
      'Kiểm tra thông tin đơn hàng',
      'Phê duyệt / xác nhận PO',
      'Từ chối PO và ghi nhận lý do'
    ]
  },
  {
    title: 'Biên bản giao hàng',
    description:
      'Nhà cung cấp có thể tạo biên bản giao hàng cho các PO đã xác nhận, nhập thông tin giao hàng và gửi về hệ thống để Buyer theo dõi nhận hàng.',
    icon: 'i-lucide-truck',
    points: [
      'Tạo mới biên bản giao hàng',
      'Chọn PO và PO Line cần giao',
      'Nhập số lượng giao, số hóa đơn và ngày giao hàng',
      'Gửi biên bản để hệ thống cập nhật tiến độ nhận hàng'
    ]
  },
  {
    title: 'Tài khoản và liên hệ',
    description:
      'Tài khoản Portal được cấp theo thông tin liên hệ của nhà cung cấp, gắn với các vai trò như báo giá, PO/giao hàng, hóa đơn hoặc quản lý chất lượng.',
    icon: 'i-lucide-users-round',
    points: [
      'Đăng nhập bằng tài khoản được kinh doanh cấp',
      'Email nhận thông báo theo vai trò liên hệ',
      'Tài khoản có thể được kích hoạt hoặc khóa',
      'Thông tin xử lý gắn với đúng nhà cung cấp'
    ]
  }
]

const workflows = [
  {
    step: '01',
    title: 'Nhận thông báo',
    description:
      'Nhà cung cấp nhận email hoặc truy cập Portal để xem các yêu cầu báo giá, PO hoặc yêu cầu giao hàng liên quan đến mình.'
  },
  {
    step: '02',
    title: 'Đăng nhập Portal',
    description:
      'Người dùng nhà cung cấp đăng nhập bằng tài khoản được cấp trong hồ sơ liên hệ nhà cung cấp.'
  },
  {
    step: '03',
    title: 'Xem chi tiết yêu cầu',
    description:
      'Nhà cung cấp mở chi tiết báo giá hoặc PO để kiểm tra thông tin sản phẩm, số lượng, thời hạn phản hồi và các tệp đính kèm.'
  },
  {
    step: '04',
    title: 'Phản hồi báo giá',
    description:
      'Nhà cung cấp nhập thông tin chào giá, điều khoản, lead time, MOQ hoặc chọn không báo giá cho sản phẩm không thể cung cấp.'
  },
  {
    step: '05',
    title: 'Gửi về Buyer',
    description:
      'Sau khi hoàn tất, nhà cung cấp gửi phản hồi để Buyer PIC kiểm tra, đánh giá, thương lượng hoặc đưa vào bước so sánh.'
  },
  {
    step: '06',
    title: 'Xử lý PO',
    description:
      'Khi nhận PO, nhà cung cấp kiểm tra nội dung đơn hàng và thực hiện xác nhận hoặc từ chối trên Portal.'
  },
  {
    step: '07',
    title: 'Tạo giao hàng',
    description:
      'Nhà cung cấp tạo biên bản giao hàng hoặc nghiệm thu, nhập số lượng giao và thông tin chứng từ liên quan.'
  },
  {
    step: '08',
    title: 'Theo dõi trạng thái',
    description:
      'Portal giúp nhà cung cấp theo dõi các báo giá, PO và biên bản đã gửi để phối hợp với kinh doanh trong quá trình mua hàng.'
  }
]

const rules = [
  {
    title: 'Thời hạn phản hồi',
    description:
      'Nhà cung cấp chỉ được phản hồi báo giá khi báo giá còn trong hạn. Khi quá due date, hệ thống khóa không cho gửi thêm.',
    icon: 'i-lucide-timer'
  },
  {
    title: 'Khóa khi đã so sánh',
    description:
      'Khi dòng báo giá đã được đưa vào Quotation review / Purchasing, hệ thống khóa phản hồi để cố định dữ liệu so sánh.',
    icon: 'i-lucide-lock'
  },
  {
    title: 'Dữ liệu theo nhà cung cấp',
    description:
      'Portal chỉ hiển thị dữ liệu báo giá, PO và giao hàng thuộc phạm vi của nhà cung cấp đang đăng nhập.',
    icon: 'i-lucide-shield-check'
  },
  {
    title: 'Lưu lịch sử phản hồi',
    description:
      'Khi nhà cung cấp gửi lại báo giá, hệ thống ghi nhận lịch sử phản hồi để hỗ trợ Buyer theo dõi quá trình thương lượng.',
    icon: 'i-lucide-history'
  }
]

const quickLinks = [
  {
    title: 'Mở PMSX',
    to: '/pmsx',
    icon: 'i-lucide-shopping-cart'
  },
  {
    title: 'Xem dữ liệu cơ sở',
    to: '/database',
    icon: 'i-lucide-database'
  },
  {
    title: 'Về trang tổng quan',
    to: '/',
    icon: 'i-lucide-house'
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
      <div
        class="relative overflow-hidden bg-gradient-to-r from-primary-600 via-primary-500 to-indigo-500 px-6 py-10 sm:px-8 lg:px-10"
      >
        <div class="relative z-10 max-w-4xl">
          <UBadge color="neutral" variant="soft" class="mb-4">
            PORTAL SUPPLIER
          </UBadge>

          <h1 class="text-2xl font-bold text-white sm:text-3xl lg:text-4xl">
            Cổng làm việc trực tuyến dành cho nhà cung cấp
          </h1>

          <p class="mt-4 text-sm leading-6 text-white/90 sm:text-base">
            Portal Supplier là không gian làm việc dành cho nhà cung cấp của kinh doanh,
            hỗ trợ tiếp nhận yêu cầu báo giá, phản hồi báo giá, xác nhận đơn hàng mua,
            tạo biên bản giao hàng/nghiệm thu và theo dõi các nghiệp vụ liên quan trong
            quá trình mua sắm.
          </p>

          <div class="mt-6 flex flex-wrap gap-3">
            <UButton
              to="/"
              color="neutral"
              variant="solid"
              icon="i-lucide-house"
            >
              Về trang tổng quan
            </UButton>
            <UButton
              to="/pmsx"
              color="neutral"
              variant="outline"
              icon="i-lucide-shopping-cart"
            >
              Xem PMSX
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

    <div class="space-y-6">
      <UCard
        v-for="module in supplierModules"
        :key="module.title"
        class="rounded-3xl"
      >
        <div class="grid gap-6 lg:grid-cols-[1fr_1.1fr]">
          <div>
            <div class="flex items-center gap-4">
              <div class="flex h-12 w-12 items-center justify-center rounded-2xl bg-primary-50 text-primary-600 dark:bg-primary-500/10">
                <UIcon :name="module.icon" class="h-6 w-6" />
              </div>
              <div>
                <h2 class="text-xl font-semibold text-gray-900 dark:text-white">
                  {{ module.title }}
                </h2>
                <p class="mt-1 text-sm leading-6 text-gray-500 dark:text-gray-400">
                  Chức năng dành cho nhà cung cấp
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
              class="rounded-2xl border border-gray-200 bg-gray-50 px-4 py-3 dark:border-gray-800 dark:bg-gray-900"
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

    <UCard class="rounded-3xl">
      <template #header>
        <div class="flex items-center gap-3">
          <UIcon name="i-lucide-arrow-left-right" class="h-5 w-5 text-primary-500" />
          <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
            Luồng làm việc điển hình của nhà cung cấp
          </h2>
        </div>
      </template>

      <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
        <div
          v-for="item in workflows"
          :key="item.step"
          class="rounded-3xl border border-gray-200 bg-gray-50 p-5 dark:border-gray-800 dark:bg-gray-900"
        >
          <div class="flex items-center gap-3">
            <div class="flex h-10 w-10 items-center justify-center rounded-2xl bg-primary-600 text-sm font-bold text-white">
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

    <UCard class="rounded-3xl">
      <template #header>
        <div class="flex items-center gap-3">
          <UIcon name="i-lucide-scale" class="h-5 w-5 text-primary-500" />
          <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
            Quy tắc xử lý trên Portal
          </h2>
        </div>
      </template>

      <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
        <div
          v-for="item in rules"
          :key="item.title"
          class="rounded-2xl bg-gray-50 p-5 dark:bg-gray-900"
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
              Truy cập nhanh các khu vực liên quan
            </h2>

            <p class="mt-3 text-sm leading-6 text-gray-600 dark:text-gray-300">
              Sử dụng các trang giới thiệu để trình bày tổng quan hệ thống,
              phân hệ PMSX, dữ liệu cơ sở và phạm vi làm việc của nhà cung cấp trên Portal.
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
