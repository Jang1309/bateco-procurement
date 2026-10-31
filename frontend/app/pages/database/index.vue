<script setup lang="ts">
definePageMeta({
  layout: 'default',
  middleware: 'auth'
})

useHead({
  title: 'Giới thiệu dữ liệu cơ sở'
})

const highlights = [
  {
    title: 'Dữ liệu có độ tĩnh cao',
    description:
      'Master data được dùng lâu dài, ít thay đổi và là nền tảng cho toàn bộ nghiệp vụ mua hàng trong hệ thống.',
    icon: 'i-lucide-database'
  },
  {
    title: 'Chuẩn hóa nhập liệu',
    description:
      'Danh mục dùng chung giúp người dùng chọn đúng maker, NCC, sản phẩm, tiền tệ và nhóm sản phẩm khi làm chứng từ.',
    icon: 'i-lucide-sliders-horizontal'
  },
  {
    title: 'Liên kết giao dịch',
    description:
      'Dữ liệu master được kế thừa vào PR, RFQ, báo giá, PO và báo cáo để đảm bảo tính nhất quán giữa các bước.',
    icon: 'i-lucide-link'
  }
]

const overviewStats = [
  {
    value: '20',
    label: 'Nhóm danh mục dùng chung'
  },
  {
    value: 'Maker',
    label: 'Quản lý theo Part No.'
  },
  {
    value: 'Supplier',
    label: 'Đồng bộ và hoàn thiện hồ sơ'
  },
  {
    value: 'Item',
    label: 'Quản lý mã quản trị, BRAVO, Part No.'
  }
]

const sharedCatalogs = [
  'Danh mục phòng ban',
  'Danh mục người dùng',
  'Danh mục công ty',
  'Danh mục đơn vị tiền tệ',
  'Danh mục tỷ giá tiền tệ',
  'Danh mục thuế GTGT',
  'Danh mục điều khoản thanh toán',
  'Danh mục phương thức giao hàng',
  'Danh mục phương thức thanh toán',
  'Danh mục điều kiện thương mại',
  'Danh mục quốc gia',
  'Danh mục nhóm sản phẩm',
  'Danh mục đơn vị tính',
  'Danh mục nhóm tiêu chí đánh giá nhà cung cấp',
  'Danh mục tiêu chí đánh giá nhà cung cấp',
  'Danh mục template phản hồi báo giá',
  'Danh mục Maker',
  'Danh mục nhà cung cấp',
  'Danh mục sản phẩm'
]

const makerFeatures = [
  'Quản lý tập trung danh sách nhà sản xuất gắn với Part No.',
  'Không bắt buộc mỗi Part No. phải có Maker ngay từ đầu',
  'Cho phép gán Maker cho Part No. khi phát sinh trong quá trình hỏi giá',
  'Cho phép tạo mới Maker nếu nhà cung cấp phản hồi Maker chưa tồn tại trên hệ thống'
]

const supplierSections = [
  {
    title: 'Đồng bộ và khởi tạo',
    points: [
      'Nhà cung cấp được khởi tạo/cập nhật từ BRAVO',
      'VTI nhận dữ liệu đồng bộ gần như ngay lập tức',
      'Mã VTI có thể gộp nhiều mã BRAVO theo suffix A/B/C',
      'Nhà cung cấp mới được tạo ở trạng thái nháp và hoàn thiện hồ sơ trên VTI'
    ]
  },
  {
    title: 'Thông tin chính',
    points: [
      'Mã nhà cung cấp',
      'Tên nhà cung cấp',
      'Local/Overseas',
      'Suffix on BRAVO',
      'Mã số thuế'
    ]
  },
  {
    title: 'Liên hệ và Portal',
    points: [
      'Quản lý người liên hệ theo vai trò',
      'Email không được trùng giữa các liên hệ',
      'Cấp tài khoản đăng nhập Portal supplier',
      'Cho phép kích hoạt/khóa tài khoản liên hệ'
    ]
  },
  {
    title: 'Mua hàng và hồ sơ',
    points: [
      'Khai báo thông tin mua hàng mặc định',
      'Hiển thị hợp đồng nguyên tắc',
      'Đính kèm hồ sơ nhà cung cấp',
      'Cho phép upload pdf, xlsx, docx, jpg tối đa 25MB/tệp'
    ]
  }
]

const productSections = [
  {
    title: 'Khởi tạo sản phẩm',
    description:
      'Section PIC tìm kiếm theo Part No., Part Name, Maker; nếu chưa có mã thì phối hợp Admin phòng mua hàng và Buyer để tạo mã quản trị hoặc mã BRAVO trước khi thực hiện PR.',
    icon: 'i-lucide-layout-grid'
  },
  {
    title: 'Thông tin chung',
    description:
      'Quản lý mã quản trị, mã BRAVO, tên sản phẩm EN/VN, specs, loại sản phẩm, nhóm sản phẩm L4 và đơn vị tính chính.',
    icon: 'i-lucide-info'
  },
  {
    title: 'Đơn vị tính và quy cách đóng gói',
    description:
      'Cho phép thêm, sửa, xóa đơn vị tính và quy cách đóng gói khi chưa phát sinh giao dịch liên quan trên hệ thống.',
    icon: 'i-lucide-package'
  },
  {
    title: 'Thông tin phụ',
    description:
      'Lưu kích cỡ, khối lượng và hình ảnh sản phẩm để hỗ trợ nhập liệu và tra cứu nhanh hơn.',
    icon: 'i-lucide-image'
  },
  {
    title: 'Part No. chi tiết',
    description:
      'Mỗi Part No. thuộc về một cặp Maker - Nhà cung cấp duy nhất để quản lý giá, lead time, MOQ và nguồn nhập.',
    icon: 'i-lucide-tag'
  },
  {
    title: 'Lịch sử giá',
    description:
      'Lưu đơn vị tính, tiền tệ, đơn giá trước/sau thuế, hiệu lực giá, tham chiếu báo giá và trạng thái còn/hết hiệu lực.',
    icon: 'i-lucide-clock'
  }
]

const productFields = [
  'Mã quản trị',
  'Mã BRAVO (material code)',
  'Tên sản phẩm (EN/VN)',
  'Specs',
  'Loại sản phẩm',
  'Nhóm sản phẩm (L4)',
  'Đơn vị tính chính',
  'Part No.',
  'Maker',
  'Nhà cung cấp',
  'Nguồn nhập',
  'Lead time',
  'MOQ'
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
            DỮ LIỆU CƠ SỞ
          </UBadge>

          <h1 class="text-2xl font-bold text-white sm:text-3xl lg:text-4xl">
            Nền tảng master data cho toàn bộ hệ thống mua sắm
          </h1>

          <p class="mt-4 text-sm leading-6 text-white/90 sm:text-base">
            Phân hệ dữ liệu cơ sở quản lý toàn bộ danh mục dùng chung và dữ liệu nền của hệ thống,
            đặc biệt là Maker, nhà cung cấp và sản phẩm. Đây là lớp dữ liệu quan trọng giúp chuẩn hóa
            nghiệp vụ, giảm sai lệch đầu vào và hỗ trợ liên kết xuyên suốt giữa các chứng từ.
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

    <UCard class="rounded-3xl">
      <template #header>
        <div class="flex items-center gap-3">
          <UIcon name="i-lucide-list" class="h-5 w-5 text-primary-500" />
          <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
            Danh mục dùng chung của hệ thống
          </h2>
        </div>
      </template>

      <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <div
          v-for="item in sharedCatalogs"
          :key="item"
          class="rounded-2xl border border-gray-200 bg-gray-50 px-4 py-3 dark:border-gray-800 dark:bg-gray-900"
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

    <UCard class="rounded-3xl">
      <template #header>
        <div class="flex items-center gap-3">
          <UIcon name="i-lucide-hammer" class="h-5 w-5 text-primary-500" />
          <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
            Quản lý Maker
          </h2>
        </div>
      </template>

      <div class="grid gap-4 md:grid-cols-2">
        <div
          v-for="item in makerFeatures"
          :key="item"
          class="rounded-2xl bg-gray-50 p-5 dark:bg-gray-900"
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

    <UCard class="rounded-3xl">
      <template #header>
        <div class="flex items-center gap-3">
          <UIcon name="i-lucide-store" class="h-5 w-5 text-primary-500" />
          <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
            Quản lý nhà cung cấp
          </h2>
        </div>
      </template>

      <div class="grid gap-4 md:grid-cols-2">
        <div
          v-for="section in supplierSections"
          :key="section.title"
          class="rounded-3xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-gray-900"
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

    <UCard class="rounded-3xl">
      <template #header>
        <div class="flex items-center gap-3">
          <UIcon name="i-lucide-box" class="h-5 w-5 text-primary-500" />
          <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
            Quản lý sản phẩm
          </h2>
        </div>
      </template>

      <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        <div
          v-for="item in productSections"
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

      <div class="mt-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <div
          v-for="field in productFields"
          :key="field"
          class="rounded-2xl border border-gray-200 bg-white px-4 py-3 dark:border-gray-800 dark:bg-gray-950"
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
