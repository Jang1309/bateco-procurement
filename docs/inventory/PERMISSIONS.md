# Phân quyền kiểm kê

Đã seed catalog module và function. Seeder không cấp bốn module kiểm kê cho user thường, cũng không cấp cho `hieudm` và `tuandh`. Không hardcode id. Không có `member_role`. Thành viên đợt chỉ giới hạn phạm vi. Quyền thao tác là module + function.

"Kế toán", "người đếm", "giám sát", "Phòng Cung ứng" không phải cột. Đó là function được gán trên màn phân quyền.

## Module

| Code | Route DB |
| --- | --- |
| `INVENTORY_DASHBOARD` | `/inventory/dashboard` |
| `INVENTORY_SESSION` | `/inventory/sessions` |
| `INVENTORY_REPORT` | `/inventory/reports` |
| `INVENTORY_CATALOG` | `/inventory/catalog` |

## Function

Dùng lại: `VIEW`, `CREATE`, `UPDATE`, `DELETE`, `IMPORT`, `ADD_LINE`, `DELETE_LINE`, `SUBMIT`, `APPROVE`, `REJECT`, `COMPLETE`, `CANCEL`, `VIEW_IMPORT_STATUS`, `VIEW_IMPORT_ERRORS`, `DOWNLOAD_ORIGINAL`.

Thêm vì chưa có trong `config/auth.php`: `MANAGE_MEMBERS`, `START`, `COUNT`, `EXPORT`, `VIEW_BOOK_QUANTITY`, `UPDATE_BOOK_QUANTITY`, `IMPORT_BOOK_QUANTITY`, `EXPORT_BOOK_QUANTITY`.

## Gắn vào module

`INVENTORY_DASHBOARD`: `VIEW`.

`INVENTORY_SESSION`: `VIEW`, `CREATE`, `UPDATE`, `DELETE`, `IMPORT`, `EXPORT`, `MANAGE_MEMBERS`, `START`, `ADD_LINE`, `DELETE_LINE`, `COUNT`, `SUBMIT`, `APPROVE`, `REJECT`, `COMPLETE`, `CANCEL`, `VIEW_IMPORT_STATUS`, `VIEW_IMPORT_ERRORS`, `DOWNLOAD_ORIGINAL`, `VIEW_BOOK_QUANTITY`, `UPDATE_BOOK_QUANTITY`, `IMPORT_BOOK_QUANTITY`, `EXPORT_BOOK_QUANTITY`.

`INVENTORY_REPORT`: `VIEW`, `EXPORT`.

`INVENTORY_CATALOG`: `VIEW`, `CREATE`, `UPDATE`, `DELETE`.

`DOWNLOAD_ORIGINAL` của kiểm kê không đủ để tải file nếu actor không có quyền sổ. File biểu mẫu chứa cột sổ. Xem luật mù bên dưới.

## Ma trận endpoint

Đủ path nằm ở `API_CONTRACT.md`. Tóm tắt cổng:

| Nhóm việc | Module | Function | Thêm |
| --- | --- | --- | --- |
| Xem đợt, dòng, thành viên, dashboard, báo cáo không sổ | module của màn | `VIEW` | Thành viên đợt, trừ catalog và dashboard chỉ đếm đợt của mình |
| Tạo đợt | `INVENTORY_SESSION` | `CREATE` | Tự ghi thành viên |
| Sửa đợt `draft` | `INVENTORY_SESSION` | `UPDATE` | Thành viên |
| Xóa đợt `draft` chưa có dòng | `INVENTORY_SESSION` | `DELETE` | Thành viên |
| Bắt đầu đếm | `INVENTORY_SESSION` | `START` | Thành viên. Cần một người `COUNT` và một người `APPROVE` khác nhau |
| Gửi cả đợt | `INVENTORY_SESSION` | `SUBMIT` | Thành viên, đợt `in_progress`, mọi dòng đã gửi hoặc đã duyệt |
| Thành viên | `INVENTORY_SESSION` | `MANAGE_MEMBERS` | Thành viên |
| Thêm dòng | `INVENTORY_SESSION` | `ADD_LINE` | Thành viên |
| Xóa dòng `pending` | `INVENTORY_SESSION` | `DELETE_LINE` | Thành viên |
| Nhập số thực tế | `INVENTORY_SESSION` | `COUNT` | Thành viên |
| Đưa dòng cho giám sát | `INVENTORY_SESSION` | `SUBMIT` | Thành viên |
| Xác nhận dòng | `INVENTORY_SESSION` | `APPROVE` | Thành viên, không phải người đã đếm dòng |
| Yêu cầu đếm lại | `INVENTORY_SESSION` | `REJECT` | Thành viên |
| Hoàn thành đợt | `INVENTORY_SESSION` | `COMPLETE` | Thành viên, đợt `pending_review`, mọi dòng đã duyệt, không có import đang ghi |
| Hủy đợt | `INVENTORY_SESSION` | `CANCEL` | Thành viên, chỉ `draft` hoặc `in_progress`, bắt buộc lý do |
| Import danh sách | `INVENTORY_SESSION` | `IMPORT` | Thành viên |
| Import sổ | `INVENTORY_SESSION` | `IMPORT_BOOK_QUANTITY` | Thành viên, và không có `COUNT` |
| Xem trạng thái import | `INVENTORY_SESSION` | `VIEW_IMPORT_STATUS` | Thành viên. Payload sổ bị luật mù |
| Xem lỗi import | `INVENTORY_SESSION` | `VIEW_IMPORT_ERRORS` | Thành viên. `value` sổ bị che |
| Tải file gốc | `INVENTORY_SESSION` | `DOWNLOAD_ORIGINAL` | Thành viên và có quyền sổ |
| Sửa một ô sổ | `INVENTORY_SESSION` | `UPDATE_BOOK_QUANTITY` | Thành viên, không có `COUNT` |
| Đọc số sổ trên list, detail, search, báo cáo | `INVENTORY_SESSION` | `VIEW_BOOK_QUANTITY` | Thành viên, không có `COUNT`. `INVENTORY_REPORT.VIEW` không suy ra quyền này |
| Xuất báo cáo không sổ | `INVENTORY_REPORT` | `EXPORT` | Thành viên của từng đợt trong kết quả |
| Xuất cột sổ trên báo cáo hoặc biểu mẫu | `INVENTORY_SESSION` | `VIEW_BOOK_QUANTITY` và `EXPORT_BOOK_QUANTITY` | Thành viên, không có `COUNT`. Phải có thêm `EXPORT` của đợt hoặc của báo cáo |
| Ảnh upload, xóa | `INVENTORY_SESSION` | `COUNT` | Thành viên, đợt `in_progress`, dòng chưa `pending_review` và chưa `approved` |
| Ảnh tải và gallery | `INVENTORY_SESSION` | `VIEW` | Thành viên. Gallery không trả số sổ. Ảnh đi qua BFF, không public |
| Danh mục kho và lookup | `INVENTORY_CATALOG` | `VIEW`, `CREATE`, `UPDATE`, `DELETE` | Không cần thành viên đợt |

## Luật mù sổ sách

Áp dụng cho list, detail, preview import, lỗi import, file gốc, export, báo cáo, audit, search, filter, sort.

Actor có `INVENTORY_SESSION.COUNT` không được nhận `book_quantity` dù có thêm `VIEW_BOOK_QUANTITY`, `UPDATE_BOOK_QUANTITY`, `IMPORT_BOOK_QUANTITY`, hoặc `EXPORT_BOOK_QUANTITY`. Các endpoint sổ trả 403. Serializer bỏ field, không trả null. Filter và sort theo field này trả 422. `metadata` của log không ghi số. `raw_data` của import danh sách không lưu cột Q và L. File gốc chỉ tải khi actor không có `COUNT` và có `VIEW_BOOK_QUANTITY` hoặc function sổ tương ứng của chính hành động đó.

Người giữ sổ và người đếm là hai user. Không có cột vai trò để tách trong cùng một user.

Người có quyền sổ nhưng không phải thành viên đợt không đọc dòng của đợt.

## Seeder

Catalog upsert theo `code`. `seedInternalUserAccess` phải loại bốn module kiểm kê khỏi nhánh user thường và khỏi nhánh `hieudm`, `tuandh`. Runtime `can()` không có cửa hậu quản trị. `ACCESS_CONTROL` không suy ra quyền kiểm kê.

## Khóa

Đợt `completed` hoặc `cancelled`: mọi ghi trả 423. Đọc và export còn theo function.
