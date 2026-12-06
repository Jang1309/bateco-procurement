# Functional test matrix — Phase 06B+

Ngày: 2026-12-05. Ký hiệu: PASS (có evidence tự động), PENDING_UAT (cần người dùng thử trên trình duyệt với persona thật), VISUAL_VERIFICATION_PENDING (chỉ là kiểm tra giao diện).

| Nhóm | Chức năng | Kiểm tra tự động | Kết quả | UAT |
| --- | --- | --- | --- | --- |
| Quyền | Module + function, D8 người đếm không thấy sổ, phạm vi thành viên | PHPUnit `InventoryWorkflowTest`, `InventoryAccessServiceTest` | PASS | PENDING_UAT |
| Đợt | Tạo, sửa, xóa nháp, mã tự sinh | PHPUnit | PASS | PENDING_UAT |
| Đợt | Bắt đầu, gửi, hoàn thành, hủy, khóa sau hoàn thành/hủy | PHPUnit | PASS | PENDING_UAT |
| Dòng | Thêm, sửa, xóa, version conflict | PHPUnit | PASS | PENDING_UAT |
| Kiểm đếm | Lưu, gửi xác nhận, ảnh JPEG/PNG/WebP | PHPUnit | PASS | PENDING_UAT |
| Xác nhận | Duyệt, đếm lại, người duyệt khác người đếm | PHPUnit | PASS | PENDING_UAT |
| Import danh sách | Preview, confirm, lỗi dòng, 4.000 dòng | PHPUnit + harness worker | PASS | PENDING_UAT |
| Import sổ | Preview, confirm, ô trống bỏ qua, số 0 ghi nhận | PHPUnit | PASS | PENDING_UAT |
| Import wizard | Chạy khi thiếu `VIEW_IMPORT_STATUS`/`VIEW_IMPORT_ERRORS` | Đọc code, lint, typecheck, build | PASS (tĩnh) | PENDING_UAT |
| Worker | Recovery A–E | Harness `F:\tmp\claude-06b\recovery-*.json` | PASS | — |
| Dashboard | Phạm vi thành viên, lọc kho/đợt, quá hạn, cảnh báo | PHPUnit test mới | PASS | PENDING_UAT |
| Dashboard | Bố cục, màu, responsive | — | VISUAL_VERIFICATION_PENDING | PENDING_UAT |
| Báo cáo | Lọc 12 trường, 10.000 dòng, không lộ số sổ | PHPUnit | PASS | PENDING_UAT |
| Báo cáo | File xuất có nhãn tiếng Việt | Đọc code | PASS (tĩnh) | PENDING_UAT |
| Báo cáo | Bố cục, phân trang, tổng số dòng | — | VISUAL_VERIFICATION_PENDING | PENDING_UAT |
| Xuất biểu mẫu | 2.000 dòng, hyperlink ảnh, không path private | Harness Phase 06B | PASS | PENDING_UAT |
| Gallery | Xem, phóng to, tải ảnh qua BFF | Smoke cookie gallery | PASS (SSR) | PENDING_UAT |
| BFF | JSON đủ body (D23) | Nitro smoke | PASS | PENDING_UAT |
| Select | Không còn value rỗng (D24) | Lint, build | PASS | PENDING_UAT |
| i18n | 78 khóa mới vi/en | Script đối chiếu khóa | PASS, 0 khóa thiếu | — |
| Build | Production Node 24.23.0 | `F:\tmp\claude-06b\build-06bplus.log` | PASS, 37 s | — |
| SSR | Trang kiểm kê chưa đăng nhập chuyển SSO, giữ `redirect` | Nitro smoke cổng 3917 | PASS | — |
| Bảo mật | `npm audit` | Phase 06B | FAIL: `tar` high, chờ duyệt ngoại lệ | — |

Kịch bản thủ công chi tiết: `MANUAL_UAT_GUIDE.md`. Danh sách 53 case: `UAT_CHECKLIST.md`.
