# Hợp đồng API

Prefix `/api/inventory`. Middleware `auth.proxy`, `internal`, `app.bound:procurement`. Ghi danh mục thêm `internal.fn`. Đọc danh mục do `InventoryAccessService` xét, vì người kiểm đếm cần đọc lookup mà không cần quyền quản trị danh mục. Đi qua Nitro BFF.

Envelope `{ success, message, data }`, `JSON_UNESCAPED_UNICODE`. List: `data.items`, `data.pagination`. `per_page` từ 1 đến 200.

Phase 04 đã mở import danh sách, import sổ, export và ảnh. Dashboard và báo cáo vẫn chưa code. Khóa lạc quan của dòng là `version`. Đợt không có cột version; ghi đợt khóa dòng đợt bằng `lockForUpdate`.

## Catalog đã mở

| Method | Path | Ai được gọi |
| --- | --- | --- |
| GET | `/warehouses` | `INVENTORY_CATALOG.VIEW` hoặc `INVENTORY_SESSION.VIEW` hoặc `CREATE` |
| GET | `/warehouses/{id}` | cùng quyền đọc kho |
| POST | `/warehouses` | `INVENTORY_CATALOG.CREATE` |
| PUT | `/warehouses/{id}` | `INVENTORY_CATALOG.UPDATE` |
| DELETE | `/warehouses/{id}` | `INVENTORY_CATALOG.DELETE`. Đã có đợt thì tắt `is_active` |
| GET | `/lookup-types` | catalog VIEW, hoặc session VIEW, COUNT, ADD_LINE |
| GET | `/lookups/{typeCode}` | cùng quyền đọc lookup |
| GET | `/lookup-values/{id}` | cùng quyền đọc lookup |
| POST | `/lookup-values` | `INVENTORY_CATALOG.CREATE` |
| PUT | `/lookup-values/{id}` | `INVENTORY_CATALOG.UPDATE` |
| DELETE | `/lookup-values/{id}` | `INVENTORY_CATALOG.DELETE`. Đã được dòng hàng tham chiếu thì tắt `is_active` |

`include_inactive=1` chỉ có hiệu lực khi actor có `INVENTORY_CATALOG.VIEW`. Người đếm chỉ nhận giá trị đang dùng.

## Catalog — thiết kế cũ, đã được bảng trên thay thế

| Method | Path | Function |
| --- | --- | --- |
| GET | `/warehouses` | VIEW |
| POST | `/warehouses` | CREATE |
| GET, PUT | `/warehouses/{id}` | VIEW, UPDATE |
| DELETE | `/warehouses/{id}` | DELETE. Nếu còn đợt thì 422, chỉ được tắt `is_active` bằng PUT |
| GET | `/lookups` | VIEW |
| PUT | `/lookups/{typeCode}/values/{id}` | UPDATE. Chỉ `label` hiển thị phụ và `is_active`. Không đổi `label` đã dùng để import nếu muốn giữ khớp Excel. Không tách nhãn có dấu phẩy |

## Đợt — đã mở ở Phase 03

| Method | Path | Function | Phạm vi |
| --- | --- | --- | --- |
| GET | `/sessions` | VIEW | Chỉ đợt user là thành viên. Lọc kho, trạng thái, khoảng ngày, tìm mã hoặc tên |
| POST | `/sessions` | CREATE | Mã `KK-{WAREHOUSE_CODE}-{YYYYMM}-{SEQUENCE}`. Người tạo thành thành viên trong cùng transaction |
| GET | `/sessions/{id}` | VIEW | Thành viên |
| PUT | `/sessions/{id}` | UPDATE | Chỉ `draft`. Không đổi kho khi đã có dòng |
| DELETE | `/sessions/{id}` | DELETE | Chỉ `draft` chưa có dòng. Đợt hoàn thành trả 422 |
| GET | `/sessions/{id}/members` | VIEW | |
| PUT | `/sessions/{id}/members` | MANAGE_MEMBERS | Thay cả danh sách bằng user nội bộ. Không nhận role. Không nhận id trùng. Phải còn ít nhất một người |
| GET | `/sessions/{id}/activity` | VIEW | 200 dòng mới nhất, đã che số sổ |
| GET | `/sessions/{id}/activity-logs` | VIEW | Phân trang. `q` chỉ tìm action và loại đối tượng |
| GET | `/sessions/{id}/statistics` | VIEW | Thành viên. Không có số sổ trên dashboard chung |
| POST | `/sessions/{id}/start` | START | `draft`, kho active, có người đếm và người duyệt khác nhau |
| POST | `/sessions/{id}/submit` | SUBMIT | `in_progress` → `pending_review` khi mọi dòng đã gửi hoặc đã duyệt |
| POST | `/sessions/{id}/complete` | COMPLETE | `pending_review`, mọi dòng `approved`, không có import đang ghi. Cảnh báo sổ chỉ cho người được xem sổ |
| POST | `/sessions/{id}/cancel` | CANCEL | Body `cancel_reason`. Chỉ `draft` hoặc `in_progress` |
| GET | `/sessions/{id}/chemicals` | VIEW | Không có khóa `book_quantity` nếu actor không được xem sổ hoặc đang có `COUNT` |
| POST | `/sessions/{id}/chemicals` | ADD_LINE | Không nhận field tính, user xác nhận, hoặc `book_quantity` |
| GET | `/sessions/{id}/equipment` | VIEW | Cùng luật sổ |
| POST | `/sessions/{id}/equipment` | ADD_LINE | Không gán `actual_quantity = 1` |
| GET | `/sessions/{id}/book-quantities` | VIEW_BOOK_QUANTITY | 403 nếu actor có `COUNT` |
| GET, PUT, DELETE | `/chemicals/{id}` | VIEW, UPDATE hoặc ADD_LINE, DELETE_LINE | PUT chỉ khi dòng `pending` và đợt đang mở. Sai `version` trả 409 |
| POST | `/chemicals/{id}/count` | COUNT | Đợt `in_progress`, dòng `pending`, `counted`, hoặc `recount_required` |
| POST | `/chemicals/{id}/submit` | SUBMIT | `counted` → `pending_review` |
| POST | `/chemicals/{id}/approve` | APPROVE | Người duyệt khác người đếm |
| POST | `/chemicals/{id}/reject` | REJECT | Body `version`, `reject_reason`. Chỉ dòng `pending_review` |
| POST | `/chemicals/{id}/request-recount` | REJECT | Cùng handler với `reject` |
| PATCH | `/chemicals/{id}/book-quantity` | UPDATE_BOOK_QUANTITY | Body chỉ `book_quantity` và `version`. Không đổi số thực tế hay trạng thái dòng |
| GET, PUT, DELETE và các action | `/equipment/{id}...` | cùng function với hóa chất | |

Thiết bị dùng cùng action, đổi `chemicals` thành `equipment`, gồm `request-recount`. Cảnh báo trùng batch hoặc serial nằm trong `data.warnings`, không gộp dòng. Đợt `completed` hoặc `cancelled` khóa ghi bằng HTTP 423. Sai `version` trả đúng câu: `Dữ liệu đã được người khác cập nhật. Vui lòng tải lại.`

## Dashboard và báo cáo — đã mở ở Phase 05

| Method | Path | Function | Phạm vi |
| --- | --- | --- | --- |
| GET | `/dashboard/summary` | `INVENTORY_DASHBOARD.VIEW` | Chỉ đợt user là thành viên. Không cộng số khác đơn vị. Không có chênh lệch sổ |
| GET | `/reports` | `INVENTORY_REPORT.VIEW` | Lọc kho, đợt, nhóm, trạng thái dòng, hạn dùng, đề xuất, khoảng ngày, Bravo, tên, batch, serial. Chỉ đợt user là thành viên |
| GET | `/reports/export` | `INVENTORY_REPORT.EXPORT` | Cột sổ chỉ có khi actor có cả `INVENTORY_SESSION.VIEW_BOOK_QUANTITY` và `EXPORT_BOOK_QUANTITY`, và không có `COUNT` |

`book_progress` chỉ trả cho người được xem sổ và là số dòng đã nhập, không phải tổng số lượng.

## Import, export và ảnh — đã mở ở Phase 04

| Method | Path | Function |
| --- | --- | --- |
| POST | `/sessions/{id}/import/preview` | IMPORT |
| POST | `/sessions/{id}/import/confirm` | IMPORT |
| POST | `/sessions/{id}/book-quantities/import/preview` | IMPORT_BOOK_QUANTITY |
| POST | `/sessions/{id}/book-quantities/import/confirm` | IMPORT_BOOK_QUANTITY |
| GET | `/imports/{uuid}` | VIEW_IMPORT_STATUS |
| GET | `/imports/{uuid}/errors` | VIEW_IMPORT_ERRORS |
| GET | `/imports/{uuid}/original` | DOWNLOAD_ORIGINAL |
| GET | `/sessions/{id}/export` | EXPORT |
| GET | `/sessions/{id}/export/chemicals` | EXPORT |
| GET | `/sessions/{id}/export/equipment` | EXPORT |
| POST | `/chemicals/{id}/attachments` | COUNT |
| POST | `/equipment/{id}/attachments` | COUNT |
| GET | `/attachments/{id}/download` | VIEW |
| GET | `/sessions/{session}/images/{kind}/{item}` | VIEW |
| GET | `/sessions/{session}/images/{kind}/{item}/attachments/{attachment}` | VIEW |
| DELETE | `/attachments/{id}` | COUNT |

Batch sổ và file gốc còn đòi quyền xem sổ và không có `COUNT`. Ô sổ trên export còn đòi `EXPORT_BOOK_QUANTITY`. Dashboard và báo cáo chưa có route dữ liệu.

## Import

`import_type`: `inventory_items`, `inventory_book_quantities`. Giữ `purchase_goods_price`.

Job `ProcessInventoryItemsImportJob` và `ProcessInventoryBookQuantitiesImportJob` chạy queue `imports`. Không gọi `ProcessPurchaseGoodsPriceImportJob`. Confirm ghi trong transaction. Lỗi dòng vào `import_batch_errors`.

Confirm từ chối khi batch không còn `preview_ready`, khi `options.expires_at` đã qua, hoặc khi `version` của dòng sổ không khớp.

## Download và BFF

Proxy stream body, copy `Content-Type`, và đã copy thêm `Content-Disposition` cùng `Content-Length`. Multipart vẫn đọc raw body dạng binary.
