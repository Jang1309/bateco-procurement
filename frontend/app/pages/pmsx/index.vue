<script setup lang="ts">
definePageMeta({
  layout: 'default',
  middleware: 'auth'
})

useHead({
  title: 'Giới thiệu phân hệ PMSX'
})

const highlights = [
  {
    title: 'Xử lý end-to-end',
    description:
      'Quản lý chuỗi mua sắm từ yêu cầu hỏi hàng đến đặt hàng, giao hàng, thanh toán và báo cáo trên cùng một nền tảng.',
    icon: 'i-lucide-refresh-cw'
  },
  {
    title: 'Kiểm soát theo trạng thái',
    description:
      'Mỗi chứng từ đều có luồng trạng thái, phê duyệt và lịch sử xử lý rõ ràng để tăng khả năng kiểm soát.',
    icon: 'i-lucide-badge-check'
  },
  {
    title: 'Kết nối Portal và BRAVO',
    description:
      'PMSX phối hợp với Portal supplier và RPA tích hợp BRAVO để giảm nhập liệu lặp và tăng đồng bộ dữ liệu.',
    icon: 'i-lucide-link'
  }
]

const overviewStats = [
  {
    value: '10+',
    label: 'Nhóm nghiệp vụ chính'
  },
  {
    value: 'Multi-step',
    label: 'Luồng duyệt và xử lý nhiều cấp'
  },
  {
    value: 'Portal',
    label: 'Nhà cung cấp có thể phản hồi trực tuyến'
  },
  {
    value: 'Dashboard',
    label: 'Có báo cáo và theo dõi KPI mua hàng'
  }
]

const modules = [
  {
    title: 'Yêu cầu hỏi hàng',
    description:
      'Cho phép các bộ phận lập yêu cầu hỏi hàng theo kỳ thời gian, ước tính ngân sách, gửi duyệt và làm đầu vào để Buyer gom RFQ.',
    icon: 'i-lucide-calendar',
    points: [
      'Tạo mới / sao chép / chỉnh sửa yêu cầu hỏi hàng',
      'Chọn Part No., Maker, nhóm sản phẩm',
      'Hiển thị đơn giá tham khảo và tổng tiền dự kiến',
      'Hiển thị trạng thái RFQ và trạng thái sản phẩm'
    ]
  },
  {
    title: 'PR',
    description:
      'Ghi nhận yêu cầu mua hàng trên hệ thống, đồng bộ số PR với BRAVO, cho phép duyệt linh hoạt và phân Buyer PIC xử lý.',
    icon: 'i-lucide-file-text',
    points: [
      'Tạo PR từ người dùng bộ phận',
      'Duyệt nhiều cấp theo vai trò',
      'Assign Buyer PIC theo từng line',
      'Theo dõi RFQ, PO và tình trạng nhận hàng'
    ]
  },
  {
    title: 'RFQ',
    description:
      'Buyer có thể tạo RFQ thủ công hoặc gom từ yêu cầu hỏi hàng/PR theo quy tắc Maker, giá trị hoặc nhóm sản phẩm để gửi hỏi giá.',
    icon: 'i-lucide-inbox',
    points: [
      'Tạo mới RFQ',
      'Gom từ yêu cầu hỏi hàng',
      'Gom từ PR',
      'Bổ sung nhà cung cấp và theo dõi trạng thái phản hồi'
    ]
  },
  {
    title: 'Báo giá',
    description:
      'Quản lý báo giá vật tư hàng hóa và dịch vụ, nhận phản hồi từ Portal supplier, gia hạn, thương lượng và kiểm soát phản hồi.',
    icon: 'i-lucide-banknote',
    points: [
      'Tạo từ RFQ',
      'Nhà cung cấp phản hồi trên Portal',
      'Gia hạn due date và mở/khóa phản hồi',
      'Trả báo giá để đàm phán lại'
    ]
  },
  {
    title: 'Quotation review / Purchasing',
    description:
      'So sánh báo giá, đề xuất nhà cung cấp có giá thấp nhất, hỗ trợ lựa chọn lại nhà cung cấp và cập nhật lịch sử giá hoặc Part No.',
    icon: 'i-lucide-scale',
    points: [
      'Tạo từ RFQ',
      'Đề xuất NCC theo giá thấp nhất',
      'So sánh với báo giá khác, lịch sử giá và PR',
      'Cập nhật Price Master, Part No. hoặc mã quản trị'
    ]
  },
  {
    title: 'Đơn hàng mua (PO)',
    description:
      'Tạo PO từ PR hoặc Quotation review đã được duyệt, phát hành cho nhà cung cấp qua email và Portal, theo dõi giao nhận.',
    icon: 'i-lucide-shopping-cart',
    points: [
      'Tạo PO',
      'Gửi PO sang nhà cung cấp',
      'Theo dõi nhận hàng',
      'Kiểm soát chỉnh sửa trước khi nhập hàng'
    ]
  },
  {
    title: 'Biên bản giao hàng',
    description:
      'Ghi nhận quá trình giao hàng và đồng bộ số lượng nhận để phục vụ theo dõi thực nhận theo PO và PR.',
    icon: 'i-lucide-truck',
    points: [
      'Tạo và quản lý biên bản giao hàng',
      'Thực hiện giao hàng',
      'Hoàn thành biên bản',
      'Lấy số lượng nhận cho PO'
    ]
  },
  {
    title: 'Đề nghị thanh toán',
    description:
      'Tạo đề nghị thanh toán dựa trên biên bản giao hàng và số liệu PO, hỗ trợ duyệt và chốt ngày thanh toán thực tế.',
    icon: 'i-lucide-credit-card',
    points: [
      'Tạo từ Biên bản giao hàng',
      'So sánh số tiền với PO',
      'Gửi duyệt và phê duyệt',
      'Cập nhật ngày thanh toán và hoàn thành'
    ]
  },
  {
    title: 'Ghi nhận hàng NG',
    description:
      'Cho phép ghi nhận hàng lỗi/hàng NG nhận về theo phiếu nhận hàng để theo dõi lịch sử và chất lượng tiếp nhận.',
    icon: 'i-lucide-triangle-alert',
    points: [
      'Tạo phiếu hàng NG',
      'Theo dõi lịch sử hàng NG',
      'Chỉnh sửa / hủy',
      'Duyệt và từ chối'
    ]
  },
  {
    title: 'Đánh giá NCC & Hợp đồng',
    description:
      'Bổ sung các chức năng đánh giá nhà cung cấp hàng năm và quản lý hợp đồng nhằm hoàn thiện vòng đời quản trị mua hàng.',
    icon: 'i-lucide-clipboard-check',
    points: [
      'Đánh giá NCC thủ công hoặc hàng loạt',
      'Quản lý hợp đồng',
      'Chỉnh sửa và theo dõi trạng thái',
      'Liên kết với hồ sơ nhà cung cấp'
    ]
  }
]

const workflows = [
  {
    step: '01',
    title: 'Lập nhu cầu',
    description:
      'Bộ phận yêu cầu khởi tạo yêu cầu hỏi hàng hoặc PR với dữ liệu sản phẩm, số lượng, kỳ mua và thông tin sử dụng.'
  },
  {
    step: '02',
    title: 'Duyệt nội bộ',
    description:
      'Phiếu đi qua các cấp duyệt theo vai trò, cho phép phê duyệt, từ chối hoặc yêu cầu bổ sung thông tin.'
  },
  {
    step: '03',
    title: 'Assign Buyer',
    description:
      'Sau khi duyệt xong, Buyer PIC tiếp nhận line PR hoặc yêu cầu hỏi hàng để thực hiện sourcing và mua hàng.'
  },
  {
    step: '04',
    title: 'Gom và tạo RFQ',
    description:
      'Buyer tạo RFQ thủ công hoặc gom theo tiêu chí Maker, giá trị hoặc nhóm sản phẩm để đi hỏi giá.'
  },
  {
    step: '05',
    title: 'Nhận và đánh giá báo giá',
    description:
      'Nhà cung cấp phản hồi trên Portal hoặc qua luồng báo giá, Buyer gia hạn, đàm phán hoặc bổ sung NCC nếu cần.'
  },
  {
    step: '06',
    title: 'So sánh và chọn NCC',
    description:
      'Quotation review / Purchasing hỗ trợ chọn phương án tốt nhất, giải thích lý do chọn và trình duyệt.'
  },
  {
    step: '07',
    title: 'Phát hành PO',
    description:
      'Tạo và phát hành đơn mua hàng sang nhà cung cấp, đồng thời theo dõi xác nhận giao hàng và tiến độ nhận.'
  },
  {
    step: '08',
    title: 'Giao hàng - thanh toán - báo cáo',
    description:
      'Ghi nhận giao hàng, đề nghị thanh toán, theo dõi KPI pending, cost saving, amount by category và PO amount.'
  }
]

const reports = [
  {
    title: 'PO Amount',
    description:
      'Theo dõi tổng giá trị PO theo tháng, nhà cung cấp, Buyer và bộ phận yêu cầu.',
    icon: 'i-lucide-bar-chart'
  },
  {
    title: 'Amount by Category',
    description:
      'Phân tích chi tiêu theo nhóm sản phẩm L1-L4 và số lượng dòng mua theo từng nhóm.',
    icon: 'i-lucide-pie-chart'
  },
  {
    title: 'Cost Saving & Free Cash Flow',
    description:
      'Đánh giá hiệu quả đàm phán giá và tác động điều khoản thanh toán đến dòng tiền.',
    icon: 'i-lucide-banknote'
  },
  {
    title: 'Pending & Pareto',
    description:
      'Theo dõi PR pending theo tuổi, Buyer phụ trách và nhóm sản phẩm ưu tiên xử lý.',
    icon: 'i-lucide-chart-line'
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
            PHÂN HỆ PMSX
          </UBadge>

          <h1 class="text-2xl font-bold text-white sm:text-3xl lg:text-4xl">
            Nền tảng quản lý mua hàng xuyên suốt cho kinh doanh
          </h1>

          <p class="mt-4 text-sm leading-6 text-white/90 sm:text-base">
            PMSX là trung tâm xử lý toàn bộ hoạt động mua sắm của hệ thống, từ yêu cầu hỏi hàng,
            yêu cầu mua, hỏi giá, so sánh lựa chọn nhà cung cấp, phát hành PO, theo dõi
            giao hàng, thanh toán đến báo cáo quản trị và đánh giá hiệu quả mua hàng.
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

    <div class="space-y-6">
      <UCard
        v-for="module in modules"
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
                  Nhóm chức năng trong chuỗi mua sắm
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
            Luồng nghiệp vụ điển hình của PMSX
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
          <UIcon name="i-lucide-bar-chart" class="h-5 w-5 text-primary-500" />
          <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
            Hệ thống báo cáo và phân tích
          </h2>
        </div>
      </template>

      <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
        <div
          v-for="item in reports"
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
  </div>
</template>
