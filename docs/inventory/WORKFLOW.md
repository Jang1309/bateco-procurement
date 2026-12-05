# Luồng kiểm kê

Không có vai trò trên thành viên. Mỗi bước ghi tên function và điều kiện.

## Trạng thái đợt

`draft` → `in_progress` → `pending_review` → `completed`

Từ `draft` hoặc `in_progress` có thể sang `cancelled`. `pending_review` không hủy trong MVP.

| Từ | Sang | Function | Điều kiện |
| --- | --- | --- | --- |
| `draft` | `in_progress` | `START` | Kho active. Có một thành viên `COUNT` và một thành viên `APPROVE` khác người đó. Danh sách hàng có thể trống |
| `in_progress` | `pending_review` | `SUBMIT` | Có ít nhất một dòng. Mọi dòng là `pending_review` hoặc `approved`. Không tự chuyển khi mọi dòng vừa được duyệt |
| `pending_review` | `in_progress` | `REJECT` | Một dòng `pending_review` bị yêu cầu đếm lại, trong cùng transaction |
| `pending_review` | `completed` | `COMPLETE` | Mọi dòng `approved`. Không còn import `queued`, `processing`, hoặc `confirming`. Khóa ghi |
| `draft`, `in_progress` | `cancelled` | `CANCEL` | Bắt buộc `cancel_reason`. Không xóa lịch sử |

`completed` và `cancelled` không mở lại. `book_quantity` null không bị đổi thành 0 khi hoàn thành. Người được xem sổ nhận cảnh báo nếu còn dòng chưa có số liệu kế toán.

## Trạng thái dòng

`pending` → `counted` → `pending_review` → `approved`

`pending_review` → `recount_required` → `counted`

Dòng `approved` không sửa số thực tế và không đếm lại. `book_quantity` vẫn sửa được khi đợt chưa hoàn thành hoặc hủy.

| Việc | Function | Từ | Sang | Khóa thêm |
| --- | --- | --- | --- | --- |
| Lưu số thực tế và hiện trạng | `COUNT` | `pending`, `counted`, `recount_required` | `counted` | Đợt `in_progress`. Ghi `counted_by_user_id` từ auth, ghi `counted_at`, tăng `version` |
| Nộp giám sát | `SUBMIT` | `counted` | `pending_review` | Đợt `in_progress`. Hóa chất cần tên, ngày đếm, ba số lượng gói/khối lượng và KL tịnh/ĐVT. Thiết bị cần tên, ngày đếm và SL thực tế. Số 0 hợp lệ. Ô trống không thành 0. Không bắt `book_quantity` hay ảnh |
| Xác nhận | `APPROVE` | `pending_review` | `approved` | Actor khác `counted_by_user_id`. Ghi `supervised_by_user_id`, `supervised_at`. Không tự chuyển đợt |
| Đếm lại | `REJECT` | `pending_review` | `recount_required` | Bắt buộc `reject_reason`. Nếu đợt đang `pending_review` thì đợt về `in_progress`. Đường `request-recount` gọi cùng handler với `reject` |
| Xóa dòng | `DELETE_LINE` | `pending` | xóa | Đợt `draft` hoặc `in_progress` |
| Thêm dòng | `ADD_LINE` | tạo `pending` | | Đợt `draft` hoặc `in_progress`. `is_unlisted` cho hàng phát sinh |
| Sửa hoặc import sổ | `UPDATE_BOOK_QUANTITY`, `IMPORT_BOOK_QUANTITY` | không đổi status dòng | | Đợt chưa `completed` và chưa `cancelled`. Actor không có `COUNT` |

`COUNT` không chạy trên `pending_review` và `approved`. Muốn sửa số thì giám sát `REJECT` trước.

Người vừa `COUNT` không `APPROVE` chính dòng đó. So sánh user id, không so sánh tên hiển thị.

## Sổ sách

Null là chưa có số. 0 là đã xác nhận bằng không. Không default 0. Không tính chênh lệch. Người có `COUNT` không thấy số này trên bất kỳ kênh nào đã liệt kê trong `PERMISSIONS.md`.

## Ảnh

`COUNT` upload hoặc xóa khi đợt `in_progress` và dòng là `pending`, `counted`, hoặc `recount_required`. Disk `local`. GET file đòi `VIEW` và thành viên.

## Import

1. Upload tạo batch `queued`, lưu file, ghi `file_hash`, `inventory_session_id`, `user_id`.
2. Job đọc, ghi row `valid`, `invalid`, hoặc `skipped`, batch sang `preview_ready`. Chưa ghi dòng kiểm kê.
3. Confirm trong transaction áp dụng row hợp lệ, batch sang `completed` hoặc `completed_with_errors`.
4. Cùng hash, cùng đợt, cùng `import_type`, còn `queued`, `processing`, hoặc `preview_ready` thì trả batch cũ.
5. `preview_ready` quá `options.expires_at` thì confirm trả 422 và status thành `expired`.

Import danh sách không ghi cột sổ vào `raw_data`. Import sổ không áp dụng nếu actor có `COUNT`.

## Audit

Mỗi transition đợt và dòng, thêm hoặc gỡ thành viên, sửa sổ, import, ảnh và export ghi một dòng `inventory_activity_logs`. Action dùng tên `session_created`, `session_updated`, `session_started`, `session_submitted`, `session_completed`, `session_cancelled`, `members_updated`, `item_created`, `item_updated`, `item_deleted`, `item_counted`, `item_submitted`, `item_approved`, `item_recount_requested`, `book_quantity_updated`, `book_quantity_imported`, `items_imported`, `attachment_uploaded`, `attachment_deleted`, `inventory_exported`.

Lần ghi sổ lưu `old_values` và `new_values` là null. Khi đọc, người không có `VIEW_BOOK_QUANTITY` hoặc đang có `COUNT` không nhận các khóa sổ. Tìm kiếm lịch sử chỉ theo action và loại đối tượng, không theo giá trị sổ. Số sổ không ghi vào log ứng dụng.

## Đồng thời

Dòng hàng và lần sửa sổ kiểm tra `id`, `version`, rồi tăng `version`. Sai version trả HTTP 409 với câu `Dữ liệu đã được người khác cập nhật. Vui lòng tải lại.` Đợt không có cột version. Mọi ghi khóa dòng `inventory_sessions` bằng `lockForUpdate` trước khi khóa dòng hàng. Import confirm cũng khóa đợt; nếu đợt đã khóa thì trả batch về `preview_ready` và HTTP 423, không chèn dòng. `APPROVE` đọc `counted_by_user_id` trong transaction, không tin bản client gửi lên.
