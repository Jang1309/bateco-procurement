# Functional audit — Phase 06B+

Ngày: 2026-12-05. Người thực hiện: Claude Code. Phạm vi: module Quản lý kiểm kê (`/pmsx/inventory/*`, `backend/routes/supplier.php` nhóm `inventory`).

Phương pháp: đọc từng màn, lần theo hành động UI → hàm gọi `$api` → route Laravel → controller → service → bảng. Đối chiếu với `API_CONTRACT.md`, `PERMISSIONS.md`, `WORKFLOW.md`. Chạy lại PHPUnit kiểm kê và build production. Chưa có trình duyệt nên mọi kết luận về giao diện là VISUAL_VERIFICATION_PENDING.

## 1. Vì sao người dùng không tìm thấy Import Excel

Chức năng đã có từ Phase 05, nằm ở tab "Nhập Excel" trong màn chi tiết đợt. Người dùng không thấy vì ba lý do cùng lúc:

1. Lúc báo lỗi chưa có đợt nào. Nút tạo đợt nằm trên lưới, không có lối vào từ Dashboard.
2. Màn chi tiết không có nút nào ở header nhắc tới nhập Excel. Tab là mục thứ 7–8 trên thanh tab, dễ bị bỏ qua trên màn hẹp.
3. Wizard gọi API trạng thái và API lỗi import mà không kiểm tra quyền. Persona Cung ứng trong `UAT_SETUP.md` không có `VIEW_IMPORT_STATUS` và `VIEW_IMPORT_ERRORS`, nên sau khi tải file wizard nhận 403 và báo lỗi chung chung (defect P1, BUG-06BP-01).

Thêm một điểm dễ nhầm: tài khoản đang thử có `COUNT`. Theo D8, người có `COUNT` không thấy số sổ sách, nên không thấy tab sổ và mục nhập số sổ. Đây là đúng thiết kế.

Đã sửa: nút "Nhập Excel" trên header chi tiết đợt, nút "Tạo đợt kiểm kê" trên Dashboard mở thẳng form tạo, wizard ba bước chạy được khi thiếu hai quyền phụ. Xem `BUG_FIX_REPORT.md`.

## 2. Ma trận màn hình → API

| Màn | Hành động | API | Quyền backend | Kết quả audit |
| --- | --- | --- | --- | --- |
| Tổng quan | Tải số liệu, lọc kho/đợt | `GET /inventory/dashboard/summary?warehouse_id&session_id` | `INVENTORY_DASHBOARD.VIEW` + thành viên | Khớp. Lọc ngoài phạm vi thành viên trả rỗng (test mới) |
| Đợt kiểm kê | Danh sách, lọc, tạo, sửa, xóa nháp | `GET/POST /inventory/sessions`, `PUT/DELETE /inventory/sessions/{id}` | `INVENTORY_SESSION.VIEW/CREATE/UPDATE/DELETE` | Khớp |
| Chi tiết đợt | Thông tin, tiến độ, lịch sử | `GET /inventory/sessions/{id}`, `GET /inventory/sessions/{id}/activity` | `VIEW` + thành viên | Khớp. Lịch sử từng hiện mã thô (đã sửa) |
| Chi tiết đợt | Thành viên | `GET/PUT /inventory/sessions/{id}/members` | `MANAGE_MEMBERS` | Khớp |
| Chi tiết đợt | Bắt đầu, gửi xác nhận, hoàn thành, hủy | `POST /inventory/sessions/{id}/start|submit|complete|cancel` | `START/SUBMIT/COMPLETE/CANCEL` | Khớp |
| Chi tiết đợt | Dòng hóa chất/thiết bị | `GET/POST /inventory/sessions/{id}/chemicals|equipment`, `GET/PUT/DELETE /inventory/chemicals|equipment/{id}` | `VIEW/ADD_LINE/UPDATE/DELETE_LINE` | Khớp |
| Chi tiết đợt | Nhập danh sách | `POST /inventory/sessions/{id}/import/preview`, `POST /inventory/sessions/{id}/import/confirm` | `IMPORT` | Khớp |
| Chi tiết đợt | Số sổ sách | `GET /inventory/sessions/{id}/book-quantities`, `PATCH /inventory/chemicals|equipment/{id}/book-quantity`, `POST /inventory/sessions/{id}/book-quantities/import/preview|confirm` | `VIEW/UPDATE/IMPORT_BOOK_QUANTITY`, không có `COUNT` | Khớp |
| Wizard | Theo dõi, xem lỗi | `GET /inventory/imports/{uuid}`, `/errors` | `VIEW_IMPORT_STATUS`, `VIEW_IMPORT_ERRORS` | Từng gọi không kiểm tra quyền (đã sửa) |
| Chi tiết đợt | Xuất biểu mẫu | `GET /inventory/sessions/{id}/export` | `EXPORT` (+ `EXPORT_BOOK_QUANTITY` để có cột sổ) | Khớp |
| Kiểm đếm | Tìm dòng, lưu, gửi xác nhận, ảnh | `POST /inventory/chemicals|equipment/{id}/count|submit`, `POST .../{id}/attachments`, `DELETE /inventory/attachments/{id}` | `COUNT`, `SUBMIT` | Khớp |
| Xác nhận | Duyệt, yêu cầu đếm lại | `POST /inventory/chemicals|equipment/{id}/approve|reject|request-recount` | `APPROVE/REJECT`, khác người đếm | Khớp |
| Gallery | Xem, tải ảnh | `GET /inventory/sessions/{session}/images/{kind}/{item}`, `.../attachments/{attachment}`, `GET /inventory/attachments/{id}/download` qua BFF | `VIEW` + thành viên | Khớp. Chờ kiểm tra trên trình duyệt |
| Báo cáo | Tra cứu, phân trang | `GET /inventory/reports` | `INVENTORY_REPORT.VIEW` | Khớp |
| Báo cáo | Xuất | `GET /inventory/reports/export` | `INVENTORY_REPORT.EXPORT` | File từng ghi mã thô (đã sửa) |
| Danh mục | Kho, danh mục tra cứu | `/inventory/warehouses`, `/inventory/lookup-types`, `/inventory/lookups/{typeCode}`, `/inventory/lookup-values` | `INVENTORY_CATALOG.*` | Khớp |

Không có lời gọi frontend nào tới route không tồn tại. Các API backend chưa có màn dùng: `sessions/{id}/statistics`, `imports/{uuid}/original`, `export/chemicals`, `export/equipment`. Không xóa, vì là phần của hợp đồng API.

## 3. Phát hiện

| Mã | Mức | Mô tả | Trạng thái |
| --- | --- | --- | --- |
| BUG-06BP-01 | P1 | Wizard import lỗi 403 với persona không có `VIEW_IMPORT_STATUS`/`VIEW_IMPORT_ERRORS` | Đã sửa |
| BUG-06BP-02 | P1 | Không có lối vào Import Excel dễ thấy | Đã sửa |
| BUG-06BP-03 | P2 | Dashboard thiếu đợt quá hạn, đợt nháp/hủy, lọc, cảnh báo, liên kết sang danh sách | Đã sửa |
| BUG-06BP-04 | P2 | File báo cáo xuất ghi mã trạng thái thô (`pending`, `expired`) | Đã sửa |
| BUG-06BP-05 | P2 | Lịch sử đợt hiện mã hành động thô (`item_counted`) | Đã sửa |
| BUG-06BP-06 | P2 | Chi tiết đợt trắng trang khi tải lỗi | Đã sửa |
| BUG-06BP-07 | P2 | Báo cáo: cột sổ sách dùng nhầm nhãn "Lưu sổ sách", thiếu tổng số dòng, HSD, đề xuất, liên kết đợt | Đã sửa |
| BUG-06BP-08 | P3 | Các trang kiểm kê bị bó `max-w-6xl`/`max-w-5xl`, không dùng hết vùng nội dung như các màn PMSX khác | Đã sửa |
| BUG-06BP-09 | P3 | `report()` lọc và cắt trang bằng PHP sau khi tải toàn bộ dòng của các đợt thành viên | Ghi nhận. Test 10.000 dòng vẫn PASS. Tối ưu SQL để sau |
| D23 | P0 | BFF đặt `content-length: 0` cho JSON | Đã sửa trước đó |
| D24 | P1 | `SelectItem` value rỗng | Đã sửa trước đó |

## 4. Không thay đổi

Không đổi nghiệp vụ đã duyệt, schema, migration, permission seed, shared component, cấu hình queue. Backend chỉ thêm tham số lọc tùy chọn cho `dashboard/summary` và đổi nhãn trong file báo cáo xuất.
