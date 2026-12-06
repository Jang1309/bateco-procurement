# Bug fix report — Phase 06B và 06B+

Ngày: 2026-12-05. Không commit. Mọi bản sửa đã qua ESLint, `nuxt typecheck` (không có lỗi mới trong file kiểm kê, tổng vẫn 48 lỗi baseline), PHPUnit kiểm kê 50 test / 502 assertion và build production Node 24.23.0. Kiểm tra trên trình duyệt: VISUAL_VERIFICATION_PENDING.

| Mã | Mức | Triệu chứng | Nguyên nhân | Sửa | File |
| --- | --- | --- | --- | --- | --- |
| D23 | P0 | Mọi lưới AG Grid báo `Cannot destructure property 'items' of 'res.data'` | BFF chuyển tiếp `content-length` của upstream cho JSON đã giải nén, trình duyệt cắt body | Chỉ chuyển `content-length` khi là số, không phải JSON và không có `content-encoding` | `frontend/server/routes/api/[...path].ts` |
| D24 | P1 | Cảnh báo `<SelectItem /> must have a value prop that is not an empty string` | Option "Tất cả" dùng `value: ''` | Thêm `SELECT_EMPTY` và hai hàm chuyển đổi | `frontend/app/utils/selectEmpty.ts`, 4 trang kiểm kê |
| BUG-06BP-01 | P1 | Sau khi tải file Excel, wizard báo lỗi dù file hợp lệ | Wizard luôn gọi `GET /imports/{uuid}` và `/errors`. Persona thiếu `VIEW_IMPORT_STATUS`/`VIEW_IMPORT_ERRORS` nhận 403 | Chỉ theo dõi trạng thái khi batch còn chạy và có quyền. Chỉ tải bảng lỗi khi có quyền và có dòng lỗi/cảnh báo. Thiếu quyền thì hiện thông báo thay vì lỗi | `frontend/app/components/inventory/ImportWizard.vue` |
| BUG-06BP-02 | P1 | Người dùng không tìm thấy Import Excel | Chỉ có tab, không có lối vào khác | Nút "Nhập Excel" trên header chi tiết đợt. Nút "Tạo đợt kiểm kê" trên Dashboard mở form tạo qua `?create=1` | `sessions/[id].vue`, `sessions/index.vue`, `dashboard.vue` |
| BUG-06BP-03 | P2 | Dashboard không cho biết việc cần làm | Không có lọc, cảnh báo, đợt quá hạn, đợt nháp/hủy | Viết lại Dashboard. Backend thêm `filter_options`, `overdue`, `draft`, `cancelled`, `alerts`, chi tiết đợt đang chạy | `dashboard.vue`, `InventoryInsightService.php`, `InventoryInsightController.php` |
| BUG-06BP-04 | P2 | File báo cáo xuất có `pending`, `expired` | Ghi thẳng mã | Ghi nhãn tiếng Việt qua hằng `LINE_STATUS_LABELS`, `EXPIRY_LABELS` | `InventoryInsightService.php` |
| BUG-06BP-05 | P2 | Lịch sử đợt hiện `item_counted` | Không dịch mã hành động | `activityLabel()` với 20 khóa `inventory.activity.*` | `inventoryStatus.ts`, `sessions/[id].vue` |
| BUG-06BP-06 | P2 | Chi tiết đợt trắng khi API lỗi hoặc không có quyền thành viên | Không có nhánh lỗi | Thông báo lỗi và nút "Về danh sách đợt". Skeleton khi đang tải | `sessions/[id].vue` |
| BUG-06BP-07 | P2 | Báo cáo khó dùng: cột sổ có nhãn "Lưu sổ sách", không có tổng số dòng, HSD, đề xuất | Màn tối giản từ Phase 05 | Viết lại màn báo cáo. Xem `UI_UX_ENHANCEMENT_REPORT.md` | `reports.vue` |
| BUG-06BP-08 | P3 | Trang kiểm kê hẹp hơn các màn PMSX khác | `mx-auto max-w-6xl` / `max-w-5xl` | Dùng toàn vùng nội dung. Riêng form kiểm đếm giữ `max-w-lg` để thao tác một tay trên điện thoại | `reports.vue`, `review.vue`, các trang đã viết lại |

## Chưa sửa

| Mã | Mức | Ghi chú |
| --- | --- | --- |
| BUG-06BP-09 | P3 | `report()` tải toàn bộ dòng của các đợt thành viên rồi lọc bằng PHP. Test 10.000 dòng vẫn PASS. Đề xuất chuyển lọc và phân trang xuống SQL ở phase sau |
| SEC-TAR | High | `tar` qua `@nuxt/cli`, chưa có bản vá tương thích. Chờ duyệt ngoại lệ. Xem `SECURITY_RISK_ASSESSMENT_TAR.md` |

## Test mới

`InventoryWorkflowTest::test_dashboard_filters_stay_inside_membership_and_report_active_sessions`: lọc theo đợt không phải thành viên trả số liệu rỗng; lọc theo kho chỉ gồm đợt thành viên của kho đó; đợt quá hạn được đánh dấu; `filter_options` không lộ đợt ngoài phạm vi.
