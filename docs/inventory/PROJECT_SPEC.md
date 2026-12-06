# Quản lý kiểm kê — đặc tả phạm vi

Phase 0. Chưa có migration, API, hay trang frontend.

Nguồn nghiệp vụ duy nhất: `docs/inventory/references/Biểu mẫu kiểm kê 2026(2).xlsx`.
Không dùng mapping của các file Excel cũ. Mapping cột nằm ở `EXCEL_MAPPING.md`.

## Mục tiêu

Thêm module kiểm kê hóa chất, vật tư và thiết bị vào `bateco-procurement`.
Một đợt kiểm kê gắn một kho. Thành viên đếm trên trình duyệt. Kế toán nhập số sổ sách.
Phòng Cung ứng kết thúc đợt. Không có vai trò cứng trong database.

## Đã chốt

- Một đợt tương ứng một kho, nhiều thành viên, nhiều dòng hóa chất và nhiều dòng thiết bị.
- Import danh sách từ Excel và thêm dòng bằng tay, kể cả hàng phát sinh ngoài danh sách ban đầu.
- Kiểm kê online. Không làm offline.
- Người kiểm đếm nhập số lượng thực tế. Người giám sát xác nhận từng dòng.
- Người dùng không được tự xác nhận dòng do chính mình kiểm đếm.
- Cho phép yêu cầu kiểm đếm lại.
- Phòng Cung ứng hoàn thành đợt. Hoàn thành hoặc hủy thì khóa dữ liệu.
- Ảnh nằm trên disk private của server. Metadata trong SQL Server. Không lưu binary hoặc Base64.
- Không đồng bộ Bravo. Không điều chỉnh tồn kho. Không tự tính cột chênh lệch sổ sách và thực tế.
- `book_quantity` null nghĩa là kế toán chưa nhập. `0` nghĩa là kế toán xác nhận bằng không. Không default 0.
- Người kiểm đếm và người giám sát không nhận `book_quantity` từ bất kỳ API, file, báo cáo, lịch sử, hay bộ lọc nào.
- Ẩn cột trên AG Grid không phải là biện pháp bảo mật.

## Ngoài phạm vi

- Đăng nhập riêng, bảng `users`, Sanctum, JWT mới.
- RBAC riêng, cột vai trò trên thành viên đợt.
- Danh mục kho Bravo. Không đoán tên bảng kho trên Bravo.
- Dùng `goods_purchase_value_statements`, `profiles.image`, hoặc module `IMAGE_POSITION` cho kiểm kê.
- Bộ bảng `inventory_import_*`. Import dùng `import_batches`, `import_batch_rows`, `import_batch_errors`.
- `migrate:fresh`, `migrate:reset`, `db:wipe`, triển khai production khi chưa được yêu cầu.

## Hệ thống đích

| Phần | Ràng buộc |
| --- | --- |
| Backend | Laravel 12, SQL Server, connection `procurement`, Controller → Service → Repository |
| Frontend | Nuxt 4, Vue 3, TypeScript, Nuxt UI, CommonAgGrid, Zod, i18next `vi` và `en` |
| Auth | SSO Bateco Auth hiện tại. Browser gọi `$api` qua Nitro BFF |
| Phân quyền | `modules` + `module_functions` + middleware `internal.fn` |

Menu PMSX, nhóm Quản lý kiểm kê:

| Màn | Route |
| --- | --- |
| Tổng quan kiểm kê | `/pmsx/inventory/dashboard` |
| Đợt kiểm kê | `/pmsx/inventory/sessions` |
| Báo cáo kiểm kê | `/pmsx/inventory/reports` |
| Danh mục kiểm kê | `/pmsx/inventory/catalog` |

`modules.route` không có prefix `/pmsx`.

## Phase này

Chỉ tài liệu, Cursor rules, và xác nhận phạm vi. Phase sau không tự chạy.
