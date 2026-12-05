# UI/UX enhancement report — Phase 06B+

Ngày: 2026-12-05. Trạng thái kiểm tra giao diện: VISUAL_VERIFICATION_PENDING. Phiên làm việc không có trình duyệt, nên chưa chụp màn hình và chưa đo trên điện thoại thật. Build production và smoke SSR đã PASS.

## Nguyên tắc chung

- Dùng component Nuxt UI có sẵn (`UButton`, `UBadge`, `UAlert`, `USkeleton`, `UProgress`, `USelect`) và token màu của theme. Không thêm CSS toàn cục, không thêm thư viện biểu đồ.
- Toàn bộ trang kiểm kê dùng hết vùng nội dung như các màn PMSX khác. Ngoại lệ: form kiểm đếm giữ khung hẹp cho điện thoại, gallery giữ khung ảnh.
- Mỗi màn có đủ bốn trạng thái: đang tải, lỗi có nút thử lại, trống, không có quyền.
- Trạng thái luôn có nhãn chữ cạnh màu. Bảng màu chung ở `frontend/app/utils/inventoryStatus.ts`.
- Mọi chữ mới có khóa `vi` và `en` (78 khóa mới dưới `inventory`). Kiểm tra bằng script đối chiếu: 0 khóa thiếu.

## Theo màn

| Màn | Thay đổi |
| --- | --- |
| Tổng quan | Viết lại hoàn toàn. Xem `DASHBOARD_DESIGN_SPEC.md` |
| Danh sách đợt | Bỏ thanh lọc riêng (tìm kiếm, kho, trạng thái, từ ngày, đến ngày). Dùng bộ lọc AG Grid trên từng cột: chữ (chứa/bằng) cho mã, tên, kho, trạng thái, người tạo; ngày (bằng/trước/sau/trong khoảng) cho ngày bắt đầu và kết thúc. Số dòng và tiến độ không lọc, không sắp xếp. Backend nhận `filters` của AG Grid. KPI Dashboard `?status=` được đặt thành bộ lọc cột Trạng thái. `?create=1` mở form tạo đợt |
| Chi tiết đợt | Header mới: mã, badge trạng thái có icon, tên, kho, thời gian, số dòng, thanh tiến độ xác nhận. Nút "Nhập Excel" khi đợt chưa khóa và có quyền nhập. Lịch sử hiện nhãn hành động. Trạng thái lỗi và skeleton |
| Wizard nhập Excel | Ba bước: Chọn file, Xem trước, Kết quả. Vùng chọn file lớn, ghi rõ chỉ nhận `.xlsx`. Badge trạng thái đã dịch. Thanh tiến độ khi xử lý. Bảng lỗi (sheet, dòng, cột, nội dung). Nút "Ghi dữ liệu" khóa khi 0 dòng hợp lệ. Nút "Nhập file khác". Báo rõ khi đợt đã khóa |
| Xác nhận | Bỏ `max-w-5xl` |
| Báo cáo | Header có mô tả và nút Xuất báo cáo theo quyền. Lưới lọc 12 trường responsive (1/2/3/6 cột). Nút Xem báo cáo và Xóa bộ lọc. Đếm số bộ lọc đang áp dụng. Tổng số dòng, khoảng dòng đang xem, phân trang. Cột: kho/đợt, nhóm, tên + Bravo + lot/serial, badge trạng thái, ngày kiểm đếm, HSD + badge, đề xuất, số lượng + ĐVT, số sổ (chỉ khi API trả về), liên kết mở đợt. File xuất dùng đúng bộ lọc của lần xem gần nhất |
| Danh mục | Bỏ ô tìm kiếm, ô Trạng thái và nút Tìm kiếm. Dùng bộ lọc AG Grid trên từng cột: chữ (chứa/bằng) cho mã, tên, địa chỉ, tên tiếng Việt/Anh, trạng thái; số (bằng/nhỏ hơn/lớn hơn/trong khoảng) cho thứ tự. Giữ ô chọn Nhóm danh mục vì ô này chọn danh sách, không phải bộ lọc. Backend nhận `filters` của AG Grid. Sửa thứ tự escape `[`, `%`, `_` trong tìm kiếm LIKE |

## Responsive

| Độ rộng | Hành vi dự kiến |
| --- | --- |
| < 640px | Một cột. Bảng cuộn ngang. Form kiểm đếm giữ nguyên bố cục điện thoại |
| 640–1023px | KPI và lọc 2 cột |
| 1024–1535px | Lọc báo cáo 3 cột. Dashboard hàng hai cột |
| ≥ 1536px | Lọc báo cáo 6 cột |

Cần người dùng xác nhận các mốc trên trên trình duyệt thật (MANUAL_UAT_GUIDE bước 22–23).

## Accessibility

Nút chỉ có icon (phân trang, mở đợt) có `aria-label`. Tiêu đề trang dùng `h1`, khối dùng `h2`. Không đo contrast tự động trong phase này.
